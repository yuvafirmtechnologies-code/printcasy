<?php
/**
 * PRINTCASY - Initial Admin Account Setup
 *
 * Secure bootstrap utility to initialize the store administrator.
 * Permanently locks itself as soon as the first administrator account is created.
 *
 * Can be run via CLI: `php admin/setup-admin.php [username] [password] [email] [full_name]`
 * Or via Web Browser when no administrator account exists.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once __DIR__ . '/includes/admin_auth.php';

$pdo = getDB();

// 1. Check if an administrator already exists
$adminCount = (int) $pdo->query("SELECT COUNT(*) FROM `admins`")->fetchColumn();
$isLocked = ($adminCount > 0);

// CLI Execution Mode
if (php_sapi_name() === 'cli') {
    echo "=========================================================================\n";
    echo "PRINTCASY Admin Account Setup (CLI)\n";
    echo "=========================================================================\n";

    if ($isLocked) {
        echo "Error: An administrator account is already configured in the database.\n";
        echo "Setup is permanently locked to prevent unauthorized privilege escalation.\n";
        exit(1);
    }

    $username = $argv[1] ?? 'admin';
    $password = $argv[2] ?? bin2hex(random_bytes(8)); // 16-character strong random password
    $email    = $argv[3] ?? 'admin@printcasy.local';
    $fullName = $argv[4] ?? 'Store Administrator';

    $hash = password_hash($password, PASSWORD_DEFAULT, ['cost' => 12]);

    $stmt = $pdo->prepare("
        INSERT INTO `admins` (`username`, `email`, `password_hash`, `full_name`, `role`, `status`)
        VALUES (:u, :e, :h, :name, 'super_admin', 'active')
    ");
    $stmt->execute([
        ':u'    => $username,
        ':e'    => $email,
        ':h'    => $hash,
        ':name' => $fullName
    ]);

    echo "\nSUCCESS! Super Administrator account created successfully:\n";
    echo "  Username : $username\n";
    echo "  Password : $password\n";
    echo "  Email    : $email\n";
    echo "  Role     : super_admin\n";
    echo "\nIMPORTANT: Store these credentials securely. The setup tool is now locked.\n";
    exit(0);
}

// Web Execution Mode
start_secure_session();

if ($isLocked) {
    header('Location: login.php');
    exit;
}

$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($submittedToken)) {
        $error = 'CSRF validation failed. Please refresh the page and try again.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = trim(strtolower((string) ($_POST['email'] ?? '')));
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if (strlen($username) < 3 || !preg_match('/^[a-zA-Z0-9_.-]+$/', $username)) {
            $error = 'Username must be at least 3 characters and contain only letters, numbers, hyphens, and underscores.';
        } elseif (!validate_email($email)) {
            $error = 'Please enter a valid administrator email address.';
        } elseif (strlen($fullName) < 2) {
            $error = 'Please enter your full name.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters long for adequate security.';
        } elseif ($password !== $confirmPassword) {
            $error = 'Password confirmation does not match.';
        } else {
            $pdo->beginTransaction();
            try {
                $existingCount = (int) $pdo->query("SELECT COUNT(*) FROM `admins` FOR UPDATE")->fetchColumn();
                if ($existingCount > 0) {
                    $pdo->rollBack();
                    header('Location: login.php');
                    exit;
                }

                $hash = password_hash($password, PASSWORD_DEFAULT, ['cost' => 12]);
                $stmt = $pdo->prepare("
                    INSERT INTO `admins` (`username`, `email`, `password_hash`, `full_name`, `role`, `status`)
                    VALUES (:u, :e, :h, :name, 'super_admin', 'active')
                ");
                $stmt->execute([
                    ':u'    => $username,
                    ':e'    => $email,
                    ':h'    => $hash,
                    ':name' => $fullName
                ]);
                $pdo->commit();

                // Redirect to login page (do not auto-login)
                set_admin_flash('success', 'Initial Super Administrator account created. Please sign in.');
                header('Location: login.php?setup=success');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'Failed to complete administrator setup. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Initial Administrator Setup — PRINTCASY</title>
  <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body class="admin-auth-body">
  <div class="auth-card-wrapper">
    <div class="auth-card">
      <div class="auth-card-header">
        <div class="store-badge-row">
          <img src="../assets/images/PrintCasy%20Logo.png" alt="PRINTCASY" style="height: 32px; width: auto; object-fit: contain;">
          <span class="auth-panel-badge">Store Setup</span>
        </div>
        <h1 class="auth-title">Create Super Administrator</h1>
        <p class="auth-subtitle">Initialize your primary administrator account to manage products, catalogue, orders, and print queue.</p>
      </div>

      <?php if (!empty($error)): ?>
        <div class="alert-box alert-error" role="alert">
          <span class="alert-message"><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" action="setup-admin.php" class="auth-form" novalidate>
        <?= admin_csrf_field() ?>

        <div class="form-group">
          <label for="full_name" class="form-label">Full Name <span class="label-required">*</span></label>
          <input type="text" id="full_name" name="full_name" class="form-input" value="<?= e($_POST['full_name'] ?? '') ?>" placeholder="e.g. Avinash Sharma" required autofocus>
        </div>

        <div class="form-group">
          <label for="username" class="form-label">Admin Username <span class="label-required">*</span></label>
          <input type="text" id="username" name="username" class="form-input" value="<?= e($_POST['username'] ?? '') ?>" placeholder="e.g. admin" required autocomplete="username">
        </div>

        <div class="form-group">
          <label for="email" class="form-label">Email Address <span class="label-required">*</span></label>
          <input type="email" id="email" name="email" class="form-input" value="<?= e($_POST['email'] ?? '') ?>" placeholder="admin@example.com" required autocomplete="email">
        </div>

        <div class="form-row-2col">
          <div class="form-group">
            <label for="password" class="form-label">Password <span class="label-required">*</span></label>
            <input type="password" id="password" name="password" class="form-input" placeholder="Min 8 characters" required autocomplete="new-password">
          </div>
          <div class="form-group">
            <label for="confirm_password" class="form-label">Confirm Password <span class="label-required">*</span></label>
            <input type="password" id="confirm_password" name="confirm_password" class="form-input" placeholder="Re-enter password" required autocomplete="new-password">
          </div>
        </div>

        <div class="auth-security-notice">
          <span class="notice-icon">🛡️</span>
          <span>Password is hashed with bcrypt. This setup script will lock permanently once submitted.</span>
        </div>

        <button type="submit" class="primary-btn full-btn auth-submit-btn">
          <span>Complete Setup & Launch Dashboard</span>
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
        </button>
      </form>
    </div>
  </div>
</body>
</html>

