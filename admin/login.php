<?php
/**
 * PRINTCASY - Admin Secure Login (Phase 1)
 *
 * Implements password verification, brute-force rate-limiting,
 * session regeneration, and CSRF authentication.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';

start_secure_session();

// 1. If already authenticated, redirect to dashboard
if (is_admin_logged_in()) {
    header('Location: dashboard.php');
    exit;
}

// 2. If no admin account exists yet, redirect to initial setup
$pdo = getDB();
$adminCount = (int) $pdo->query("SELECT COUNT(*) FROM `admins`")->fetchColumn();
if ($adminCount === 0) {
    header('Location: setup-admin.php');
    exit;
}

$error = '';
$notice = '';

if (isset($_GET['logged_out'])) {
    $notice = 'You have been signed out safely.';
} elseif (isset($_GET['timeout'])) {
    $error = 'Your session expired due to inactivity. Please sign in again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($submittedToken)) {
        $error = 'CSRF verification failed. Please refresh the page and try again.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $result = admin_login($username, $password);
        if ($result['success']) {
            header('Location: dashboard.php');
            exit;
        } else {
            $error = $result['error'] ?? 'Authentication failed.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Sign In — PRINTCASY</title>
  <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body class="admin-auth-body">
  <div class="auth-card-wrapper">
    <div class="auth-card">
      <div class="auth-card-header">
        <div class="store-badge-row">
          <img src="../assets/images/PrintCasy%20Logo.png" alt="PRINTCASY" style="height: 32px; width: auto; object-fit: contain;">
          <span class="auth-panel-badge">Admin Portal</span>
        </div>
        <h1 class="auth-title">Sign In</h1>
        <p class="auth-subtitle">Authorized store administrators only.</p>
      </div>

      <?php if (!empty($notice)): ?>
        <div class="alert-box alert-success" role="alert" style="margin-bottom: 1.25rem;">
          <span class="alert-message"><?= e($notice) ?></span>
        </div>
      <?php endif; ?>

      <?php if (!empty($error)): ?>
        <div class="alert-box alert-error" role="alert" style="margin-bottom: 1.25rem;">
          <span class="alert-message"><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" action="login.php" class="auth-form" novalidate>
        <?= admin_csrf_field() ?>

        <div class="form-group">
          <label for="username" class="form-label">Username or Email</label>
          <input 
            type="text" 
            id="username" 
            name="username" 
            class="form-input" 
            value="<?= e($_POST['username'] ?? '') ?>" 
            placeholder="admin or email" 
            required 
            autofocus 
            autocomplete="username"
          >
        </div>

        <div class="form-group">
          <label for="password" class="form-label">Password</label>
          <input 
            type="password" 
            id="password" 
            name="password" 
            class="form-input" 
            placeholder="Enter your password" 
            required 
            autocomplete="current-password"
          >
        </div>

        <div class="auth-security-notice">
          <span class="notice-icon">🛡️</span>
          <span>Access attempts are monitored and rate-limited. Session expires automatically after 30 minutes of inactivity.</span>
        </div>

        <button type="submit" class="primary-btn full-btn auth-submit-btn">
          <span>Sign In to Dashboard</span>
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
        </button>
      </form>
    </div>
  </div>
</body>
</html>

