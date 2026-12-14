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

// 1. Verify that shopping cart is not empty
$cartItems = get_cart_items();
if (empty($cartItems)) {
    header('Location: cart.php');
    exit;
}

$totals = get_cart_totals();
$indianStates = get_indian_states();
$loggedInCust = get_logged_in_customer();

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
                    <span>Email Address <span class="label-required">*</span></span>
                  </label>
                  <input 
                    type="email" 
                    id="email" 
                    name="email" 
                    class="form-input" 
                    placeholder="name@example.com" 
                    autocomplete="email" 
                    value="<?= e($loggedInCust['email'] ?? '') ?>"
                    required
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
                  <span>Landmark <span class="label-optional">(Optional)</span></span>
                </label>
                <input 
                  type="text" 
                  id="landmark" 
                  name="landmark" 
                  class="form-input" 
                  placeholder="e.g. Near Metro Station / Behind City Hospital"
                >
                <div class="form-error-feedback" id="err-landmark"></div>
              </div>

              <div class="form-row-3col">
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

                <div class="form-group">
                  <label for="pincode" class="form-label">
                    <span>PIN Code <span class="label-required">*</span></span>
                  </label>
                  <input 
                    type="text" 
                    id="pincode" 
                    name="pincode" 
                    class="form-input" 
                    placeholder="560038" 
                    maxlength="6" 
                    autocomplete="postal-code" 
                    required
                  >
                  <div class="form-error-feedback" id="err-pincode"></div>
                </div>
              </div>
            </div>
          </section>

          <!-- Step 3: Payment Gateway Selection -->
          <section class="checkout-section-card" aria-labelledby="heading-payment">
            <div class="checkout-card-header">
              <span class="checkout-step-number">3</span>
              <h2 id="heading-payment" class="checkout-card-title">Payment Method</h2>
            </div>

            <div class="payment-method-selector">
              <div class="payment-option-card">
                <div class="payment-option-header">
                  <label class="payment-option-title" for="payment-rzp">
                    <input type="radio" id="payment-rzp" name="payment_method" value="razorpay" class="payment-radio" checked>
                    <span>Razorpay Secure Online Checkout</span>
                  </label>
                  <span class="payment-option-badge">Instant & Verified</span>
                </div>
                <div class="payment-option-desc">
                  UPI (Google Pay, PhonePe, Paytm, BHIM), Debit / Credit Cards (Visa, MasterCard, RuPay), NetBanking, and Digital Wallets.
                </div>
                <div class="payment-brands-strip">
                  <span class="brand-pill">UPI</span>
                  <span class="brand-pill">Google Pay</span>
                  <span class="brand-pill">PhonePe</span>
                  <span class="brand-pill">Visa</span>
                  <span class="brand-pill">MasterCard</span>
                  <span class="brand-pill">RuPay</span>
                  <span class="brand-pill">NetBanking</span>
                </div>
              </div>

              <!-- Test Mode Notification Banner (Only shown when RAZORPAY_MODE === 'test') -->
              <?php if (defined('RAZORPAY_MODE') && RAZORPAY_MODE === 'test'): ?>
              <div class="test-mode-banner">
                <strong>⚙️ Payment Mode: Razorpay Test Mode</strong>
                <span>This store is operating in sandbox test mode. No real money will be charged. You can complete verification using test UPI IDs or simulated test cards.</span>
              </div>
              <?php endif; ?>
            </div>
          </section>
        </div>

        <!-- Right Column: Verified Order Summary -->
        <aside class="checkout-summary-column" aria-labelledby="heading-summary">
          <div class="checkout-summary-card">
            <div class="summary-heading-row">
              <h2 id="heading-summary" class="summary-heading">Order Summary</h2>
              <span class="item-count-badge"><?= (int) $totals['item_count'] ?> item<?= $totals['item_count'] > 1 ? 's' : '' ?></span>
            </div>

            <!-- Items List -->
            <div class="checkout-items-list" role="list">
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
                        <span class="cover-type-cart-badge" style="background: #173F32; color: #fff; font-size: 0.7rem; font-weight: 700; padding: 0.1rem 0.45rem; border-radius: 4px;">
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
                <?php if ($totals['shipping_charge'] == 0): ?>
                  <span class="shipping-free-tag">FREE</span>
                <?php else: ?>
                  <span><?= e($totals['formatted_shipping']) ?></span>
                <?php endif; ?>
              </div>

              <div class="breakdown-row total-row">
                <span>Total Payable</span>
                <span class="total-amount-display"><?= e($totals['formatted_total']) ?></span>
              </div>
            </div>

            <!-- Submit Button -->
            <button type="submit" id="place-order-btn" class="checkout-submit-btn">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
              </svg>
              <span id="btn-text">Pay <?= e($totals['formatted_total']) ?> with Razorpay</span>
            </button>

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
  const originalBtnText = btnText.textContent;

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

    const email = document.getElementById('email').value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      setError('email', 'Please enter a valid email address.');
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

