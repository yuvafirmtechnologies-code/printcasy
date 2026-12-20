<?php
/**
 * CoverCraft - Mobile Cover Store
 * Order Confirmation & Receipt Page (Phase 4)
 *
 * Displays confirmed order details, payment reference, customer delivery address,
 * and purchased phone covers with uploaded custom photos.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/admin/includes/admin_auth.php';

start_secure_session();

$orderNumber = trim((string) ($_GET['order_number'] ?? ''));
if (empty($orderNumber)) {
    header('Location: index.php');
    exit;
}

$order = get_order_by_number($orderNumber);
if (!$order) {
    http_response_code(404);
    $pageTitle = 'Order Not Found — PRINTCASY';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <main class="page-container" id="main-content">
      <div class="empty-state-card">
        <h2>Order Not Found</h2>
        <p>We could not find an order matching reference <strong><?= e($orderNumber) ?></strong>.</p>
        <a href="index.php" class="primary-btn"><span>Back to Store</span></a>
      </div>
    </main>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// Strict authorization: only session order owner, logged-in customer owner, or admin
$orderId = (int) $order['id'];
$isAuthorized = false;
if (!empty($_SESSION['authorized_orders'][$orderId])) {
    $isAuthorized = true;
} elseif (!empty($_SESSION['customer_id']) && !empty($order['customer_id']) && (int) $order['customer_id'] === (int) $_SESSION['customer_id']) {
    $isAuthorized = true;
} elseif (is_admin_logged_in()) {
    $isAuthorized = true;
}

if (!$isAuthorized) {
    http_response_code(403);
    $pageTitle = 'Unauthorized Order Access — PRINTCASY';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <main class="page-container" id="main-content">
      <div class="empty-state-card">
        <h2>Access Denied</h2>
        <p>You are not authorized to view confirmation details for order <strong><?= e($orderNumber) ?></strong>. Please sign in or use <a href="track-order.php">Track Order</a>.</p>
        <a href="index.php" class="primary-btn"><span>Back to Store</span></a>
      </div>
    </main>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// Never show order confirmation unless server-side payment verification marked order as paid or partially_paid
if (!in_array($order['payment_status'], ['paid', 'partially_paid'], true)) {
    if ($order['payment_status'] === 'failed') {
        header('Location: payment-failed.php?order_id=' . $orderId . '&error=' . urlencode('Payment for this order was not completed.'));
        exit;
    }
    http_response_code(402);
    $pageTitle = 'Payment Pending — ' . e($order['order_number']) . ' — PRINTCASY';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <main class="page-container" id="main-content">
      <div class="empty-state-card">
        <h2>Payment Verification Pending</h2>
        <p>Order <strong><?= e($order['order_number']) ?></strong> has not been confirmed as paid yet (current status: <strong><?= strtoupper(e($order['payment_status'])) ?></strong>).</p>
        <a href="checkout.php" class="primary-btn"><span>Return to Checkout</span></a>
      </div>
    </main>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$orderItems = get_order_items((int) $order['id']);
$payment = get_order_payment((int) $order['id']);

$pageTitle = 'Order Confirmed — ' . e($order['order_number']) . ' — PRINTCASY';
$pageDescription = 'Thank you for your order! Your customized phone covers are being processed for printing.';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-container" id="main-content">
  <div class="order-success-wrapper">
    <!-- Success Banner -->
    <div class="order-success-hero">
      <div class="success-icon-badge">
        <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
          <polyline points="22 4 12 14.01 9 11.01"></polyline>
        </svg>
      </div>
      <span class="order-received-tag">Order Received</span>
      <h1 class="order-success-title">Thank You, <?= e($order['customer_name']) ?>!</h1>
      <p class="order-success-subtitle">
        Your order <strong><?= e($order['order_number']) ?></strong> has been placed and payment is confirmed.
        We have begun preparing your customized covers.
      </p>
    </div>

    <!-- Key Metadata Cards Grid -->
    <div class="order-meta-grid">
      <div class="meta-card">
        <span class="meta-card-label">Order Number</span>
        <span class="meta-card-value order-ref-mono"><?= e($order['order_number']) ?></span>
      </div>
      <?php
        $ordTotalF = (float) ($order['total_amount'] ?? 0);
        $advPaidF = (float) ($order['advance_paid'] ?? 0);
        $ordAdvPct = ($ordTotalF > 0 && $advPaidF > 0) ? (int) round(($advPaidF / $ordTotalF) * 100) : (int) site_setting('partial_cod_advance_pct', '25');
        $ordBalPct = max(0, 100 - $ordAdvPct);
      ?>
      <div class="meta-card">
        <span class="meta-card-label">Payment Status</span>
        <span class="meta-card-value status-pill <?= $order['payment_status'] === 'partially_paid' ? 'status-pending' : 'status-paid' ?>">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg>
          <?= $order['payment_status'] === 'partially_paid' ? "PARTIALLY PAID ({$ordAdvPct}% ADVANCE)" : strtoupper(e($order['payment_status'])) ?>
        </span>
      </div>
      <div class="meta-card">
        <span class="meta-card-label">Payment Reference</span>
        <span class="meta-card-value mono-small">
          <?= !empty($payment['gateway_payment_id']) ? e($payment['gateway_payment_id']) : 'Online (Razorpay)' ?>
        </span>
      </div>
      <div class="meta-card">
        <span class="meta-card-label">Order Placed On</span>
        <span class="meta-card-value">
          <?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?>
        </span>
      </div>
    </div>

    <div class="order-details-grid">
      <!-- Left Column: Purchased Items -->
      <div class="order-items-column">
        <div class="card order-section-card">
          <div class="card-header">
            <h2 class="card-title">Customized Covers in this Order (<?= count($orderItems) ?>)</h2>
          </div>
          <div class="order-items-list">
            <?php foreach ($orderItems as $item): ?>
              <article class="order-item-row">
                <div class="order-item-media">
                  <img 
                    src="<?= e($item['product_image']) ?>" 
                    alt="<?= e($item['product_name_snapshot']) ?>" 
                    class="item-product-img"
                    loading="lazy"
                  >
                </div>

                <div class="order-item-info">
                  <h3 class="order-item-title"><?= e($item['product_name_snapshot']) ?></h3>
                  
                  <div class="item-specs-badge">
                    <span class="spec-tag brand-tag">Brand: <?= e($item['phone_brand_snapshot']) ?></span>
                    <span class="spec-tag model-tag">Model: <?= e($item['phone_model_snapshot']) ?></span>
                  </div>

                  <?php if (!empty($item['photo_preview_url'])): ?>
                    <div class="item-custom-photo-row">
                      <img 
                        src="<?= e($item['photo_preview_url']) ?>" 
                        alt="Your uploaded photo for <?= e($item['phone_model_snapshot']) ?>" 
                        class="item-upload-thumb"
                      >
                      <div class="upload-meta">
                        <span class="upload-label">Custom Photo Applied</span>
                        <span class="upload-filename"><?= e($item['original_filename']) ?></span>
                      </div>
                    </div>
                  <?php endif; ?>

                  <div class="order-item-price-row">
                    <span class="unit-price"><?= e($item['formatted_unit_price']) ?> × <?= (int) $item['quantity'] ?></span>
                    <span class="line-subtotal"><?= e($item['formatted_subtotal']) ?></span>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- Right Column: Delivery Address & Financial Summary -->
      <div class="order-summary-column">
        <!-- Delivery Address Card -->
        <div class="card order-section-card">
          <div class="card-header">
            <h2 class="card-title">Delivery Address</h2>
          </div>
          <div class="card-body">
            <p class="customer-name-heading"><strong><?= e($order['customer_name']) ?></strong></p>
            <p class="customer-contact-text">
              <span>📞 <?= e($order['phone']) ?></span><br>
              <span>✉️ <?= e($order['email']) ?></span>
            </p>
            <div class="customer-address-box">
              <?= nl2br(e($order['delivery_address'])) ?>
            </div>
          </div>
        </div>

        <!-- Payment Breakdown Card -->
        <div class="card order-section-card">
          <div class="card-header">
            <h2 class="card-title">Payment Summary</h2>
          </div>
          <div class="card-body summary-body">
            <div class="summary-line">
              <span>Items Subtotal:</span>
              <span><?= e($order['formatted_subtotal']) ?></span>
            </div>
            <div class="summary-line">
              <span>Delivery / Shipping:</span>
              <span><?= e($order['formatted_shipping']) ?></span>
            </div>
            <hr class="summary-divider">
            <div class="summary-line summary-total-line">
              <span>Order Total:</span>
              <span class="final-total"><?= e($order['formatted_total']) ?></span>
            </div>
            <?php if (($order['payment_option'] ?? 'full_prepaid') === 'partial_cod_25'): ?>
              <div class="summary-line" style="color: #16A34A; font-weight: 700;">
                <span>Advance Paid Online (<?= $ordAdvPct ?>%):</span>
                <span><?= format_inr_price((float) ($order['advance_paid'] ?? 0)) ?></span>
              </div>
              <div class="summary-line" style="color: #0B1F3A; font-weight: 700;">
                <span>COD Balance on Delivery (<?= $ordBalPct ?>%):</span>
                <span><?= format_inr_price((float) ($order['cod_balance'] ?? 0)) ?></span>
              </div>
              <p class="payment-method-note" style="background: #EFF6FF; border: 1px solid #BFDBFE; padding: 0.5rem 0.65rem; border-radius: 6px; color: #0B1F3A;">
                Delivery Payment Status: <strong>COD Pending</strong> (Pay <?= format_inr_price((float) ($order['cod_balance'] ?? 0)) ?> to courier on delivery)
              </p>
            <?php else: ?>
              <p class="payment-method-note">
                Paid securely via <strong>Razorpay</strong> (<?= !empty($payment['payment_method']) ? strtoupper(e($payment['payment_method'])) : 'Online' ?>)
              </p>
            <?php endif; ?>
          </div>
        </div>

        <!-- Actions -->
        <div class="order-page-actions">
          <a href="track-order.php?order_number=<?= urlencode($order['order_number']) ?>" class="primary-btn full-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16v-2"></path>
              <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
              <line x1="12" y1="22.08" x2="12" y2="12"></line>
            </svg>
            <span>Track This Order</span>
          </a>
          <a href="index.php" class="secondary-btn full-btn">
            <span>Continue Shopping</span>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
          </a>
          <button type="button" class="outline-btn full-btn print-receipt-btn" onclick="window.print();">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <polyline points="6 9 6 2 18 2 18 9"></polyline>
              <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
              <rect x="6" y="14" width="12" height="8"></rect>
            </svg>
            <span>Print Receipt</span>
          </button>
        </div>

        <div class="order-policies-links" aria-label="Order Policies">
          <a href="terms-and-conditions.php">Terms &amp; Conditions</a>
          <span aria-hidden="true">•</span>
          <a href="shipping-policy.php">Shipping &amp; Delivery Policy</a>
          <span aria-hidden="true">•</span>
          <a href="cancellation-refund-policy.php">Cancellation &amp; Refund Policy</a>
          <span aria-hidden="true">•</span>
          <a href="privacy-policy.php">Privacy Policy</a>
        </div>
      </div>
    </div>
  </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

