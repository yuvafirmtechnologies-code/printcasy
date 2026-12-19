<?php
/**
 * PRINTCASY - Admin Centralized Feature Controls
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin']);

$featureGroups = [
    'Site Mode' => [
        'maintenance_mode' => ['Maintenance Mode', 'Shows a maintenance notice to customers while keeping Admin Panel accessible.'],
    ],
    'Storefront & Discovery' => [
        'feature_promo_banner'      => ['Homepage Hero Banner', 'Show or hide the main promotional hero banner on the homepage.'],
        'feature_homepage_search'   => ['Homepage & Header Search', 'Enable phone brand/model search bar in the header.'],
        'feature_customize_now'     => ['Customize Now Navigation', 'Show Customize Case links in navigation.'],
        'feature_brand_selection'   => ['Brand Selection', 'Allow customers to browse brands.php.'],
        'feature_model_selection'   => ['Phone Model Selection', 'Allow customers to browse models.php.'],
        'feature_cover_selection'   => ['Cover Type Selection', 'Allow customers to browse covers.php.'],
        'feature_product_search'    => ['Product Search API', 'Enable live search suggestions via api-search.php.'],
        'feature_featured_products' => ['Featured Products Flag', 'Enable featured product highlights where supported.'],
    ],
    'Customization, Cart & Checkout' => [
        'feature_photo_upload'  => ['Custom Photo Upload', 'Allow customers to upload custom photos on customize.php.'],
        'feature_photo_preview' => ['Uploaded Photo Preview', 'Allow customers to preview uploaded photos before adding to cart.'],
        'feature_cart'          => ['Shopping Cart', 'Enable cart.php and add-to-cart actions.'],
        'feature_checkout'      => ['Checkout', 'Enable checkout.php and order placement.'],
        'feature_coupons'       => ['Coupon System', 'Enable coupon validation and offers.'],
    ],
    'Customer Accounts & Footer' => [
        'feature_login'            => ['Customer Login', 'Allow customers to sign in on login.php.'],
        'feature_registration'     => ['Customer Registration', 'Allow new customer signups on register.php.'],
        'feature_reviews'          => ['Product Reviews', 'Enable product reviews visibility where supported.'],
        'feature_whatsapp_float'   => ['Floating WhatsApp Button', 'Show floating WhatsApp button on storefront.'],
        'feature_instagram_link'   => ['Instagram Link', 'Show Instagram link in footer.'],
        'feature_footer_policies'  => ['Footer Policy Links', 'Show Policies & Information links in footer.'],
        'feature_mobile_bottom_nav'=> ['Mobile Bottom Navigation', 'Show fixed bottom navigation bar on mobile.'],
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: features.php');
        exit;
    }

    $posted = $_POST['features'] ?? [];
    foreach ($featureGroups as $items) {
        foreach ($items as $key => $_meta) {
            $val = !empty($posted[$key]) ? '1' : '0';
            update_store_setting($key, $val);
        }
    }
    if (isset($_POST['maintenance_message'])) {
        update_store_setting('maintenance_message', trim((string) $_POST['maintenance_message']));
    }

    log_admin_audit('feature_controls_updated', 'settings', 'features', 'Updated website feature toggles');
    set_admin_flash('success', 'Feature controls updated and enforced immediately.');
    header('Location: features.php');
    exit;
}

$s = get_all_site_settings(true);
$pageTitle = 'Feature Controls — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Website Feature Controls</h1>
    <p>Enable or disable customer-facing features in real time without editing PHP source files.</p>
  </div>
</div>

<form method="POST" action="features.php" class="form-grid" style="gap: 1.25rem;">
  <?= admin_csrf_field() ?>

  <?php foreach ($featureGroups as $groupTitle => $items): ?>
    <div class="admin-card">
      <div class="admin-card-header">
        <h2 class="admin-card-title"><?= e($groupTitle) ?></h2>
      </div>
      <div class="admin-card-body" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: 0.85rem;">
        <?php foreach ($items as $key => [$label, $desc]): ?>
          <?php $enabled = is_feature_enabled($key, $key !== 'maintenance_mode'); ?>
          <label class="admin-toggle" style="align-items: flex-start; gap: 0.7rem; padding: 0.8rem; border: 1px solid var(--admin-border); border-radius: 8px; background: #fff;">
            <input type="checkbox" name="features[<?= e($key) ?>]" value="1" <?= $enabled ? 'checked' : '' ?>>
            <span class="admin-toggle-track" style="margin-top: 0.15rem;"></span>
            <div>
              <strong style="display: block; font-size: 0.88rem; color: var(--admin-navy);"><?= e($label) ?></strong>
              <span style="font-size: 0.76rem; color: var(--admin-text-muted);"><?= e($desc) ?></span>
            </div>
          </label>
        <?php endforeach; ?>
      </div>
      <?php if ($groupTitle === 'Site Mode'): ?>
        <div class="admin-card-body" style="padding-top: 0;">
          <label for="maintenance_message" class="form-label">Maintenance Notice Message</label>
          <input type="text" id="maintenance_message" name="maintenance_message" class="form-input" value="<?= e($s['maintenance_message']) ?>">
        </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

  <div style="display: flex; justify-content: flex-end;">
    <button type="submit" class="admin-btn admin-btn-primary">Save All Feature Controls</button>
  </div>
</form>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
