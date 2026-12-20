<?php
/**
 * PRINTCASY - Mobile Cover Store
 * Shopping Cart Page
 *
 * Displays active cart items with phone brand/model customization details,
 * secure customer photo previews, verified database pricing, quantity controls,
 * item removal, editing links, and a live financial order summary.
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
enforce_feature_enabled('feature_cart', 'Shopping cart is currently disabled.');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['coupon_action'])) {
    if (!verify_csrf_token($_POST['_csrf_token'] ?? '')) {
        $_SESSION['flash_error'] = 'Invalid security token. Please refresh and try again.';
    } elseif ($_POST['coupon_action'] === 'remove_coupon') {
        unset($_SESSION['applied_coupon_code']);
        $_SESSION['flash_success'] = 'Coupon removed.';
    } elseif ($_POST['coupon_action'] === 'apply_coupon') {
        $itemsTmp = get_cart_items();
        $subTmp = 0.0;
        foreach ($itemsTmp as $it) $subTmp += (float) $it['subtotal'];
        $res = validate_coupon_code((string) ($_POST['coupon_code'] ?? ''), $subTmp);
        if ($res['valid']) {
            $_SESSION['applied_coupon_code'] = $res['code'];
            $_SESSION['flash_success'] = "Coupon '{$res['code']}' applied (-" . format_inr_price($res['discount']) . ").";
        } else {
            $_SESSION['flash_error'] = $res['error'] ?? 'Invalid coupon code.';
        }
    }
    header('Location: cart.php');
    exit;
}

$pageTitle = 'Shopping Cart — PRINTCASY';
$pageDescription = 'Review your customized mobile back covers, verify your phone models and uploaded photos, and prepare for checkout.';

$items = get_cart_items();
$totals = get_cart_totals();
$cartCount = get_cart_count();

// Flash messages
$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

include __DIR__ . '/includes/header.php';
?>

  <main class="site-main cart-page-main">
    <div class="site-container">

      <!-- Breadcrumbs -->
      <nav class="breadcrumb-nav" aria-label="Breadcrumb">
        <ol class="breadcrumb-list">
          <li class="breadcrumb-item"><a href="index.php">Home</a></li>
          <li class="breadcrumb-separator">/</li>
          <li class="breadcrumb-item active" aria-current="page">Shopping Cart</li>
        </ol>
      </nav>

      <!-- Page Heading -->
      <div class="cart-header-row">
        <div>
          <h1 class="page-title">Shopping Cart</h1>
          <p class="page-subtitle">
            <?= $cartCount > 0 ? "You have <strong>{$cartCount}</strong> item(s) in your customized bag." : 'Your shopping cart is currently empty.' ?>
          </p>
        </div>
        <?php if ($cartCount > 0): ?>
          <a href="index.php#catalog" class="secondary-btn continue-shopping-header-btn">
            <span>← Continue Shopping</span>
          </a>
        <?php endif; ?>
      </div>

      <!-- Flash Notification Banners -->
      <?php if ($flashSuccess): ?>
        <div class="flash-alert flash-success" role="alert">
          <span class="flash-icon" aria-hidden="true">✓</span>
          <div class="flash-text"><?= e($flashSuccess) ?></div>
        </div>
      <?php endif; ?>

      <?php if ($flashError): ?>
        <div class="flash-alert flash-error" role="alert">
          <span class="flash-icon" aria-hidden="true">⚠️</span>
          <div class="flash-text"><?= e($flashError) ?></div>
        </div>
      <?php endif; ?>

      <?php if (empty($items)): ?>
        <!-- Empty Cart State -->
        <div class="empty-cart-card">
          <div class="empty-cart-icon" aria-hidden="true">🛍️</div>
          <h2>Your Cart is Currently Empty</h2>
          <p>You haven't added any covers yet. Create your own personalized phone case with your favourite photo.</p>
          <div class="empty-cart-actions" style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap;">
            <a href="customize.php" class="primary-btn">
              <span>✨ Customize Your Case</span>
            </a>
            <a href="brands.php?flow=custom" class="secondary-btn">
              <span>📱 Select Phone Brand</span>
            </a>
          </div>
        </div>
      <?php else: ?>

        <!-- Active Cart Layout: Items List + Order Summary Sidebar -->
        <div class="cart-grid">

          <!-- Left Column: Cart Items -->
          <div class="cart-items-col">
            <div class="cart-items-card">
              
              <div class="cart-items-header">
                <span class="col-head-product">Cover & Customization Details</span>
                <span class="col-head-price">Price</span>
                <span class="col-head-qty">Quantity</span>
                <span class="col-head-total">Subtotal</span>
              </div>

              <div class="cart-items-list">
                <?php foreach ($items as $item): ?>
                  <article class="cart-item-row" data-cart-id="<?= (int) $item['cart_item_id'] ?>">
                    
                    <!-- Cover & Photo Preview Block -->
                    <div class="cart-item-info">
                      <div class="item-visuals-wrap <?= !empty($item['is_custom']) ? 'visuals-custom' : 'visuals-printed' ?>">
                        <!-- Product Cover Base Thumbnail -->
                        <div class="item-thumb-box <?= empty($item['is_custom']) ? 'item-thumb-box-single' : '' ?>" title="<?= e($item['product_name']) ?>">
                          <img 
                            src="<?= e($item['product_image']) ?>" 
                            alt="<?= e($item['product_name']) ?>"
                            class="item-cover-thumb"
                            loading="lazy"
                          >
                        </div>

                        <?php if (!empty($item['is_custom']) && !empty($item['photo_preview_url'])): ?>
                          <!-- Customer Uploaded Photo Preview -->
                          <div class="item-custom-photo-box" title="Your uploaded photo">
                            <span class="custom-photo-badge">Your Photo</span>
                            <img 
                              src="<?= e($item['photo_preview_url']) ?>" 
                              alt="Custom photo for <?= e($item['phone_brand'] . ' ' . $item['phone_model']) ?>"
                              class="item-custom-thumb"
                              loading="lazy"
                            >
                          </div>
                        <?php endif; ?>
                      </div>

                      <div class="item-meta">
                        <!-- Product Type Badge -->
                        <div class="item-type-badge-row">
                          <?php if (!empty($item['is_custom'])): ?>
                            <span class="badge-product-type badge-type-custom">
                              <span class="badge-dot"></span> Personalized Custom Cover
                            </span>
                          <?php else: ?>
                            <span class="badge-product-type badge-type-printed">
                              <span class="badge-dot"></span> Printed Designer Cover
                            </span>
                          <?php endif; ?>
                        </div>

                        <h2 class="item-title">
                          <?php if (!empty($item['is_custom'])): ?>
                            <a href="customize.php?brand=<?= urlencode($item['phone_brand']) ?>&model=<?= urlencode($item['phone_model']) ?>&cover_type=<?= urlencode($item['cover_type'] ?? '') ?>">
                              <?= e($item['product_name']) ?>
                            </a>
                          <?php else: ?>
                            <a href="printed-designs.php?brand=<?= urlencode($item['phone_brand']) ?>&model=<?= urlencode($item['phone_model']) ?>&cover_type=<?= urlencode($item['cover_type'] ?? '') ?>">
                              <?= e($item['product_name']) ?>
                            </a>
                          <?php endif; ?>
                        </h2>

                        <!-- Phone Model Specification -->
                        <div class="item-spec-pill" style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                          <span class="spec-label">Compatible Phone:</span>
                          <span class="spec-value"><strong><?= e($item['phone_brand']) ?></strong> <?= e($item['phone_model']) ?></span>
                          <?php if (!empty($item['cover_type'])): ?>
                            <span class="cover-type-cart-badge" style="background: #0066CC; color: #fff; font-size: 0.72rem; font-weight: 700; padding: 0.15rem 0.5rem; border-radius: 4px;">
                              <?= e($item['cover_type_label'] ?? $item['cover_type']) ?>
                            </span>
                          <?php endif; ?>
                          <?php if (($item['product_status'] ?? 'active') !== 'active'): ?>
                            <span style="background: #FEE2E2; color: #DC2626; font-size: 0.72rem; font-weight: 700; padding: 0.15rem 0.5rem; border-radius: 4px;">
                              Currently Unavailable — Please Remove
                            </span>
                          <?php endif; ?>
                        </div>

                        <?php if (!empty($item['is_custom']) && !empty($item['original_filename'])): ?>
                          <!-- Upload Photo Details -->
                          <div class="item-photo-details">
                            <span class="photo-file-icon" aria-hidden="true">📷</span>
                            <span class="photo-name" title="<?= e($item['original_filename']) ?>"><?= e($item['original_filename']) ?></span>
                            <span class="photo-size">(<?= e($item['formatted_file_size']) ?>)</span>
                          </div>
                        <?php endif; ?>

                        <!-- Item Actions: Edit Customization & Remove -->
                        <div class="item-actions">
                          <?php if (!empty($item['is_custom'])): ?>
                            <a 
                              href="customize.php?brand=<?= urlencode($item['phone_brand']) ?>&model=<?= urlencode($item['phone_model']) ?>&cover_type=<?= urlencode($item['cover_type'] ?? '') ?>" 
                              class="action-link edit-link"
                              title="Re-customize or change photo"
                            >
                              <span>✏️ Re-customize</span>
                            </a>
                          <?php else: ?>
                            <a 
                              href="printed-designs.php?brand=<?= urlencode($item['phone_brand']) ?>&model=<?= urlencode($item['phone_model']) ?>&cover_type=<?= urlencode($item['cover_type'] ?? '') ?>" 
                              class="action-link edit-link"
                              title="Browse more printed designs for this model"
                            >
                              <span>🎨 Choose Other Design</span>
                            </a>
                          <?php endif; ?>
                          
                          <span class="action-divider">•</span>

                          <form action="remove-from-cart.php" method="POST" class="remove-item-form" onsubmit="return confirm('Remove this cover from your cart?');">
                            <input type="hidden" name="_csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="cart_item_id" value="<?= (int) $item['cart_item_id'] ?>">
                            <button type="submit" class="action-link remove-btn">
                              <span>🗑️ Remove</span>
                            </button>
                          </form>
                        </div>
                      </div>
                    </div>

                    <!-- Unit Price -->
                    <div class="cart-item-price" data-label="Unit Price:">
                      <span class="price-value"><?= e($item['formatted_unit_price']) ?></span>
                      <?php if (!empty($item['has_sale'])): ?>
                        <div class="cart-item-sale-meta">
                          <del class="cart-item-regular"><?= e($item['formatted_regular_price']) ?></del>
                          <span class="cart-item-discount"><?= (int) $item['discount_percent'] ?>% OFF</span>
                        </div>
                      <?php endif; ?>
                    </div>

                    <!-- Quantity Control Form -->
                    <div class="cart-item-qty" data-label="Quantity:">
                      <form action="update-cart.php" method="POST" class="qty-form">
                        <input type="hidden" name="_csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="update_qty">
                        <input type="hidden" name="cart_item_id" value="<?= (int) $item['cart_item_id'] ?>">
                        
                        <div class="qty-control">
                          <button 
                            type="button" 
                            class="qty-btn qty-minus" 
                            aria-label="Decrease quantity"
                            onclick="const inp = this.nextElementSibling; if(inp.value > 1) { inp.value--; this.form.submit(); }"
                          >−</button>
                          <input 
                            type="number" 
                            name="quantity" 
                            value="<?= (int) $item['quantity'] ?>" 
                            min="1" 
                            max="99" 
                            class="qty-input"
                            aria-label="Quantity for <?= e($item['product_name']) ?>"
                            onchange="this.form.submit();"
                          >
                          <button 
                            type="button" 
                            class="qty-btn qty-plus" 
                            aria-label="Increase quantity"
                            onclick="const inp = this.previousElementSibling; if(inp.value < 99) { inp.value++; this.form.submit(); }"
                          >+</button>
                        </div>
                      </form>
                    </div>

                    <!-- Line Subtotal -->
                    <div class="cart-item-subtotal" data-label="Subtotal:">
                      <span class="subtotal-value"><?= e($item['formatted_subtotal']) ?></span>
                    </div>

                  </article>
                <?php endforeach; ?>
              </div>

              <!-- Cart Footer Row -->
              <div class="cart-table-footer" style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
                <a href="customize.php" class="secondary-btn continue-shopping-btn">
                  <span>← Customize Another Cover</span>
                </a>
              </div>

            </div>
          </div>

          <!-- Right Column: Order Financial Summary -->
          <aside class="cart-summary-col">
            <div class="order-summary-card">
              <h2 class="summary-heading">Order Summary</h2>

              <!-- Free Shipping Progress -->
              <?php if ($totals['is_free_shipping']): ?>
                <div class="shipping-notice free-shipping-qualified">
                  <span class="notice-icon">🎉</span>
                  <span><strong>Congratulations!</strong> You qualify for <strong>FREE Delivery</strong> anywhere in India.</span>
                </div>
              <?php else: ?>
                <div class="shipping-notice free-shipping-needed">
                  <span class="notice-icon">🚚</span>
                  <span>Add <strong><?= format_inr_price($totals['amount_needed_for_free']) ?></strong> more to unlock <strong>FREE Delivery</strong>!</span>
                </div>
              <?php endif; ?>

              <!-- Financial Breakdown -->
              <div class="summary-rows">
                <div class="summary-row">
                  <span class="summary-label">Items Subtotal (<?= $totals['item_count'] ?>):</span>
                  <span class="summary-val"><?= e($totals['formatted_subtotal']) ?></span>
                </div>

                <div class="summary-row">
                  <span class="summary-label">Standard Delivery:</span>
                  <span class="summary-val <?= $totals['shipping_charge'] == 0 ? 'text-success' : '' ?>">
                    <?= e($totals['formatted_shipping']) ?>
                  </span>
                </div>

                <?php if (!empty($totals['coupon_code']) && $totals['discount_amount'] > 0): ?>
                  <div class="summary-row" style="color: #16A34A; font-weight: 700;">
                    <span class="summary-label">Coupon (<?= e($totals['coupon_code']) ?>):</span>
                    <span class="summary-val">-<?= e($totals['formatted_discount']) ?></span>
                  </div>
                <?php endif; ?>

                <div class="summary-row">
                  <span class="summary-label">GST (Taxes Included):</span>
                  <span class="summary-val text-muted">₹0.00</span>
                </div>

                <?php if (is_feature_enabled('feature_coupons', true)): ?>
                  <div style="margin: 0.75rem 0; padding-top: 0.75rem; border-top: 1px dashed #E5E7EB;">
                    <?php if (!empty($totals['coupon_code'])): ?>
                      <form method="POST" action="cart.php" style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                        <input type="hidden" name="_csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="coupon_action" value="remove_coupon">
                        <span style="font-size: 0.8rem; color: #16A34A; font-weight: 700;">✓ <?= e($totals['coupon_code']) ?> applied</span>
                        <button type="submit" class="secondary-btn btn-sm" style="font-size: 0.75rem; padding: 0.25rem 0.55rem;">Remove</button>
                      </form>
                    <?php else: ?>
                      <form method="POST" action="cart.php" style="display: flex; gap: 0.45rem;">
                        <input type="hidden" name="_csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="coupon_action" value="apply_coupon">
                        <input type="text" name="coupon_code" placeholder="Coupon code" class="form-input" style="flex: 1; min-width: 0; padding: 0.4rem 0.6rem; font-size: 0.82rem;">
                        <button type="submit" class="secondary-btn btn-sm" style="padding: 0.4rem 0.75rem; font-size: 0.82rem;">Apply</button>
                      </form>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>

                <div class="summary-divider"></div>

                <div class="summary-row total-row">
                  <span class="total-label">Estimated Total:</span>
                  <span class="total-amount"><?= e($totals['formatted_total']) ?></span>
                </div>
              </div>

              <!-- Checkout Action -->
              <div class="summary-actions">
                <a 
                  href="checkout.php" 
                  class="primary-btn full-btn" 
                  id="proceed-to-checkout-btn"
                >
                  <span>Proceed to Checkout</span>
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                </a>
              </div>

              <!-- Trust & Security Badges -->
              <div class="cart-trust-badges">
                <div class="trust-badge-item">
                  <span class="trust-icon">🛡️</span>
                  <span class="trust-text"><strong>Device Fit:</strong> Tailored cutouts crafted for your selected device.</span>
                </div>
                <div class="trust-badge-item">
                  <span class="trust-icon">✨</span>
                  <span class="trust-text"><strong>Custom Print:</strong> Sharp, vibrant printing of your uploaded photo.</span>
                </div>
                <div class="trust-badge-item">
                  <span class="trust-icon">🔒</span>
                  <span class="trust-text"><strong>Secure Storage:</strong> Uploaded customer photos are stored privately.</span>
                </div>
              </div>

            </div>
          </aside>

        </div>

      <?php endif; ?>

    </div>
  </main>

<?php
include __DIR__ . '/includes/footer.php';
?>
