<?php
/**
 * CoverCraft - Admin Store Settings Manager (Phase 5)
 *
 * Configures business details, shipping fees, free shipping threshold,
 * and customer support contacts without exposing payment gateway secrets.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin']);
require_once dirname(__DIR__) . '/includes/policies.php';

$pdo = getDB();
$error = '';
$policyDefs = get_policy_definitions();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        $error = 'CSRF validation failed. Settings not saved.';
    } elseif (($_POST['form_action'] ?? 'save_general') === 'save_policies') {
        $postedPolicies = $_POST['policies'] ?? [];
        if (is_array($postedPolicies)) {
            foreach ($policyDefs as $slug => $pInfo) {
                $raw = trim((string) ($postedPolicies[$slug] ?? ''));
                $defaultRaw = trim(get_default_policy_content($slug));
                // Store empty string when matching default so dynamic placeholders stay live
                $toSave = ($raw === '' || $raw === $defaultRaw) ? '' : $raw;
                update_store_setting($pInfo['setting_key'], $toSave);
            }
        }
        set_admin_flash('success', 'Policy page contents successfully updated.');
        header('Location: settings.php#policies-editor');
        exit;
    } else {
        $storeName = sanitize_text($_POST['store_name'] ?? '');
        $storeTagline = sanitize_text($_POST['store_tagline'] ?? '');
        $contactEmail = trim(strtolower($_POST['contact_email'] ?? ''));
        $contactPhone = trim($_POST['contact_phone'] ?? '');
        $storeAddress = sanitize_text($_POST['store_address'] ?? '');
        $shippingCharge = (float) ($_POST['shipping_charge'] ?? 49.00);
        $freeShippingThreshold = (float) ($_POST['free_shipping_threshold'] ?? 499.00);
        $turnaround = sanitize_text($_POST['print_turnaround_info'] ?? '');

        if (strlen($storeName) < 2) {
            $error = 'Store name must be at least 2 characters.';
        } elseif (!validate_email($contactEmail)) {
            $error = 'Please enter a valid store support email.';
        } elseif ($shippingCharge < 0 || $freeShippingThreshold < 0) {
            $error = 'Shipping charges and thresholds cannot be negative.';
        } else {
            update_store_setting('store_name', $storeName);
            update_store_setting('store_tagline', $storeTagline);
            update_store_setting('contact_email', $contactEmail);
            update_store_setting('contact_phone', $contactPhone);
            update_store_setting('store_address', $storeAddress);
            update_store_setting('shipping_charge', number_format($shippingCharge, 2, '.', ''));
            update_store_setting('free_shipping_threshold', number_format($freeShippingThreshold, 2, '.', ''));
            update_store_setting('print_turnaround_info', $turnaround);

            set_admin_flash('success', 'Store configuration settings successfully updated.');
            header('Location: settings.php');
            exit;
        }
    }
}

// Load current settings from database
$storeName = get_store_setting('store_name', 'PRINTCASY');
$storeTagline = get_store_setting('store_tagline', 'Your Style. Your Case.');
$contactEmail = get_store_setting('contact_email', 'support@printcasy.local');
$contactPhone = get_store_setting('contact_phone', '+91 9949004937');
$storeAddress = get_store_setting('store_address', '[PLACEHOLDER: Registered Business Address]');
$shippingCharge = (float) get_store_setting('shipping_charge', '49.00');
$freeShippingThreshold = (float) get_store_setting('free_shipping_threshold', '499.00');
$turnaround = get_store_setting('print_turnaround_info', 'Custom UV prints are prepared within 24–48 business hours.');

$pageTitle = 'Store Settings — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Store Settings & Shipping Policy</h1>
    <p>Configure customer support contact details, delivery fees, and order processing notices.</p>
  </div>
</div>

<?php if (!empty($error)): ?>
  <div class="alert-box alert-error" role="alert" style="margin-bottom: 1.5rem;">
    <span class="alert-message"><?= e($error) ?></span>
  </div>
<?php endif; ?>

<div class="admin-grid-aside">
  <!-- Settings Form -->
  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">General Configuration</h2>
    </div>
    <div class="admin-card-body">
      <form method="POST" action="settings.php" class="form-grid" novalidate>
        <?= admin_csrf_field() ?>

        <div class="form-row-2col">
          <div class="form-group">
            <label for="store_name" class="form-label">Store Brand Name <span class="label-required">*</span></label>
            <input type="text" id="store_name" name="store_name" class="form-input" value="<?= e($storeName) ?>" required>
          </div>

          <div class="form-group">
            <label for="store_tagline" class="form-label">Store Tagline</label>
            <input type="text" id="store_tagline" name="store_tagline" class="form-input" value="<?= e($storeTagline) ?>">
          </div>
        </div>

        <div class="form-row-2col">
          <div class="form-group">
            <label for="contact_email" class="form-label">Support Email Address <span class="label-required">*</span></label>
            <input type="email" id="contact_email" name="contact_email" class="form-input" value="<?= e($contactEmail) ?>" required>
          </div>

          <div class="form-group">
            <label for="contact_phone" class="form-label">Support Telephone / Mobile <span class="label-required">*</span></label>
            <input type="text" id="contact_phone" name="contact_phone" class="form-input" value="<?= e($contactPhone) ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label for="store_address" class="form-label">Physical Shop / Fulfillment Address</label>
          <textarea id="store_address" name="store_address" class="form-input" rows="2"><?= e($storeAddress) ?></textarea>
        </div>

        <hr style="border: none; border-top: 1px dashed var(--admin-border); margin: 0.5rem 0;">
        <h3 style="font-size: 1rem; font-weight: 700; color: var(--admin-text-main); margin: 0 0 0.5rem 0;">Delivery & Shipping Policy</h3>

        <div class="form-row-2col">
          <div class="form-group">
            <label for="shipping_charge" class="form-label">Flat Delivery Charge (INR ₹) <span class="label-required">*</span></label>
            <input type="number" id="shipping_charge" name="shipping_charge" step="0.01" min="0" class="form-input" value="<?= number_format($shippingCharge, 2, '.', '') ?>" required>
            <small style="font-size: 0.75rem; color: var(--admin-text-muted);">Charged when cart total is below the free threshold.</small>
          </div>

          <div class="form-group">
            <label for="free_shipping_threshold" class="form-label">Free Delivery Threshold (INR ₹) <span class="label-required">*</span></label>
            <input type="number" id="free_shipping_threshold" name="free_shipping_threshold" step="0.01" min="0" class="form-input" value="<?= number_format($freeShippingThreshold, 2, '.', '') ?>" required>
            <small style="font-size: 0.75rem; color: var(--admin-text-muted);">Orders at or above this amount receive free delivery.</small>
          </div>
        </div>

        <div class="form-group">
          <label for="print_turnaround_info" class="form-label">Customer Order Processing Notice</label>
          <textarea id="print_turnaround_info" name="print_turnaround_info" class="form-input" rows="2"><?= e($turnaround) ?></textarea>
        </div>

        <div style="display: flex; justify-content: flex-end; margin-top: 1rem;">
          <button type="submit" class="primary-btn">
            <span>Save Store Settings</span>
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Gateway & Environment Security Card -->
  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">Payment Gateway Status</h2>
    </div>
    <div class="admin-card-body" style="font-size: 0.8125rem; display: flex; flex-direction: column; gap: 0.75rem;">
      <div>
        <span style="color: var(--admin-text-muted);">Configured Gateway:</span><br>
        <strong>Razorpay Standard Web Checkout</strong>
      </div>
      <div>
        <span style="color: var(--admin-text-muted);">Active Operating Mode:</span><br>
        <span class="badge-status status-pending" style="font-size: 0.75rem; margin-top: 0.25rem;">
          SANDBOX TEST MODE
        </span>
      </div>
      <div>
        <span style="color: var(--admin-text-muted);">Public Key ID:</span><br>
        <code style="font-size: 0.75rem; background: #f1f5f9; padding: 0.2rem 0.4rem; border-radius: 4px;">
          <?= defined('RAZORPAY_KEY_ID') ? substr(RAZORPAY_KEY_ID, 0, 10) . '...' : 'Not Configured' ?>
        </code>
      </div>
      <div style="background: #f8fafc; border: 1px solid var(--admin-border); border-radius: 6px; padding: 0.75rem; font-size: 0.75rem; color: #475569; line-height: 1.4;">
        🔒 <strong>Security Policy:</strong> Razorpay Key Secrets and webhook credentials remain encrypted inside <code>.env</code> and are never displayed in the administrator web UI.
      </div>
    </div>
  </div>
</div>

<!-- Policies & Legal Information Editor -->
<div class="admin-card" id="policies-editor" style="margin-top: 1.5rem;">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Policies &amp; Legal Pages Content</h2>
  </div>
  <div class="admin-card-body">
    <p style="font-size: 0.85rem; color: var(--admin-text-muted); margin-top: 0; margin-bottom: 1rem;">
      Edit customer-facing policy pages without modifying PHP files. Use numbered headings (e.g. <code>1. Section Title</code>) and blank lines between paragraphs. Clear a box to restore the default template.
    </p>
    <form method="POST" action="settings.php#policies-editor" class="form-grid">
      <?= admin_csrf_field() ?>
      <input type="hidden" name="form_action" value="save_policies">

      <?php foreach ($policyDefs as $slug => $pInfo): ?>
        <div class="form-group" style="border: 1px solid var(--admin-border); border-radius: 8px; padding: 0.9rem 1rem; background: #ffffff;">
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.45rem; flex-wrap: wrap;">
            <label for="policy_<?= e($slug) ?>" class="form-label" style="margin: 0; font-weight: 700;">
              <?= e($pInfo['title']) ?>
            </label>
            <a href="../<?= e($pInfo['file']) ?>" target="_blank" class="secondary-btn btn-sm" style="font-size: 0.75rem; padding: 0.2rem 0.55rem;">View Page ↗</a>
          </div>
          <textarea
            id="policy_<?= e($slug) ?>"
            name="policies[<?= e($slug) ?>]"
            class="form-input"
            rows="6"
            style="font-size: 0.8125rem; line-height: 1.5;"
          ><?= e(get_policy_content($slug)) ?></textarea>
        </div>
      <?php endforeach; ?>

      <div style="display: flex; justify-content: flex-end; margin-top: 0.5rem;">
        <button type="submit" class="primary-btn">
          <span>Save All Policy Pages</span>
        </button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

