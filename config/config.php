<?php
/**
 * CoverCraft - Mobile Cover Store
 * Core Application Configuration
 *
 * PHP 8.2+ compatible.
 * Handles environment constants, secure session configuration, and storage paths.
 */

// Prevent direct script execution if accessed outside root or without entry
if (defined('ROOT_PATH') === false) {
    define('ROOT_PATH', dirname(__DIR__));
}

// -------------------------------------------------------------------------
// Environment helper: reads from getenv(), $_ENV, $_SERVER, or returns default
// -------------------------------------------------------------------------
if (!function_exists('env')) {
    function env(string $key, $default = null) {
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return $val;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return $_SERVER[$key];
        }
        return $default;
    }
}

// -------------------------------------------------------------------------
// Load optional .env file if present (ROOT_PATH/.env or parent/.env)
// -------------------------------------------------------------------------
$envCandidates = [
    ROOT_PATH . DIRECTORY_SEPARATOR . '.env',
    dirname(ROOT_PATH) . DIRECTORY_SEPARATOR . '.env',
];
$envFile = null;
foreach ($envCandidates as $candidate) {
    if (is_file($candidate) && is_readable($candidate)) {
        $envFile = $candidate;
        break;
    }
}
define('ENV_FILE_LOADED', $envFile !== null);

if ($envFile !== null) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = explode('=', $line, 2);
            if (count($parts) === 2) {
                $k = trim($parts[0]);
                $v = trim($parts[1]);
                // Remove wrapping quotes if present
                if ((str_starts_with($v, '"') && str_ends_with($v, '"')) ||
                    (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
                    $v = substr($v, 1, -1);
                }
                $existing = getenv($k);
                if (($existing === false || $existing === '') && empty($_ENV[$k]) && empty($_SERVER[$k])) {
                    if (function_exists('putenv')) {
                        @putenv("{$k}={$v}");
                    }
                    $_ENV[$k] = $v;
                    $_SERVER[$k] = $v;
                }
            }
        }
    }
}

// -------------------------------------------------------------------------
// Application Settings
// -------------------------------------------------------------------------
define('APP_NAME', env('APP_NAME', 'PRINTCASY'));
define('APP_ENV', env('APP_ENV', 'production')); // 'development' or 'production'
define('APP_DEBUG', filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN));
define('APP_URL', env('APP_URL', 'http://localhost/mobile_cover_store_starter/'));
define('DEVELOPER_URL', env('DEVELOPER_URL', '')); // Optional: Official URL for developer credit in footer

// -------------------------------------------------------------------------
// Database Configuration
// Standard XAMPP defaults: Host 127.0.0.1, User 'root', Password ''
// Note on Port: In standard XAMPP, MariaDB runs on 3306. If port 3306 is occupied
// by another MySQL instance, XAMPP is configured on port 3307.
// -------------------------------------------------------------------------
define('DB_HOST', env('DB_HOST', '127.0.0.1'));
define('DB_PORT', (int) env('DB_PORT', 3306)); // Active MySQL/MariaDB port; fallback 3307 supported
define('DB_NAME', env('DB_NAME', 'mobile_cover_store'));
define('DB_USER', env('DB_USER', 'root'));
define('DB_PASS', env('DB_PASS', ''));
define('DB_CHARSET', 'utf8mb4');

// -------------------------------------------------------------------------
// Storage & Upload Settings
// -------------------------------------------------------------------------
define('STORAGE_PATH', dirname(ROOT_PATH) . DIRECTORY_SEPARATOR . 'printcasy_private_storage');
define('UPLOAD_PATH', STORAGE_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('PRINT_READY_PATH', STORAGE_PATH . DIRECTORY_SEPARATOR . 'print-ready');
define('PRODUCT_VIDEOS_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'videos' . DIRECTORY_SEPARATOR . 'products');
define('MAX_UPLOAD_BYTES', 10 * 1024 * 1024); // 10 Megabytes
define('MAX_VIDEO_BYTES', 20 * 1024 * 1024); // 20 Megabytes max video preview size

define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp']);
define('ALLOWED_IMAGE_MIMES', [
    'image/jpeg',
    'image/png',
    'image/webp'
]);

define('ALLOWED_VIDEO_EXTENSIONS', ['mp4', 'webm']);
define('ALLOWED_VIDEO_MIMES', [
    'video/mp4',
    'video/webm'
]);

// -------------------------------------------------------------------------
// Razorpay Payment Gateway & Shipping Configuration (Test Mode)
// -------------------------------------------------------------------------
define('RAZORPAY_KEY_ID', trim((string) env('RAZORPAY_KEY_ID', '')));
define('RAZORPAY_KEY_SECRET', trim((string) env('RAZORPAY_KEY_SECRET', '')));
define('RAZORPAY_WEBHOOK_SECRET', trim((string) env('RAZORPAY_WEBHOOK_SECRET', '')));
define('RAZORPAY_MODE', trim((string) env('RAZORPAY_MODE', 'test'))); // 'test' or 'live'
define('SHIPPING_FREE_THRESHOLD', (float) env('SHIPPING_FREE_THRESHOLD', 499.00));
define('SHIPPING_FLAT_CHARGE', (float) env('SHIPPING_FLAT_CHARGE', 49.00));

// -------------------------------------------------------------------------
// Error Reporting Configuration
// -------------------------------------------------------------------------
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
} else {
    error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', STORAGE_PATH . DIRECTORY_SEPARATOR . 'error.log');
}

// -------------------------------------------------------------------------
// Session Security Foundation
// Configures hardened session parameters before session_start()
// -------------------------------------------------------------------------
if (!function_exists('start_secure_session')) {
    function start_secure_session(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (headers_sent()) {
            @session_start();
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
                   (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_name('COVERCRAFT_SESSID');

        session_set_cookie_params([
            'lifetime' => 0,              // Session expires when browser closes
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,       // Only send over HTTPS in production
            'httponly' => true,           // Inaccessible to JavaScript (mitigates XSS)
            'samesite' => 'Lax'           // Protect against CSRF
        ]);

        session_start();
    }
}

