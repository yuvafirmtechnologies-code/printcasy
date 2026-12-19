<?php
/**
 * CoverCraft - Admin Authentication & Authorization Library
 *
 * Implements strict role-based access control, session regeneration,
 * session inactivity timeout, brute-force throttling, and CSRF protection.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';

// Inactivity timeout in seconds (30 minutes)
define('ADMIN_SESSION_TIMEOUT', 1800);

/**
 * Check if an administrator is currently authenticated with a valid, non-expired session.
 *
 * @return bool
 */
function is_admin_logged_in(): bool {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }

    if (empty($_SESSION['admin_logged_in']) || empty($_SESSION['admin_user_id'])) {
        return false;
    }

    // Check session inactivity timeout
    $lastActivity = (int) ($_SESSION['admin_last_activity'] ?? 0);
    if ($lastActivity > 0 && (time() - $lastActivity) > ADMIN_SESSION_TIMEOUT) {
        admin_logout();
        return false;
    }

    // Update last activity timestamp
    $_SESSION['admin_last_activity'] = time();
    return true;
}

/**
 * Enforce administrator authentication on protected admin endpoints.
 * Redirects unauthorized visitors immediately to the admin login page.
 *
 * @return void
 */
function require_admin_login(): void {
    if (!is_admin_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

/**
 * Check whether the currently authenticated admin holds one of the allowed roles.
 * Always verifies fresh role & active status from the database.
 *
 * @param string[] $allowedRoles
 * @return bool
 */
function has_admin_role(array $allowedRoles): bool {
    $admin = get_current_admin();
    if (!$admin || ($admin['status'] ?? '') !== 'active') {
        return false;
    }
    return in_array((string) ($admin['role'] ?? ''), $allowedRoles, true);
}

/**
 * Enforce role-based access control on sensitive admin pages and actions.
 * Fails closed with HTTP 403 for POST requests or redirects GET requests to dashboard.
 *
 * @param string[] $allowedRoles
 * @return void
 */
function require_admin_role(array $allowedRoles): void {
    require_admin_login();
    if (!has_admin_role($allowedRoles)) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo '403 Forbidden: Insufficient role permissions.';
            exit;
        }
        set_admin_flash('error', 'Access denied: Your role does not have permission to access that section.');
        header('Location: dashboard.php');
        exit;
    }
}

/**
 * Get active administrator details from memory or database.
 *
 * @return array|null
 */
function get_current_admin(): ?array {
    if (!is_admin_logged_in()) {
        return null;
    }

    static $cachedAdmin = null;
    if ($cachedAdmin !== null) {
        return $cachedAdmin;
    }

    $adminId = (int) $_SESSION['admin_user_id'];
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT id, username, email, full_name, role, status, last_login_at FROM `admins` WHERE id = :id AND status = 'active' LIMIT 1");
        $stmt->execute([':id' => $adminId]);
        $cachedAdmin = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        return $cachedAdmin;
    } catch (Throwable $e) {
        error_log("get_current_admin error: " . $e->getMessage());
        return null;
    }
}

/**
 * Attempt to authenticate an administrator with brute-force rate-limiting.
 *
 * @param string $usernameOrEmail
 * @param string $password
 * @param string|null $clientIp
 * @return array ['success' => bool, 'error' => string|null]
 */
function admin_login(string $usernameOrEmail, string $password, ?string $clientIp = null): array {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }

    $ip = $clientIp ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $cleanIdent = trim($usernameOrEmail);

    if (empty($cleanIdent) || empty($password)) {
        return ['success' => false, 'error' => 'Please provide both username and password.'];
    }

    $pdo = getDB();

    // 1. Check brute-force login attempts (max 5 failed attempts in 15 minutes)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM `admin_login_attempts`
        WHERE (ip_address = :ip OR username = :u)
          AND attempted_at > (NOW() - INTERVAL 15 MINUTE)
    ");
    $stmt->execute([':ip' => $ip, ':u' => $cleanIdent]);
    $failedAttempts = (int) $stmt->fetchColumn();

    if ($failedAttempts >= 5) {
        return [
            'success' => false,
            'error'   => 'Too many failed login attempts. For security, please wait 15 minutes before trying again.'
        ];
    }

    // 2. Query admin user by username or email
    $userStmt = $pdo->prepare("
        SELECT id, username, email, password_hash, full_name, role, status
        FROM `admins`
        WHERE (username = :u1 OR email = :u2)
        LIMIT 1
    ");
    $userStmt->execute([':u1' => $cleanIdent, ':u2' => $cleanIdent]);
    $admin = $userStmt->fetch(PDO::FETCH_ASSOC);

    // 3. Verify user exists, is active, and password matches
    if (!$admin || $admin['status'] !== 'active' || !password_verify($password, $admin['password_hash'])) {
        // Record failed attempt
        $logStmt = $pdo->prepare("INSERT INTO `admin_login_attempts` (`ip_address`, `username`) VALUES (:ip, :u)");
        $logStmt->execute([':ip' => $ip, ':u' => $cleanIdent]);

        $remaining = max(0, 4 - $failedAttempts);
        $warning = ($remaining > 0)
            ? "Invalid credentials. {$remaining} attempt" . ($remaining > 1 ? 's' : '') . " remaining before temporary lockout."
            : "Invalid credentials. Account locked for 15 minutes.";

        return ['success' => false, 'error' => $warning];
    }

    // 4. Successful login: clean up past failed attempts
    $delStmt = $pdo->prepare("DELETE FROM `admin_login_attempts` WHERE ip_address = :ip OR username = :u");
    $delStmt->execute([':ip' => $ip, ':u' => $cleanIdent]);

    // 5. Regenerate session ID to prevent session fixation attacks
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    // 6. Set hardened admin session tokens
    $_SESSION['admin_logged_in']     = true;
    $_SESSION['admin_user_id']       = (int) $admin['id'];
    $_SESSION['admin_username']      = $admin['username'];
    $_SESSION['admin_full_name']     = $admin['full_name'];
    $_SESSION['admin_role']          = $admin['role'];
    $_SESSION['admin_last_activity'] = time();

    // 7. Update last_login_at in database
    $upStmt = $pdo->prepare("UPDATE `admins` SET `last_login_at` = CURRENT_TIMESTAMP WHERE `id` = :id");
    $upStmt->execute([':id' => $admin['id']]);

    return ['success' => true, 'admin' => $admin];
}

