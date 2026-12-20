<?php
/**
 * CoverCraft - Mobile Cover Store
 * Customer Order Tracking Page
 *
 * Mobile-first order lookup and tracking status page.
 * Allows customers to track their customized cover orders by Order Number
 * and verified Phone or Email.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();

$orderNumberInput = trim((string) ($_GET['order_number'] ?? $_POST['order_number'] ?? ''));
$verificationInput = trim((string) ($_GET['verify'] ?? $_POST['verify'] ?? ''));

$order = null;
$orderItems = [];
$payment = null;
$errorMessage = null;
$searched = false;

if ($orderNumberInput !== '') {
    $searched = true;

    // Session-based rate limiting for order tracking lookups (max 10 failed attempts per 15 minutes)
    $now = time();
    $attempts = array_values(array_filter(
        (array) ($_SESSION['_track_failed_attempts'] ?? []),
        static fn($ts): bool => is_int($ts) && ($now - $ts) < 900
    ));
    $_SESSION['_track_failed_attempts'] = $attempts;

    if (count($attempts) >= 10) {
        $errorMessage = 'Too many tracking attempts. Please wait 15 minutes before trying again.';
    } elseif ($verificationInput === '') {
        $errorMessage = 'Please enter both your Order Number and the mobile number or email used at checkout.';
    } else {
        $foundOrder = get_order_by_number($orderNumberInput);
        $verified = false;

        if ($foundOrder) {
            $cleanInput = strtolower(trim($verificationInput));
            $orderPhone = preg_replace('/[^0-9]/', '', (string) ($foundOrder['phone'] ?? ''));
            $inputPhone = preg_replace('/[^0-9]/', '', $cleanInput);
            $orderEmail = strtolower(trim((string) ($foundOrder['email'] ?? '')));

            // Require at least 10 digits for phone suffix matching so short inputs cannot bypass verification
            $phoneMatch = (strlen($inputPhone) >= 10 && strlen($orderPhone) >= 10 &&
                (substr($orderPhone, -10) === substr($inputPhone, -10)));
            $emailMatch = ($orderEmail !== '' && hash_equals($orderEmail, $cleanInput));

            $verified = ($phoneMatch || $emailMatch);
        }

        if (!$verified) {
            $_SESSION['_track_failed_attempts'][] = $now;
            $errorMessage = 'We could not find an order matching those details. Please check your Order Number and mobile number or email.';
        } else {
            $_SESSION['_track_failed_attempts'] = [];
            $order = $foundOrder;
            $orderId = (int) $order['id'];

            // Authorize customer session to view this order and its photos only after verification
            if (!isset($_SESSION['authorized_orders']) || !is_array($_SESSION['authorized_orders'])) {
                $_SESSION['authorized_orders'] = [];
            }
            $_SESSION['authorized_orders'][$orderId] = true;

            $orderItems = get_order_items($orderId);
            $payment = get_order_payment($orderId);
        }
    }
}

// Tracking step calculations
$statusSteps = [
    'pending'    => 1,
    'processing' => 2,
    'printing'   => 2,
    'dispatched' => 3,
    'shipped'    => 3,
    'delivered'  => 4,
    'cancelled'  => 0,
];

$currentStatus = strtolower($order['order_status'] ?? 'pending');
$currentStep = $statusSteps[$currentStatus] ?? 1;

$pageTitle = 'Track Your Order — PRINTCASY';
$pageDescription = 'Track your custom mobile phone cover order status, delivery partner and dispatch details.';

include __DIR__ . '/includes/header.php';
?>

  <main class="site-main page-container" id="main-content">
    <div class="site-container track-order-container">

      <!-- Breadcrumbs -->
      <nav class="breadcrumb-nav" aria-label="Breadcrumb">
        <ol class="breadcrumb-list">
          <li class="breadcrumb-item"><a href="index.php">Home</a></li>
          <li class="breadcrumb-separator">/</li>
          <li class="breadcrumb-item active" aria-current="page">Track Order</li>
        </ol>
      </nav>

      <!-- Page Header -->
      <div class="track-header-card">
        <div class="track-header-icon" aria-hidden="true">📦</div>
        <h1 class="track-title">Track Your Order</h1>
        <p class="track-subtitle">Enter your Order Number and phone/email to check real-time printing and delivery status.</p>
      </div>

      <!-- Tracking Lookup Form -->
      <div class="track-form-card">
        <form action="track-order.php" method="GET" class="track-form" id="trackOrderForm">
          <div class="form-group">
            <label for="track_order_number" class="form-label">
              Order Number <span class="required-star">*</span>
            </label>
            <input 
              type="text" 
              name="order_number" 
              id="track_order_number" 
              class="form-input" 
              placeholder="e.g. CC-20261118-XXXX" 
              value="<?= e($orderNumberInput) ?>" 
              required
              autocomplete="off"
            >
          </div>

          <div class="form-group">
            <label for="track_verify" class="form-label">
              Mobile Number or Email <span class="required-star">*</span>
            </label>
            <input 
              type="text" 
              name="verify" 
              id="track_verify" 
              class="form-input" 
              placeholder="10-digit phone or email used at checkout" 
              value="<?= e($verificationInput) ?>"
              required
              autocomplete="tel"
            >
          </div>

          <button type="submit" class="primary-btn track-submit-btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="11" cy="11" r="8"></circle>
              <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <span>Track Order Status</span>
          </button>
        </form>
      </div>

      <?php if ($errorMessage): ?>
        <div class="flash-alert flash-error" role="alert">
          <span class="flash-icon" aria-hidden="true">⚠️</span>
          <div class="flash-text"><?= e($errorMessage) ?></div>
        </div>
      <?php endif; ?>

      <?php if ($order): ?>
        <!-- Order Tracking Results Card -->
        <div class="track-result-card">

          <!-- Order Summary Header -->
          <div class="track-result-header">
            <div>
              <span class="order-ref-badge"><?= e($order['order_number']) ?></span>
              <h2 class="track-customer-name">Order for <?= e($order['customer_name']) ?></h2>
              <span class="track-order-date">Placed on <?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></span>
            </div>
            <div class="track-status-pill-wrap">
              <span class="status-pill status-<?= e(strtolower($order['order_status'])) ?>">
                ● <?= strtoupper(e($order['order_status'])) ?>
              </span>
            </div>
          </div>

          <!-- Visual Progress Stepper -->
          <div class="tracking-stepper-wrap">
            <div class="tracking-stepper">
              
              <!-- Step 1: Placed -->
              <div class="step-item <?= $currentStep >= 1 ? 'completed' : '' ?> <?= $currentStep === 1 ? 'current' : '' ?>">
                <div class="step-circle">
                  <?= $currentStep > 1 ? '✓' : '1' ?>
                </div>
                <div class="step-label-group">
                  <span class="step-title">Order Placed</span>
                  <span class="step-sub">Payment Verified</span>
                </div>
              </div>

              <!-- Step 2: Custom Printing -->
              <div class="step-item <?= $currentStep >= 2 ? 'completed' : '' ?> <?= $currentStep === 2 ? 'current' : '' ?>">
                <div class="step-circle">
                  <?= $currentStep > 2 ? '✓' : '2' ?>
                </div>
                <div class="step-label-group">
                  <span class="step-title">Custom Printing</span>
                  <span class="step-sub">Precision Crafting</span>
                </div>
              </div>

              <!-- Step 3: Dispatched -->
              <div class="step-item <?= $currentStep >= 3 ? 'completed' : '' ?> <?= $currentStep === 3 ? 'current' : '' ?>">
                <div class="step-circle">
                  <?= $currentStep > 3 ? '✓' : '3' ?>
                </div>
                <div class="step-label-group">
                  <span class="step-title">Dispatched</span>
                  <span class="step-sub"><?= !empty($order['courier_name']) ? e($order['courier_name']) : 'In Transit' ?></span>
                </div>
              </div>

              <!-- Step 4: Delivered -->
              <div class="step-item <?= $currentStep >= 4 ? 'completed' : '' ?> <?= $currentStep === 4 ? 'current' : '' ?>">
                <div class="step-circle">
                  <?= $currentStep >= 4 ? '✓' : '4' ?>
                </div>
                <div class="step-label-group">
                  <span class="step-title">Delivered</span>
                  <span class="step-sub"><?= !empty($order['delivered_at']) ? date('d M Y', strtotime($order['delivered_at'])) : 'To Doorstep' ?></span>
                </div>
              </div>

            </div>
          </div>

          <!-- Shipping / Courier Details (if dispatched) -->
          <?php if (!empty($order['tracking_number']) || !empty($order['courier_name'])): ?>
            <div class="courier-info-box">
              <div class="courier-item">
                <span class="courier-label">Courier Partner:</span>
                <strong class="courier-val"><?= e($order['courier_name'] ?: 'Standard Express') ?></strong>
              </div>
              <?php if (!empty($order['tracking_number'])): ?>
                <div class="courier-item">
                  <span class="courier-label">Tracking Number / AWB:</span>
                  <strong class="courier-val courier-awb"><?= e($order['tracking_number']) ?></strong>
                </div>
              <?php endif; ?>
              <?php if (!empty($order['dispatched_at'])): ?>
                <div class="courier-item">
                  <span class="courier-label">Dispatched At:</span>
                  <span class="courier-val"><?= date('d M Y, h:i A', strtotime($order['dispatched_at'])) ?></span>
                </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <!-- Ordered Items List -->
          <div class="track-items-section">
            <h3 class="track-section-title">Customized Covers in this Order</h3>
            <div class="track-items-list">
              <?php foreach ($orderItems as $item): ?>
                <?php
                  $pName = $item['product_name_snapshot'] ?? $item['product_name'] ?? 'Custom Cover';
                  $pBrand = $item['phone_brand_snapshot'] ?? $item['phone_brand'] ?? '';
                  $pModel = $item['phone_model_snapshot'] ?? $item['phone_model'] ?? '';
                  $unitPrice = $item['formatted_unit_price'] ?? format_inr_price((float)$item['unit_price']);
                  $subtotal = $item['formatted_subtotal'] ?? format_inr_price((float)$item['subtotal']);
                ?>
                <div class="track-item-card">
                  <div class="track-item-images">
                    <img 
                      src="<?= e($item['product_image'] ?: 'assets/images/products/cover-1-front.svg') ?>" 
                      alt="<?= e($pName) ?>" 
                      class="track-cover-thumb"
                      loading="lazy"
                    >
                    <?php if (!empty($item['design_id'])): ?>
                      <div class="track-custom-photo" title="Customer uploaded photo">
                        <img 
                          src="view-upload.php?order_item_id=<?= (int)$item['order_item_id'] ?>" 
                          alt="Custom photo for <?= e($pBrand . ' ' . $pModel) ?>"
                          loading="lazy"
                        >
                        <span class="photo-label">Your Photo</span>
                      </div>
                    <?php endif; ?>
                  </div>

                  <div class="track-item-meta">
                    <h4 class="track-item-name"><?= e($pName) ?></h4>
                    <p class="track-item-device">
                      📱 <strong><?= e($pBrand) ?></strong> · <?= e($pModel) ?>
                    </p>
                    <div class="track-item-pricing">
                      <span>Qty: <strong><?= (int) $item['quantity'] ?></strong></span>
                      <span>Price: <strong><?= e($unitPrice) ?></strong></span>
                      <span>Subtotal: <strong><?= e($subtotal) ?></strong></span>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Delivery & Payment Summary -->
          <div class="track-footer-grid">
            <div class="track-delivery-box">
              <h4 class="box-title">📍 Delivery Address</h4>
              <p class="address-text"><?= nl2br(e($order['delivery_address'])) ?></p>
              <p class="contact-text">Contact: <?= e($order['phone']) ?> · <?= e($order['email']) ?></p>
            </div>

            <div class="track-payment-box">
              <h4 class="box-title">💳 Payment Details</h4>
              <div class="pay-row">
                <span>Payment Status:</span>
                <strong class="text-success"><?= strtoupper(e($order['payment_status'])) ?></strong>
              </div>
              <div class="pay-row">
                <span>Total Paid:</span>
                <strong><?= e($order['formatted_total']) ?></strong>
              </div>
              <?php if (!empty($payment['gateway_payment_id'])): ?>
                <div class="pay-row">
                  <span>Razorpay ID:</span>
                  <code class="mono-code"><?= e($payment['gateway_payment_id']) ?></code>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <!-- Actions -->
          <div class="track-actions-row">
            <a href="index.php#catalog" class="secondary-btn">
              <span>← Order Another Custom Cover</span>
            </a>
          </div>

        </div>
      <?php elseif (!$searched): ?>
        <!-- Helpful initial guidance -->
        <div class="track-guide-card">
          <div class="guide-item">
            <span class="guide-icon">🔍</span>
            <div class="guide-text">
              <strong>Where do I find my Order Number?</strong>
              <p>Your order reference was displayed on the order confirmation screen after checkout (e.g. <code>CC-20261118-XXXX</code>).</p>
            </div>
          </div>
          <div class="guide-item">
            <span class="guide-icon">⚡</span>
            <div class="guide-text">
              <strong>How fast are custom covers printed?</strong>
              <p>Custom phone covers are typically precision-printed and dispatched within 24 to 48 hours.</p>
            </div>
          </div>
        </div>
      <?php endif; ?>

    </div>
  </main>

<?php
include __DIR__ . '/includes/footer.php';
?>
