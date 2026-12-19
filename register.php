<?php
/**
 * PRINTCASY - Customer Registration Page
 *
 * Account creation with validation and automatic login.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
enforce_feature_enabled('feature_registration', 'Customer registration is currently disabled.');

// If already logged in, redirect to my-orders.php
if (!empty($_SESSION['customer_id'])) {
    header('Location: my-orders.php');
    exit;
}

$error = null;
$redirect = trim((string) ($_GET['redirect'] ?? $_POST['redirect'] ?? ''));

if ($redirect !== '' && !preg_match('/^[a-zA-Z0-9_\-\.\/]+\.php(\?[a-zA-Z0-9_\-=&]*)?$/', $redirect)) {
    $redirect = 'my-orders.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['_csrf_token'] ?? '');
    $now = time();
    $regAttempts = array_values(array_filter(
        (array) ($_SESSION['_cust_register_attempts'] ?? []),
        static fn($ts): bool => is_int($ts) && ($now - $ts) < 900
    ));
    $_SESSION['_cust_register_attempts'] = $regAttempts;

    if (!verify_csrf_token($submittedToken)) {
        $error = 'Session expired. Please refresh and try again.';
    } elseif (count($regAttempts) >= 5) {
        $error = 'Too many registration attempts. Please wait 15 minutes before trying again.';
    } else {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email    = trim((string) ($_POST['email'] ?? ''));
        $phone    = trim((string) ($_POST['phone'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm  = (string) ($_POST['password_confirm'] ?? '');

        if ($password !== $confirm) {
            $_SESSION['_cust_register_attempts'][] = $now;
            $error = 'Passwords do not match. Please re-enter.';
        } else {
            $result = customer_register($fullName, $email, $phone, $password);
            if ($result['success']) {
                $_SESSION['_cust_register_attempts'] = [];
                $_SESSION['flash_success'] = 'Account created successfully! Welcome to PRINTCASY.';
                $target = ($redirect !== '' && !str_contains($redirect, 'register.php') && !str_contains($redirect, 'login.php')) 
                    ? $redirect 
                    : 'my-orders.php';
                header('Location: ' . $target);
                exit;
            } else {
                $_SESSION['_cust_register_attempts'][] = $now;
                $error = $result['error'] ?? 'Registration failed.';
            }
        }
    }
}

$pageTitle = 'Create Your PRINTCASY Account — PRINTCASY';
$pageDescription = 'Create a PRINTCASY account to easily manage custom cover orders, save shipping addresses, and track real-time delivery.';

include __DIR__ . '/includes/header.php';
?>

  <main class="site-main auth-page-main">
    <div class="site-container">
      <div class="auth-card" style="max-width: 480px;">
        
        <div class="auth-card-header">
          <h1 class="auth-card-title">Create Account</h1>
          <p class="auth-card-subtitle">Join PRINTCASY to track and manage your phone covers</p>
        </div>

        <?php if (!empty($error)): ?>
          <div class="flash-alert flash-error" role="alert" style="margin-bottom: 1.25rem;">
            <span class="flash-icon" aria-hidden="true">⚠️</span>
            <div class="flash-text"><?= e($error) ?></div>
          </div>
        <?php endif; ?>

        <form action="register.php" method="POST" class="auth-form" novalidate>
          <input type="hidden" name="_csrf_token" value="<?= csrf_token() ?>">
          <?php if ($redirect !== ''): ?>
            <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
          <?php endif; ?>

          <div class="auth-form-group">
            <label for="regName">Full Name *</label>
            <input 
              type="text" 
              id="regName" 
              name="full_name" 
              class="auth-form-input" 
              placeholder="e.g. Rahul Sharma" 
              value="<?= e($_POST['full_name'] ?? '') ?>" 
              required 
              autofocus
            >
          </div>

          <div class="auth-form-group">
            <label for="regEmail">Email Address *</label>
            <input 
              type="email" 
              id="regEmail" 
              name="email" 
              class="auth-form-input" 
              placeholder="e.g. rahul@example.com" 
              value="<?= e($_POST['email'] ?? '') ?>" 
              required
            >
          </div>

          <div class="auth-form-group">
            <label for="regPhone">Mobile Number (Optional, for SMS updates)</label>
            <input 
              type="tel" 
              id="regPhone" 
              name="phone" 
              class="auth-form-input" 
              placeholder="e.g. 9876543210" 
              value="<?= e($_POST['phone'] ?? '') ?>"
            >
          </div>

          <div class="auth-form-group">
            <label for="regPassword">Password (Minimum 6 characters) *</label>
            <input 
              type="password" 
              id="regPassword" 
              name="password" 
              class="auth-form-input" 
              placeholder="Create a strong password" 
              required
            >
          </div>

          <div class="auth-form-group">
            <label for="regPasswordConfirm">Confirm Password *</label>
            <input 
              type="password" 
              id="regPasswordConfirm" 
              name="password_confirm" 
              class="auth-form-input" 
              placeholder="Repeat password" 
              required
            >
          </div>

          <button type="submit" class="auth-submit-btn">
            Create PRINTCASY Account
          </button>
        </form>

        <div class="auth-switch-link">
          Already have an account? <a href="login.php<?= $redirect !== '' ? '?redirect=' . urlencode($redirect) : '' ?>">Sign In here</a>
        </div>

      </div>
    </div>
  </main>

<?php
include __DIR__ . '/includes/footer.php';
?>
