<?php
/**
 * PRINTCASY - Customer Sign In Page
 *
 * Secure login with email/mobile and password authentication.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
enforce_feature_enabled('feature_login', 'Customer login is currently disabled.');

// If already logged in, redirect to my-orders.php
if (!empty($_SESSION['customer_id'])) {
    header('Location: my-orders.php');
    exit;
}

$error = null;
$redirect = trim((string) ($_GET['redirect'] ?? $_POST['redirect'] ?? ''));

// Validate redirect target to prevent open redirects
if ($redirect !== '' && !preg_match('/^[a-zA-Z0-9_\-\.\/]+\.php(\?[a-zA-Z0-9_\-=&]*)?$/', $redirect)) {
    $redirect = 'my-orders.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['_csrf_token'] ?? '');
    $now = time();
    $loginAttempts = array_values(array_filter(
        (array) ($_SESSION['_cust_login_attempts'] ?? []),
        static fn($ts): bool => is_int($ts) && ($now - $ts) < 900
    ));
    $_SESSION['_cust_login_attempts'] = $loginAttempts;

    if (!verify_csrf_token($submittedToken)) {
        $error = 'Session expired. Please refresh and try again.';
    } elseif (count($loginAttempts) >= 5) {
        $error = 'Too many failed login attempts. Please wait 15 minutes before trying again.';
    } else {
        $identity = trim((string) ($_POST['identity'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($identity === '' || $password === '') {
            $error = 'Please enter your registered email/phone and password.';
        } else {
            $customer = customer_login($identity, $password);
            if ($customer) {
                $_SESSION['_cust_login_attempts'] = [];
                $_SESSION['flash_success'] = 'Welcome back, ' . $customer['full_name'] . '!';
                $target = ($redirect !== '' && !str_contains($redirect, 'login.php')) ? $redirect : 'my-orders.php';
                header('Location: ' . $target);
                exit;
            } else {
                $_SESSION['_cust_login_attempts'][] = $now;
                $remaining = max(0, 4 - count($loginAttempts));
                $error = ($remaining > 0)
                    ? "Invalid email/phone or password. {$remaining} attempt" . ($remaining > 1 ? 's' : '') . " remaining before temporary lockout."
                    : 'Invalid email/phone or password. Account temporarily locked for 15 minutes.';
            }
        }
    }
}

$pageTitle = 'Sign In to Your Account — PRINTCASY';
$pageDescription = 'Sign in to PRINTCASY to track your mobile cover orders, access past customized designs, and enjoy faster checkout.';

include __DIR__ . '/includes/header.php';
?>

  <main class="site-main auth-page-main">
    <div class="site-container">
      <div class="auth-card">
        
        <div class="auth-card-header">
          <h1 class="auth-card-title">Sign In</h1>
          <p class="auth-card-subtitle">Manage your orders and saved custom designs</p>
        </div>

        <?php if (!empty($error)): ?>
          <div class="flash-alert flash-error" role="alert" style="margin-bottom: 1.25rem;">
            <span class="flash-icon" aria-hidden="true">⚠️</span>
            <div class="flash-text"><?= e($error) ?></div>
          </div>
        <?php endif; ?>

        <?php if (!empty($_SESSION['flash_success'])): ?>
          <div class="flash-alert flash-success" role="alert" style="margin-bottom: 1.25rem;">
            <span class="flash-icon" aria-hidden="true">✓</span>
            <div class="flash-text"><?= e($_SESSION['flash_success']) ?></div>
          </div>
          <?php unset($_SESSION['flash_success']); ?>
        <?php endif; ?>

        <form action="login.php" method="POST" class="auth-form" novalidate>
          <input type="hidden" name="_csrf_token" value="<?= csrf_token() ?>">
          <?php if ($redirect !== ''): ?>
            <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
          <?php endif; ?>

          <div class="auth-form-group">
            <label for="loginIdentity">Email Address or Mobile Number</label>
            <input 
              type="text" 
              id="loginIdentity" 
              name="identity" 
              class="auth-form-input" 
              placeholder="e.g. rahul@example.com or 9876543210" 
              value="<?= e($_POST['identity'] ?? '') ?>" 
              required 
              autofocus
            >
          </div>

          <div class="auth-form-group">
            <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 0.4rem;">
              <label for="loginPassword" style="margin-bottom: 0;">Password</label>
            </div>
            <input 
              type="password" 
              id="loginPassword" 
              name="password" 
              class="auth-form-input" 
              placeholder="Enter your password" 
              required
            >
          </div>

          <button type="submit" class="auth-submit-btn">
            Sign In to PRINTCASY
          </button>
        </form>

        <div class="auth-switch-link">
          Don't have an account? <a href="register.php<?= $redirect !== '' ? '?redirect=' . urlencode($redirect) : '' ?>">Create one now</a>
        </div>

        <div style="margin-top: 1.5rem; padding-top: 1.25rem; border-top: 1px solid var(--border-light, #E5E7EB); text-align: center;">
          <a href="track-order.php" style="font-size: 0.85rem; color: var(--color-forest-green, #0066CC); text-decoration: none; font-weight: 600;">
            🔍 Looking to track a guest order? Click here
          </a>
        </div>

      </div>
    </div>
  </main>

<?php
include __DIR__ . '/includes/footer.php';
?>
