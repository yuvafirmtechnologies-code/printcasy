<?php
/**
 * CoverCraft - Mobile Cover Store
 * Payment Failed / Cancelled Handler (Phase 4)
 *
 * Displays a clean, reassuring notice when a payment attempt fails or is dismissed.
 * Preserves customer cart items and custom designs, offering immediate retry.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();

$orderId = isset($_GET['order_id']) ? (int) $_GET['order_id'] : 0;
$errorMessage = sanitize_text($_GET['error'] ?? 'Your payment could not be completed or was cancelled.');

// If order ID was passed, update payment status to failed in database
if ($orderId > 0) {
    update_order_payment_failure($orderId, $errorMessage);
}

$pageTitle = 'Payment Incomplete — PRINTCASY';
$pageDescription = 'Your payment could not be completed. Your cart items and custom phone cover designs are safe.';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-container" id="main-content">
  <div class="checkout-wrapper">
    <div class="payment-status-card payment-status-failed">
      <div class="status-icon-wrapper failed-icon">
        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <circle cx="12" cy="12" r="10"></circle>
          <line x1="15" y1="9" x2="9" y2="15"></line>
          <line x1="9" y1="9" x2="15" y2="15"></line>
        </svg>
      </div>

      <h1 class="status-title">Payment Not Completed</h1>
      <p class="status-subtitle"><?= e($errorMessage) ?></p>

      <div class="status-reassurance-box">
        <div class="reassurance-item">
          <span class="reassurance-icon">🛒</span>
          <div>
            <strong>Your cart is safe</strong>
            <p>Your customized cover models and uploaded photos are still saved in your shopping cart. You have not been charged.</p>
          </div>
        </div>
      </div>

      <div class="status-actions">
        <a href="checkout.php" class="primary-btn">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="1 4 1 10 7 10"></polyline>
            <polyline points="23 20 23 14 17 14"></polyline>
            <path d="M20.49 9A9 9 0 0 0 5.64 5.64L1 10m22 4l-4.64 4.36A9 9 0 0 1 3.51 15"></path>
          </svg>
          <span>Retry Payment</span>
        </a>
        <a href="cart.php" class="secondary-btn">
          <span>Return to Cart</span>
        </a>
        <a href="index.php" class="secondary-btn">
          <span>Continue Shopping</span>
        </a>
      </div>
    </div>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