/**
 * Destroy the administrator session cleanly.
 *
 * @return void
 */
function admin_logout(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }

    unset(
        $_SESSION['admin_logged_in'],
        $_SESSION['admin_user_id'],
        $_SESSION['admin_username'],
        $_SESSION['admin_full_name'],
        $_SESSION['admin_role'],
        $_SESSION['admin_last_activity'],
        $_SESSION['_admin_csrf_token']
    );

    // If no other customer session data is in use, clear session
    if (session_status() === PHP_SESSION_ACTIVE && empty($_SESSION['cart_session_id'])) {
        session_destroy();
    }
}

// =========================================================================
// ADMIN CSRF PROTECTION
// =========================================================================

/**
 * Generate or retrieve the admin CSRF token.
 *
 * @return string
 */
function admin_csrf_token(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    if (empty($_SESSION['_admin_csrf_token'])) {
        $_SESSION['_admin_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_admin_csrf_token'];
}

/**
 * Output a hidden HTML input field with admin CSRF token.
 *
 * @return string
 */
function admin_csrf_field(): string {
    return '<input type="hidden" name="_admin_csrf_token" value="' . e(admin_csrf_token()) . '">';
}

/**
 * Verify submitted admin CSRF token using timing-safe comparison.
 *
 * @param string|null $submittedToken
 * @return bool
 */
function verify_admin_csrf_token(?string $submittedToken): bool {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    if (empty($submittedToken) || empty($_SESSION['_admin_csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['_admin_csrf_token'], $submittedToken);
}

// =========================================================================
// ADMIN FLASH MESSAGING
// =========================================================================

/**
 * Set a one-time flash notification message for the admin interface.
 *
 * @param string $type 'success', 'error', 'info', or 'warning'
 * @param string $message
 * @return void
 */
function set_admin_flash(string $type, string $message): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    $_SESSION['_admin_flash'] = [
        'type'    => $type,
        'message' => $message
    ];
}

/**
 * Retrieve and clear the current admin flash message.
 *
 * @return array|null ['type' => ..., 'message' => ...]
 */
function get_admin_flash(): ?array {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    if (!empty($_SESSION['_admin_flash'])) {
        $flash = $_SESSION['_admin_flash'];
        unset($_SESSION['_admin_flash']);
        return $flash;
    }
    return null;
}

// =========================================================================
// DYNAMIC STORE SETTINGS (DATABASE BACKED)
// =========================================================================

/**
 * Retrieve a store setting from store_settings table with fallback default.
 *
 * @param string $key
 * @param string|null $default
 * @return string
 */
if (!function_exists('get_store_setting')) {
    function get_store_setting(string $key, ?string $default = null): string {
        if (!isset($GLOBALS['_store_settings_cache'])) {
            $GLOBALS['_store_settings_cache'] = [];
            try {
                $pdo = getDB();
                $rows = $pdo->query("SELECT setting_key, setting_value FROM `store_settings`")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $GLOBALS['_store_settings_cache'][$r['setting_key']] = (string) $r['setting_value'];
                }
            } catch (Throwable $e) {
                error_log("get_store_setting error: " . $e->getMessage());
            }
        }
        return $GLOBALS['_store_settings_cache'][$key] ?? ($default ?? '');
    }
}

/**
 * Update a store setting in database.
 *
 * @param string $key
 * @param string $value
 * @return bool
 */
function update_store_setting(string $key, string $value): bool {
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            INSERT INTO `store_settings` (`setting_key`, `setting_value`)
            VALUES (:k, :v)
            ON DUPLICATE KEY UPDATE `setting_value` = :v2, `updated_at` = CURRENT_TIMESTAMP
        ");
        $ok = $stmt->execute([':k' => $key, ':v' => $value, ':v2' => $value]);
        if ($ok) {
            if (!isset($GLOBALS['_store_settings_cache'])) {
                $GLOBALS['_store_settings_cache'] = [];
            }
            $GLOBALS['_store_settings_cache'][$key] = $value;
        }
        return $ok;
    } catch (Throwable $e) {
        error_log("update_store_setting error: " . $e->getMessage());
        return false;
    }
}
