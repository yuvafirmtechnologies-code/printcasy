<?php
/**
 * PRINTCASY - Admin Checkout Configuration
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: checkout-settings.php');
        exit;
    }

    update_store_setting('feature_checkout', !empty($_POST['feature_checkout']) ? '1' : '0');
    update_store_setting('checkout_guest_enabled', !empty($_POST['checkout_guest_enabled']) ? '1' : '0');
    update_store_setting('checkout_email_required', !empty($_POST['checkout_email_required']) ? '1' : '0');
    update_store_setting('checkout_landmark_required', !empty($_POST['checkout_landmark_required']) ? '1' : '0');
    update_store_setting('checkout_pin_lookup_enabled', !empty($_POST['checkout_pin_lookup_enabled']) ? '1' : '0');
    update_store_setting('checkout_notes_enabled', !empty($_POST['checkout_notes_enabled']) ? '1' : '0');
    update_store_setting('checkout_consent_text', trim((string) ($_POST['checkout_consent_text'] ?? '')));

    log_admin_audit('checkout_settings_updated', 'settings', 'checkout', 'Updated checkout configuration');
    set_admin_flash('success', 'Checkout settings saved.');
    header('Location: checkout-settings.php');
    exit;
}

$s = get_all_site_settings(true);
$pageTitle = 'Checkout Settings — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Checkout Settings</h1>
    <p>Control checkout availability, guest checkout, optional/required fields, and consent notice.</p>
  </div>
</div>

<div class="admin-card" style="max-width: 760px;">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Checkout Behavior &amp; Fields</h2>
  </div>
  <div class="admin-card-body">
    <form method="POST" action="checkout-settings.php" class="form-grid">
      <?= admin_csrf_field() ?>

      <label class="admin-toggle">
        <input type="checkbox" name="feature_checkout" value="1" <?= is_feature_enabled('feature_checkout', true) ? 'checked' : '' ?>>
        <span class="admin-toggle-track"></span>
        <span><strong>Enable Checkout</strong> (disable to pause new orders)</span>
      </label>
      <label class="admin-toggle">
        <input type="checkbox" name="checkout_guest_enabled" value="1" <?= is_feature_enabled('checkout_guest_enabled', true) ? 'checked' : '' ?>>
        <span class="admin-toggle-track"></span>
        <span>Allow Guest Checkout (without customer login)</span>
      </label>
      <label class="admin-toggle">
        <input type="checkbox" name="checkout_email_required" value="1" <?= is_feature_enabled('checkout_email_required', false) ? 'checked' : '' ?>>
        <span class="admin-toggle-track"></span>
        <span>Require Email Address at Checkout</span>
      </label>
      <label class="admin-toggle">
        <input type="checkbox" name="checkout_landmark_required" value="1" <?= is_feature_enabled('checkout_landmark_required', false) ? 'checked' : '' ?>>
        <span class="admin-toggle-track"></span>
        <span>Require Landmark Field</span>
      </label>
      <label class="admin-toggle">
        <input type="checkbox" name="checkout_pin_lookup_enabled" value="1" <?= is_feature_enabled('checkout_pin_lookup_enabled', true) ? 'checked' : '' ?>>
        <span class="admin-toggle-track"></span>
        <span>Enable PIN Code City/State Autofill</span>
      </label>
      <label class="admin-toggle">
        <input type="checkbox" name="checkout_notes_enabled" value="1" <?= is_feature_enabled('checkout_notes_enabled', false) ? 'checked' : '' ?>>
        <span class="admin-toggle-track"></span>
        <span>Show Optional Order Notes Field</span>
      </label>

      <div class="form-group">
        <label for="checkout_consent_text" class="form-label">Checkout Consent Notice Text</label>
        <textarea id="checkout_consent_text" name="checkout_consent_text" rows="2" class="form-input"><?= e($s['checkout_consent_text']) ?></textarea>
      </div>

      <button type="submit" class="admin-btn admin-btn-primary">Save Checkout Settings</button>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
