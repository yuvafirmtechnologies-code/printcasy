<?php
/**
 * PRINTCASY - Mobile Cover Store
 * Guest Checkout & Razorpay Integration Page
 *
 * Collects guest customer information and delivery address, displays verified
 * order summary, and initiates Razorpay Standard Web Checkout.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
enforce_feature_enabled('feature_checkout', 'Checkout is currently paused by the store administrator.');
if (!is_feature_enabled('checkout_guest_enabled', true) && empty($_SESSION['customer_id'])) {
    $_SESSION['flash_error'] = 'Please sign in to proceed to checkout.';
    header('Location: login.php');
    exit;
}

// 1. Verify that shopping cart is not empty
$cartItems = get_cart_items();
if (empty($cartItems)) {
    header('Location: cart.php');
    exit;
}

// 1b. Verify all cart items are still active
foreach ($cartItems as $ci) {
    if (($ci['product_status'] ?? 'active') !== 'active') {
        $_SESSION['flash_error'] = "'{$ci['product_name']}' is currently unavailable. Please remove or replace it in your cart before checking out.";
        header('Location: cart.php');
        exit;
    }
}

$totals = get_cart_totals(null, 'full_prepaid');
$indianStates = get_indian_states();
$loggedInCust = get_logged_in_customer();

$emailRequired = is_feature_enabled('checkout_email_required', false);
$landmarkRequired = is_feature_enabled('checkout_landmark_required', false);
$pinLookupEnabled = is_feature_enabled('checkout_pin_lookup_enabled', true);
$razorpayEnabled = is_feature_enabled('razorpay_enabled', true);
$fullOnlineEnabled = $razorpayEnabled && is_feature_enabled('payment_full_online_enabled', true);
$partialCodEnabled = $razorpayEnabled && is_feature_enabled('payment_partial_cod_enabled', true);
$defaultOpt = $fullOnlineEnabled ? 'full_prepaid' : ($partialCodEnabled ? 'partial_cod_25' : '');

$advPctRaw = (float) site_setting('partial_cod_advance_pct', '25');
$advPct = (int) round(max(1.0, min(99.0, $advPctRaw)));
$balPct = 100 - $advPct;
$codFeeFloat = max(0.0, (float) site_setting('shipping_cod_fee', '0'));
$minAdvFloat = max(0.0, (float) site_setting('partial_cod_min_advance', '0.00'));

$totalsPartial = null;
$splitPreview = null;
if ($defaultOpt === 'partial_cod_25') {
    $totalsPartial = get_cart_totals(null, 'partial_cod_25');
    $splitPreview = calculate_split_payment((float) $totalsPartial['total_amount'], 'partial_cod_25');
}

$pageTitle = 'Secure Checkout — PRINTCASY';
$pageDescription = 'Complete your order for customized mobile back covers with secure online payment via Razorpay.';
require_once __DIR__ . '/includes/header.php';
?>

<main class="page-container" id="main-content">
  <div class="checkout-wrapper">
    <!-- Breadcrumb Navigation -->
    <nav class="breadcrumb-nav" aria-label="Breadcrumbs">
      <a href="index.php">Home</a>
      <span class="breadcrumb-separator" aria-hidden="true">/</span>
      <a href="cart.php">Shopping Cart</a>
      <span class="breadcrumb-separator" aria-hidden="true">/</span>
      <span class="breadcrumb-current" aria-current="page">Checkout</span>
    </nav>

    <!-- Compact Progress Indicator -->
    <div class="pc-checkout-progress" aria-label="Checkout Steps">
      <span class="pc-prog-step is-active">1. Details</span>
      <span class="pc-prog-sep" aria-hidden="true">→</span>
      <span class="pc-prog-step is-active">2. Address</span>
      <span class="pc-prog-sep" aria-hidden="true">→</span>
      <span class="pc-prog-step is-active">3. Payment</span>
    </div>

    <!-- Global Alert / Notice Container -->
    <div id="checkout-alert" class="alert-box alert-error" style="display: none;" role="alert">
      <span class="alert-message"></span>
    </div>

    <form id="checkout-form" novalidate>
      <?= csrf_field() ?>

      <div class="checkout-grid">
        <!-- Left Column: Customer & Delivery Information -->
        <div class="checkout-form-column">
          <!-- Step 1: Customer Contact Details -->
          <section class="checkout-section-card" aria-labelledby="heading-customer">
            <div class="checkout-card-header">
              <span class="checkout-step-number">1</span>
              <h2 id="heading-customer" class="checkout-card-title">Customer Contact Details</h2>
            </div>

            <div class="form-grid">
              <div class="form-group">
                <label for="customer_name" class="form-label">
                  <span>Full Name <span class="label-required">*</span></span>
                </label>
                <input 
                  type="text" 
                  id="customer_name" 
                  name="customer_name" 
                  class="form-input" 
                  placeholder="Enter your full name" 
                  autocomplete="name" 
                  value="<?= e($loggedInCust['full_name'] ?? '') ?>"
                  required
                >
                <div class="form-error-feedback" id="err-customer_name"></div>
              </div>

              <div class="form-row-2col">
                <div class="form-group">
                  <label for="phone" class="form-label">
                    <span>Mobile Number <span class="label-required">*</span></span>
                  </label>
                  <div class="input-with-prefix">
                    <span class="input-prefix">+91</span>
                    <input 
                      type="tel" 
                      inputmode="numeric"
                      id="phone" 
                      name="phone" 
                      class="form-input" 
                      placeholder="9876543210" 
                      maxlength="10" 
                      autocomplete="tel-national" 
                      value="<?= e(preg_replace('/[^0-9]/', '', substr($loggedInCust['phone'] ?? '', -10))) ?>"
                      required
                    >
                  </div>
                  <div class="form-error-feedback" id="err-phone"></div>
                </div>

                <div class="form-group">
                  <label for="email" class="form-label">
                    <span>Email Address <?= $emailRequired ? '<span class="label-required">*</span>' : '<span class="label-optional">(Optional)</span>' ?></span>
                  </label>
                  <input 
                    type="email" 
                    inputmode="email"
                    id="email" 
                    name="email" 
                    class="form-input" 
                    placeholder="name@example.com<?= $emailRequired ? '' : ' (optional)' ?>" 
                    autocomplete="email" 
                    value="<?= e($loggedInCust['email'] ?? '') ?>"
                    <?= $emailRequired ? 'required' : '' ?>
                  >
                  <div class="form-error-feedback" id="err-email"></div>
                </div>
              </div>
            </div>
          </section>

          <!-- Step 2: Delivery Address -->
          <section class="checkout-section-card" aria-labelledby="heading-address">
            <div class="checkout-card-header">
              <span class="checkout-step-number">2</span>
              <h2 id="heading-address" class="checkout-card-title">Shipping & Delivery Address</h2>
            </div>

            <div class="form-grid">
              <div class="form-group">
                <label for="house" class="form-label">
                  <span>Flat / House No. / Building / Apartment <span class="label-required">*</span></span>
                </label>
                <input 
                  type="text" 
                  id="house" 
                  name="house" 
                  class="form-input" 
                  placeholder="e.g. Flat 402, Royal Residency" 
                  autocomplete="address-line1" 
                  required
                >
                <div class="form-error-feedback" id="err-house"></div>
              </div>

              <div class="form-group">
                <label for="street" class="form-label">
                  <span>Street / Area / Locality <span class="label-required">*</span></span>
                </label>
                <input 
                  type="text" 
                  id="street" 
                  name="street" 
                  class="form-input" 
                  placeholder="e.g. MG Road, Indiranagar" 
                  autocomplete="address-line2" 
                  required
                >
                <div class="form-error-feedback" id="err-street"></div>
              </div>

              <div class="form-group">
                <label for="landmark" class="form-label">
                  <span>Landmark <?= $landmarkRequired ? '<span class="label-required">*</span>' : '<span class="label-optional">(Optional)</span>' ?></span>
                </label>
                <input 
                  type="text" 
                  id="landmark" 
                  name="landmark" 
                  class="form-input" 
                  placeholder="e.g. Near Metro Station / Behind City Hospital"
                  <?= $landmarkRequired ? 'required' : '' ?>
                >
                <div class="form-error-feedback" id="err-landmark"></div>
              </div>

              <div class="form-group">
                <label for="pincode" class="form-label">
                  <span>PIN Code <span class="label-required">*</span></span>
                </label>
                <input 
                  type="text" 
                  inputmode="numeric"
                  pattern="[0-9]*"
                  id="pincode" 
                  name="pincode" 
                  class="form-input pc-pincode-input" 
                  placeholder="560038" 
                  maxlength="6" 
                  autocomplete="postal-code" 
                  required
                >
                <div class="form-error-feedback" id="err-pincode"></div>
              </div>

              <div class="form-row-2col pc-city-state-row">
                <div class="form-group">
                  <label for="city" class="form-label">
                    <span>City / Town <span class="label-required">*</span></span>
                  </label>
                  <input 
                    type="text" 
                    id="city" 
                    name="city" 
                    class="form-input" 
                    placeholder="e.g. Bengaluru" 
                    autocomplete="address-level2" 
                    required
                  >
                  <div class="form-error-feedback" id="err-city"></div>
                </div>

                <div class="form-group">
                  <label for="state" class="form-label">
                    <span>State / UT <span class="label-required">*</span></span>
                  </label>
                  <select id="state" name="state" class="form-select" autocomplete="address-level1" required>
                    <option value="">Select State</option>
                    <?php foreach ($indianStates as $st): ?>
                      <option value="<?= e($st) ?>"><?= e($st) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <div class="form-error-feedback" id="err-state"></div>
                </div>
              </div>
            </div>
          </section>
        </div>

        <!-- Right Column: Compact Order Summary & Payment Options -->
        <aside class="checkout-summary-column" aria-labelledby="heading-summary">
          <div class="checkout-summary-card">
            <div class="summary-heading-row">
              <div>
                <h2 id="heading-summary" class="summary-heading">Order Summary</h2>
                <span class="pc-summary-compact-line">
                  <?= (int) $totals['item_count'] ?> item<?= $totals['item_count'] > 1 ? 's' : '' ?> • <?= e($totals['formatted_total']) ?>
                </span>
              </div>
              <button type="button" class="pc-toggle-order-btn" id="toggleOrderDetailsBtn" aria-expanded="false" aria-controls="checkoutItemsCollapsible">
                View Order Details ▾
              </button>
            </div>

            <!-- Collapsible Items List (Hidden by default on mobile, toggleable) -->
            <div class="checkout-items-list is-collapsed" id="checkoutItemsCollapsible" role="list">
              <?php foreach ($cartItems as $item): ?>
                <div class="checkout-item-compact" role="listitem">
                  <img 
                    src="<?= e($item['product_image']) ?>" 
                    alt="<?= e($item['product_name']) ?>" 
                    class="checkout-item-thumb"
                    loading="lazy"
                  >
                  <div class="checkout-item-details">
                    <h3 class="checkout-item-title"><?= e($item['product_name']) ?></h3>
                    <div style="display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap;">
                      <span class="checkout-item-device"><?= e($item['phone_brand']) ?> • <?= e($item['phone_model']) ?></span>
                      <?php if (!empty($item['cover_type'])): ?>
                        <span class="cover-type-cart-badge" style="background: #0066CC; color: #fff; font-size: 0.7rem; font-weight: 700; padding: 0.1rem 0.45rem; border-radius: 4px;">
                          <?= e($item['cover_type_label'] ?? $item['cover_type']) ?>
                        </span>
                      <?php endif; ?>
                    </div>

                    <?php if (!empty($item['design_id'])): ?>
                      <div class="item-uploaded-photo-pill" title="Uploaded customer design: <?= e($item['original_filename']) ?>">
                        <img src="<?= e($item['photo_preview_url']) ?>" alt="Thumbnail">
                        <span>Your Photo Attached</span>
                      </div>
                    <?php endif; ?>

                    <div class="checkout-item-pricing">
                      <span class="checkout-item-qty">Qty: <?= (int) $item['quantity'] ?></span>
                      <div class="checkout-item-subtotal-group">
                        <span class="checkout-item-subtotal"><?= e($item['formatted_subtotal']) ?></span>
                        <?php if (!empty($item['has_sale'])): ?>
                          <span class="checkout-item-savings" title="Total saved on this item">
                            (Saved <?= format_inr_price(((float) $item['regular_price'] - (float) $item['unit_price']) * (int) $item['quantity']) ?>)
                          </span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <!-- Financial Breakdown -->
            <div class="checkout-breakdown">
              <div class="breakdown-row">
                <span>Items Subtotal</span>
                <span><?= e($totals['formatted_subtotal']) ?></span>
              </div>

              <div class="breakdown-row">
                <span>Delivery Charges</span>
                <?php if ($totals['base_shipping_charge'] == 0): ?>
                  <span class="shipping-free-tag">FREE</span>
                <?php else: ?>
                  <span><?= format_inr_price((float) $totals['base_shipping_charge']) ?></span>
                <?php endif; ?>
              </div>

              <div class="breakdown-row" id="cod-fee-row" style="<?= ($defaultOpt === 'partial_cod_25' && $codFeeFloat > 0) ? '' : 'display: none;' ?>">
                <span>COD Charge</span>
                <span id="cod-fee-value"><?= ($defaultOpt === 'partial_cod_25' && $totalsPartial) ? e($totalsPartial['formatted_cod_fee']) : '' ?></span>
              </div>

              <div class="breakdown-row total-row">
                <span>Total Order Value</span>
                <span class="total-amount-display" id="checkoutTotalDisplay"><?= e(($defaultOpt === 'partial_cod_25' && $totalsPartial) ? $totalsPartial['formatted_total'] : $totals['formatted_total']) ?></span>
              </div>

              <div class="breakdown-row" id="partial-advance-row" style="<?= $defaultOpt === 'partial_cod_25' ? '' : 'display: none;' ?> color: #0066CC; font-weight: 700;">
                <span>Partial Payable Amount (<?= $advPct ?>%)</span>
                <span id="partial-advance-value"><?= ($defaultOpt === 'partial_cod_25' && $splitPreview) ? ('₹' . number_format($splitPreview['online_amount'], 2)) : '' ?></span>
              </div>
              <div class="breakdown-row" id="partial-cod-balance-row" style="<?= $defaultOpt === 'partial_cod_25' ? '' : 'display: none;' ?> color: #0B1F3A; font-weight: 700;">
                <span>Remaining Amount to Pay in COD</span>
                <span id="partial-cod-balance-value"><?= ($defaultOpt === 'partial_cod_25' && $splitPreview) ? ('₹' . number_format($splitPreview['cod_balance'], 2)) : '' ?></span>
              </div>
            </div>

            <!-- Payment Option Selector -->
            <div class="payment-option-selector" role="radiogroup" aria-label="Payment Option">
              <div class="payment-option-heading">Choose Payment Option</div>

              <?php if ($fullOnlineEnabled): ?>
              <label class="payment-option-card <?= $defaultOpt === 'full_prepaid' ? 'is-selected' : '' ?>" id="opt-card-full">
                <input type="radio" name="payment_option" value="full_prepaid" <?= $defaultOpt === 'full_prepaid' ? 'checked' : '' ?>>
                <div class="payment-option-body">
                  <div class="payment-option-title-row">
                    <strong>Pay 100% Online (Razorpay)</strong>
                    <span class="payment-option-amount"><?= e($totals['formatted_total']) ?></span>
                  </div>
                  <span class="payment-option-sub">Full online payment via UPI, Card, or Net Banking.</span>
                </div>
              </label>
              <?php endif; ?>

              <?php if ($partialCodEnabled): ?>
              <label class="payment-option-card <?= $defaultOpt === 'partial_cod_25' ? 'is-selected' : '' ?>" id="opt-card-partial">
                <input type="radio" name="payment_option" value="partial_cod_25" <?= $defaultOpt === 'partial_cod_25' ? 'checked' : '' ?>>
                <div class="payment-option-body">
                  <div class="payment-option-title-row">
                    <strong>Pay <?= $advPct ?>% Online + <?= $balPct ?>% Cash On Delivery [COD]</strong>
                    <span class="payment-option-badge">Partial COD</span>
                  </div>
                  <div class="payment-split-breakdown" id="partial-split-breakdown" style="<?= $defaultOpt === 'partial_cod_25' ? '' : 'display: none;' ?>">
                    <span>Pay Now (<?= $advPct ?>% Advance): <strong id="partial-card-advance"><?= ($defaultOpt === 'partial_cod_25' && $splitPreview) ? ('₹' . number_format($splitPreview['online_amount'], 2)) : '' ?></strong></span>
                    <span>Pay on Delivery (<?= $balPct ?>% COD): <strong id="partial-card-balance"><?= ($defaultOpt === 'partial_cod_25' && $splitPreview) ? ('₹' . number_format($splitPreview['cod_balance'], 2)) : '' ?></strong></span>
                  </div>
                </div>
              </label>
              <?php endif; ?>

              <?php if (!$fullOnlineEnabled && !$partialCodEnabled): ?>
                <div class="alert-box alert-error" role="alert">
                  <span class="alert-message">Online payment options are currently disabled by the store administrator.</span>
                </div>
              <?php endif; ?>
            </div>

            <!-- Submit Button -->
            <button type="submit" id="place-order-btn" class="checkout-submit-btn" <?= (!$fullOnlineEnabled && !$partialCodEnabled) ? 'disabled' : '' ?>>
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
              </svg>
              <span id="btn-text"><?= ($defaultOpt === 'partial_cod_25' && $splitPreview) ? ('Pay ₹' . number_format($splitPreview['online_amount'], 2) . " ({$advPct}% Advance) with Razorpay") : ('Pay ' . e($totals['formatted_total']) . ' with Razorpay') ?></span>
            </button>

            <?php
              $defaultConsent = 'By placing your order, you agree to our Terms & Conditions, Privacy Policy, Shipping Policy, and Cancellation & Refund Policy.';
              $customConsent = site_setting('checkout_consent_text', $defaultConsent);
            ?>
            <p class="checkout-consent-notice">
              <?php if (trim($customConsent) === $defaultConsent): ?>
                By placing your order, you agree to our
                <a href="terms-and-conditions.php" target="_blank" rel="noopener">Terms &amp; Conditions</a>,
                <a href="privacy-policy.php" target="_blank" rel="noopener">Privacy Policy</a>,
                <a href="shipping-policy.php" target="_blank" rel="noopener">Shipping Policy</a>, and
                <a href="cancellation-refund-policy.php" target="_blank" rel="noopener">Cancellation &amp; Refund Policy</a>.
              <?php else: ?>
                <?= e($customConsent) ?> (<a href="terms-and-conditions.php" target="_blank" rel="noopener">Policies</a>)
              <?php endif; ?>
            </p>

            <div class="checkout-ssl-guarantee">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
              <span>256-bit SSL Encrypted & Razorpay Verified</span>
            </div>
          </div>
        </aside>
      </div>
    </form>
  </div>
</main>

<!-- Razorpay Standard Web Checkout Library -->
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const form = document.getElementById('checkout-form');
  const submitBtn = document.getElementById('place-order-btn');
  const btnText = document.getElementById('btn-text');
  const alertBox = document.getElementById('checkout-alert');
  let originalBtnText = btnText.textContent;
  const fullTotalFormatted = '<?= e($totals['formatted_total']) ?>';
  const baseTotalPaise = <?= (int) round(max(0.0, (float) $totals['total_amount']) * 100) ?>;
  const codFeePaise = <?= (int) round($codFeeFloat * 100) ?>;
  const advPct = <?= (int) $advPct ?>;
  const minAdvPaise = <?= (int) round($minAdvFloat * 100) ?>;
  const totalDisplayEl = document.getElementById('checkoutTotalDisplay');
  const codFeeRow = document.getElementById('cod-fee-row');
  const codFeeValEl = document.getElementById('cod-fee-value');
  const partialAdvRow = document.getElementById('partial-advance-row');
  const partialAdvValEl = document.getElementById('partial-advance-value');
  const partialCodRow = document.getElementById('partial-cod-balance-row');
  const partialCodValEl = document.getElementById('partial-cod-balance-value');
  const partialSplitEl = document.getElementById('partial-split-breakdown');
  const partialCardAdvEl = document.getElementById('partial-card-advance');
  const partialCardBalEl = document.getElementById('partial-card-balance');

  function formatInrPaise(paise) {
    return '₹' + (paise / 100).toLocaleString('en-US', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  function applyPaymentOptionUI(optionValue) {
    const fullCard = document.getElementById('opt-card-full');
    const partialCard = document.getElementById('opt-card-partial');
    if (optionValue === 'partial_cod_25') {
      const totalPaise = baseTotalPaise + codFeePaise;
      let advPaise = Math.round(totalPaise * (advPct / 100));
      if (minAdvPaise > 0 && advPaise < minAdvPaise) {
        advPaise = Math.min(totalPaise, minAdvPaise);
      }
      const codBalPaise = totalPaise - advPaise;
      const totalStr = formatInrPaise(totalPaise);
      const advStr = formatInrPaise(advPaise);
      const codBalStr = formatInrPaise(codBalPaise);

      if (fullCard) fullCard.classList.remove('is-selected');
      if (partialCard) partialCard.classList.add('is-selected');
      if (codFeeRow) {
        if (codFeePaise > 0) {
          if (codFeeValEl) codFeeValEl.textContent = formatInrPaise(codFeePaise);
          codFeeRow.style.display = 'flex';
        } else {
          codFeeRow.style.display = 'none';
        }
      }
      if (partialAdvValEl) partialAdvValEl.textContent = advStr;
      if (partialCodValEl) partialCodValEl.textContent = codBalStr;
      if (partialCardAdvEl) partialCardAdvEl.textContent = advStr;
      if (partialCardBalEl) partialCardBalEl.textContent = codBalStr;
      if (partialAdvRow) partialAdvRow.style.display = 'flex';
      if (partialCodRow) partialCodRow.style.display = 'flex';
      if (partialSplitEl) partialSplitEl.style.display = 'flex';
      if (totalDisplayEl) totalDisplayEl.textContent = totalStr;
      btnText.textContent = 'Pay ' + advStr + ' (' + advPct + '% Advance) with Razorpay';
    } else {
      if (partialCard) partialCard.classList.remove('is-selected');
      if (fullCard) fullCard.classList.add('is-selected');
      if (codFeeRow) codFeeRow.style.display = 'none';
      if (partialAdvRow) partialAdvRow.style.display = 'none';
      if (partialCodRow) partialCodRow.style.display = 'none';
      if (partialSplitEl) partialSplitEl.style.display = 'none';
      if (totalDisplayEl) totalDisplayEl.textContent = fullTotalFormatted;
      btnText.textContent = 'Pay ' + fullTotalFormatted + ' with Razorpay';
    }
    originalBtnText = btnText.textContent;
  }

  // Collapsible Order Details toggle
  const toggleBtn = document.getElementById('toggleOrderDetailsBtn');
  const itemsList = document.getElementById('checkoutItemsCollapsible');
  if (toggleBtn && itemsList) {
    toggleBtn.addEventListener('click', function() {
      const collapsed = itemsList.classList.toggle('is-collapsed');
      toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      toggleBtn.textContent = collapsed ? 'View Order Details ▾' : 'Hide Order Details ▴';
    });
  }

  // Optional non-blocking PIN Code lookup for City & State autofill
  const pinLookupEnabled = <?= $pinLookupEnabled ? 'true' : 'false' ?>;
  const pinInput = document.getElementById('pincode');
  const cityInput = document.getElementById('city');
  const stateSelect = document.getElementById('state');
  let lastPinLookedUp = '';
  if (pinLookupEnabled && pinInput && cityInput && stateSelect) {
    pinInput.addEventListener('input', function() {
      const pin = this.value.replace(/\D/g, '').slice(0, 6);
      this.value = pin;
      if (pin.length === 6 && pin !== lastPinLookedUp) {
        lastPinLookedUp = pin;
        fetch('https://api.postalpincode.in/pincode/' + pin)
          .then(function(res) { return res.ok ? res.json() : null; })
          .then(function(json) {
            if (!Array.isArray(json) || !json[0] || json[0].Status !== 'Success' || !Array.isArray(json[0].PostOffice) || !json[0].PostOffice.length) {
              return;
            }
            const po = json[0].PostOffice[0];
            if (cityInput.value.trim() === '' && po.District) {
              cityInput.value = po.District;
            }
            if (stateSelect.value === '' && po.State) {
              const target = po.State.trim().toLowerCase();
              Array.from(stateSelect.options).forEach(function(opt) {
                if (opt.value.toLowerCase() === target) {
                  stateSelect.value = opt.value;
                }
              });
            }
          })
          .catch(function() { /* Non-blocking fallback */ });
      }
    });
  }

  document.querySelectorAll('input[name="payment_option"]').forEach(function(radio) {
    radio.addEventListener('change', function() {
      applyPaymentOptionUI(this.value);
    });
  });

  const checkedPaymentRadio = document.querySelector('input[name="payment_option"]:checked');
  if (checkedPaymentRadio) {
    applyPaymentOptionUI(checkedPaymentRadio.value);
  }

  function showAlert(msg) {
    alertBox.querySelector('.alert-message').textContent = msg;
    alertBox.style.display = 'block';
    alertBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function hideAlert() {
    alertBox.style.display = 'none';
  }

  function clearErrors() {
    hideAlert();
    document.querySelectorAll('.form-input, .form-select').forEach(el => el.classList.remove('is-invalid'));
    document.querySelectorAll('.form-error-feedback').forEach(el => {
      el.textContent = '';
      el.classList.remove('visible');
    });
  }

  function setError(fieldId, msg) {
    const input = document.getElementById(fieldId);
    if (input) {
      input.classList.add('is-invalid');
    }
    const feedback = document.getElementById('err-' + fieldId);
    if (feedback) {
      feedback.textContent = msg;
      feedback.classList.add('visible');
    }
  }

  function validateClientSide() {
    clearErrors();
    let valid = true;

    const name = document.getElementById('customer_name').value.trim();
    if (name.length < 2) {
      setError('customer_name', 'Please enter your full name (minimum 2 characters).');
      valid = false;
    }

    const phone = document.getElementById('phone').value.trim();
    if (!/^[6-9]\d{9}$/.test(phone)) {
      setError('phone', 'Please enter a valid 10-digit Indian mobile number (e.g. 9876543210).');
      valid = false;
    }

  const emailRequired = <?= $emailRequired ? 'true' : 'false' ?>;
    const email = document.getElementById('email').value.trim();
    if ((emailRequired && email === '') || (email !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email))) {
      setError('email', emailRequired ? 'Please enter a valid email address.' : 'Please enter a valid email address or leave it blank.');
      valid = false;
    }

    const house = document.getElementById('house').value.trim();
    if (house.length < 2) {
      setError('house', 'Please enter flat, house no, or building name.');
      valid = false;
    }

    const street = document.getElementById('street').value.trim();
    if (street.length < 3) {
      setError('street', 'Please enter street, area or locality.');
      valid = false;
    }

    const city = document.getElementById('city').value.trim();
    if (city.length < 2) {
      setError('city', 'Please enter city or town.');
      valid = false;
    }

    const state = document.getElementById('state').value;
    if (!state) {
      setError('state', 'Please select your State or Union Territory.');
      valid = false;
    }

    const pincode = document.getElementById('pincode').value.trim();
    if (!/^[1-9][0-9]{5}$/.test(pincode)) {
      setError('pincode', 'Please enter a valid 6-digit Indian PIN code.');
      valid = false;
    }

    return valid;
  }

  function setButtonLoading(loading) {
    if (loading) {
      submitBtn.disabled = true;
      btnText.textContent = 'Processing Order...';
    } else {
      submitBtn.disabled = false;
      btnText.textContent = originalBtnText;
    }
  }

  form.addEventListener('submit', async function(e) {
    e.preventDefault();

    if (!validateClientSide()) {
      showAlert('Please correct the highlighted fields before placing your order.');
      return;
    }

    setButtonLoading(true);
    hideAlert();

    const formData = new FormData(form);

    try {
      const response = await fetch('process-checkout.php', {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
      });

      const data = await response.json();

      if (!response.ok || !data.success) {
        setButtonLoading(false);
        if (data.errors) {
          for (const [fld, msg] of Object.entries(data.errors)) {
            setError(fld, msg);
          }
          showAlert(data.error || 'Please correct the highlighted errors.');
        } else {
          showAlert(data.error || 'Failed to process checkout. Please try again.');
        }
        return;
      }

      // Initialize Razorpay Standard Web Checkout
      const rzpOptions = {
        key: data.key_id,
        amount: data.amount,
        currency: data.currency,
        name: data.store_name,
        description: data.order_description,
        order_id: data.razorpay_order_id,
        prefill: {
          name: data.prefill.name,
          email: data.prefill.email,
          contact: data.prefill.contact
        },
        notes: data.notes || {},
        theme: {
          color: '#0f172a'
        },
        handler: function(paymentResponse) {
          // Send verification request upon successful authorization
          setButtonLoading(true);
          btnText.textContent = 'Verifying Payment...';

          const verifyForm = document.createElement('form');
          verifyForm.method = 'POST';
          verifyForm.action = data.redirect_verify_url;

          for (const [key, val] of Object.entries(paymentResponse)) {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = key;
            hidden.value = val;
            verifyForm.appendChild(hidden);
          }

          document.body.appendChild(verifyForm);
          verifyForm.submit();
        },
        modal: {
          ondismiss: function() {
            setButtonLoading(false);
            showAlert('Payment was cancelled or closed. Your cart items are preserved. You can retry when ready.');
          }
        }
      };

      const rzp = new Razorpay(rzpOptions);

      rzp.on('payment.failed', function(resp) {
        setButtonLoading(false);
        const reason = resp.error ? (resp.error.description || resp.error.reason) : 'Payment failed.';
        showAlert('Payment Failed: ' + reason + ' Please try again.');
      });

      rzp.open();

    } catch (err) {
      setButtonLoading(false);
      showAlert('A network error occurred while communicating with the checkout server. Please try again.');
      console.error('Checkout error:', err);
    }
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

