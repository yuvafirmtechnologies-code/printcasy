<?php
/**
 * PRINTCASY - Admin Shipping & Courier Management
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: shipping.php');
        exit;
    }

    $shipCharge = max(0, round((float) ($_POST['shipping_charge'] ?? 49), 2));
    $freeThresh = max(0, round((float) ($_POST['free_shipping_threshold'] ?? 499), 2));
    $codFee = max(0, round((float) ($_POST['shipping_cod_fee'] ?? 0), 2));

    update_store_setting('shipping_manual_enabled', !empty($_POST['shipping_manual_enabled']) ? '1' : '0');
    update_store_setting('shipping_shiprocket_enabled', !empty($_POST['shipping_shiprocket_enabled']) ? '1' : '0');
    update_store_setting('shipping_delhivery_enabled', !empty($_POST['shipping_delhivery_enabled']) ? '1' : '0');
    update_store_setting('shipping_charge', number_format($shipCharge, 2, '.', ''));
    update_store_setting('free_shipping_threshold', number_format($freeThresh, 2, '.', ''));
    update_store_setting('shipping_cod_fee', number_format($codFee, 2, '.', ''));
    update_store_setting('shipping_pickup_pincode', sanitize_text($_POST['shipping_pickup_pincode'] ?? ''));
    update_store_setting('shipping_package_weight', sanitize_text($_POST['shipping_package_weight'] ?? '0.20'));
    update_store_setting('shipping_package_dims', sanitize_text($_POST['shipping_package_dims'] ?? '18x10x2'));
    update_store_setting('print_turnaround_info', sanitize_text($_POST['print_turnaround_info'] ?? ''));

    log_admin_audit('shipping_settings_updated', 'settings', 'shipping', "charge={$shipCharge}, free={$freeThresh}");
    set_admin_flash('success', 'Shipping & courier settings updated.');
    header('Location: shipping.php');
    exit;
}

$s = get_all_site_settings(true);
$shiprocketConfigured = env('SHIPROCKET_EMAIL', '') !== '' && env('SHIPROCKET_PASSWORD', '') !== '';
$delhiveryConfigured = env('DELHIVERY_API_TOKEN', '') !== '';

$pageTitle = 'Shipping & Courier — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Shipping &amp; Courier Management</h1>
    <p>Configure shipping rates, free-delivery thresholds, package defaults, and courier provider status.</p>
  </div>
</div>

<div class="admin-grid-2">
  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">Shipping Charges &amp; Package Defaults</h2>
    </div>
    <div class="admin-card-body">
      <form method="POST" action="shipping.php" class="form-grid">
        <?= admin_csrf_field() ?>

        <div class="form-row-2col">
          <div class="form-group">
            <label for="shipping_charge" class="form-label">Flat Shipping Charge (₹)</label>
            <input type="number" step="0.01" min="0" id="shipping_charge" name="shipping_charge" class="form-input" value="<?= e(get_store_setting('shipping_charge', '49.00')) ?>">
          </div>
          <div class="form-group">
            <label for="free_shipping_threshold" class="form-label">Free Shipping Threshold (₹)</label>
            <input type="number" step="0.01" min="0" id="free_shipping_threshold" name="free_shipping_threshold" class="form-input" value="<?= e(get_store_setting('free_shipping_threshold', '499.00')) ?>">
          </div>
        </div>

        <div class="form-row-2col">
          <div class="form-group">
            <label for="shipping_cod_fee" class="form-label">COD Collection Fee (₹)</label>
            <input type="number" step="0.01" min="0" id="shipping_cod_fee" name="shipping_cod_fee" class="form-input" value="<?= e($s['shipping_cod_fee']) ?>">
          </div>
          <div class="form-group">
            <label for="shipping_pickup_pincode" class="form-label">Pickup PIN Code</label>
            <input type="text" maxlength="6" id="shipping_pickup_pincode" name="shipping_pickup_pincode" class="form-input" value="<?= e($s['shipping_pickup_pincode']) ?>">
          </div>
        </div>

        <div class="form-row-2col">
          <div class="form-group">
            <label for="shipping_package_weight" class="form-label">Default Weight (kg)</label>
            <input type="text" id="shipping_package_weight" name="shipping_package_weight" class="form-input" value="<?= e($s['shipping_package_weight']) ?>">
          </div>
          <div class="form-group">
            <label for="shipping_package_dims" class="form-label">Dimensions (LxBxH cm)</label>
            <input type="text" id="shipping_package_dims" name="shipping_package_dims" class="form-input" value="<?= e($s['shipping_package_dims']) ?>">
          </div>
        </div>

        <div class="form-group">
          <label for="print_turnaround_info" class="form-label">Order Processing / Dispatch Notice</label>
          <textarea id="print_turnaround_info" name="print_turnaround_info" rows="2" class="form-input"><?= e(get_store_setting('print_turnaround_info', '')) ?></textarea>
        </div>

        <hr style="border: none; border-top: 1px solid var(--admin-border);">
        <label class="admin-toggle">
          <input type="checkbox" name="shipping_manual_enabled" value="1" <?= is_feature_enabled('shipping_manual_enabled', true) ? 'checked' : '' ?>>
          <span class="admin-toggle-track"></span>
          <span>Manual Courier &amp; Tracking Entry (Active Fallback)</span>
        </label>
        <label class="admin-toggle">
          <input type="checkbox" name="shipping_shiprocket_enabled" value="1" <?= is_feature_enabled('shipping_shiprocket_enabled', false) ? 'checked' : '' ?>>
          <span class="admin-toggle-track"></span>
          <span>Shiprocket Integration (<?= $shiprocketConfigured ? 'Credentials Present' : 'Not Configured' ?>)</span>
        </label>
        <label class="admin-toggle">
          <input type="checkbox" name="shipping_delhivery_enabled" value="1" <?= is_feature_enabled('shipping_delhivery_enabled', false) ? 'checked' : '' ?>>
          <span class="admin-toggle-track"></span>
          <span>Delhivery Integration (<?= $delhiveryConfigured ? 'Credentials Present' : 'Not Configured' ?>)</span>
        </label>

        <button type="submit" class="admin-btn admin-btn-primary">Save Shipping Settings</button>
      </form>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">Courier API Integration Status</h2>
    </div>
    <div class="admin-card-body" style="display: flex; flex-direction: column; gap: 0.85rem; font-size: 0.85rem;">
      <div>
        <strong>Manual Shipping &amp; Tracking:</strong>
        <span class="badge-status status-active">ACTIVE</span>
        <p style="margin: 0.25rem 0 0; color: var(--admin-text-muted);">Admins enter Courier Name &amp; AWB Tracking ID on Order Details.</p>
      </div>
      <div>
        <strong>Shiprocket API:</strong>
        <span class="badge-status <?= $shiprocketConfigured ? 'status-active' : 'status-inactive' ?>"><?= $shiprocketConfigured ? 'CONFIGURED' : 'NOT CONFIGURED' ?></span>
        <p style="margin: 0.25rem 0 0; color: var(--admin-text-muted);">Set <code>SHIPROCKET_EMAIL</code> and <code>SHIPROCKET_PASSWORD</code> in <code>.env</code> if using API booking.</p>
      </div>
      <div>
        <strong>Delhivery API:</strong>
        <span class="badge-status <?= $delhiveryConfigured ? 'status-active' : 'status-inactive' ?>"><?= $delhiveryConfigured ? 'CONFIGURED' : 'NOT CONFIGURED' ?></span>
        <p style="margin: 0.25rem 0 0; color: var(--admin-text-muted);">Set <code>DELHIVERY_API_TOKEN</code> in <code>.env</code> if using API booking.</p>
      </div>
      <div style="background: #fffbeb; border: 1px solid #fcd34d; color: #92400e; padding: 0.75rem; border-radius: 6px; font-size: 0.78rem;">
        <strong>Partial COD Warning:</strong> Never book a Partial COD order with the full order value as COD. Always verify courier Partial COD support for the remaining 75% balance.
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
