<?php
/**
 * PRINTCASY - Admin Customer Notification Settings & Templates
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_once dirname(__DIR__) . '/includes/EmailService.php';
require_admin_role(['super_admin', 'admin']);

$pdo = getDB();
$mailer = new EmailService();
$smtpDiag = $mailer->getDiagnosticStatus();
$eventToggles = [
    'notify_evt_order_placed'    => 'Order Placed (Customer)',
    'notify_evt_payment_success' => 'Payment / Advance Confirmed (Customer)',
    'notify_evt_processing'      => 'Order Processing Started (Customer)',
    'notify_evt_dispatched'      => 'Order Shipped / Dispatched (Customer)',
    'notify_evt_delivered'       => 'Order Delivered (Customer)',
    'notify_evt_cancelled'       => 'Order Cancelled (Customer)',
    'notify_evt_refunded'        => 'Refund Processed (Customer)',
    'notify_evt_admin_alerts'    => 'Admin Alerts (New Order, Payment, Cancel, Refund)',
];
$templateKeys = [
    'order_placed'    => 'Order Placed',
    'payment_success' => 'Payment Successful',
    'advance_paid'    => '25% Advance Payment Successful',
    'processing'      => 'Order Processing',
    'dispatched'      => 'Order Dispatched',
    'delivered'       => 'Order Delivered',
    'cancelled'       => 'Order Cancelled',
    'refunded'        => 'Refund Processed',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: notifications.php');
        exit;
    }

    $postAction = $_POST['action'] ?? 'save_notifications';
    if ($postAction === 'send_test_email') {
        $testEmail = trim((string) ($_POST['test_email'] ?? ''));
        if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            set_admin_flash('error', 'Please enter a valid recipient email address for the test email.');
        } else {
            $msg = build_printcasy_email(
                'SMTP Test Email',
                'This is a test email from your PRINTCASY Admin Panel confirming SMTP connectivity and template rendering.'
            );
            $res = $mailer->send($testEmail, 'PRINTCASY SMTP Test Email', $msg['html'], $msg['text'], 'test_email_' . time());
            if ($res['success']) {
                set_admin_flash('success', "Test email sent successfully to {$testEmail}.");
            } else {
                set_admin_flash('error', 'Test email failed: ' . ($res['error'] ?? 'Unknown error'));
            }
        }
        header('Location: notifications.php');
        exit;
    }

    update_store_setting('notify_email_enabled', !empty($_POST['notify_email_enabled']) ? '1' : '0');
    update_store_setting('notify_sms_enabled', !empty($_POST['notify_sms_enabled']) ? '1' : '0');
    update_store_setting('notify_whatsapp_api_enabled', !empty($_POST['notify_whatsapp_api_enabled']) ? '1' : '0');
    update_store_setting('sms_provider', sanitize_text($_POST['sms_provider'] ?? 'none'));
    update_store_setting('sms_sender_id', sanitize_text($_POST['sms_sender_id'] ?? ''));

    $adminNotifyEmail = trim((string) ($_POST['admin_notify_email'] ?? ''));
    if ($adminNotifyEmail === '' || filter_var($adminNotifyEmail, FILTER_VALIDATE_EMAIL)) {
        update_store_setting('admin_notify_email', $adminNotifyEmail);
    }

    foreach ($eventToggles as $evtKey => $_evtLabel) {
        update_store_setting($evtKey, !empty($_POST[$evtKey]) ? '1' : '0');
    }

    $tpls = $_POST['templates'] ?? [];
    if (is_array($tpls)) {
        foreach ($templateKeys as $k => $_label) {
            if (isset($tpls[$k])) {
                update_store_setting('notify_tpl_' . $k, trim((string) $tpls[$k]));
            }
        }
    }

    log_admin_audit('notification_settings_updated', 'settings', 'notifications', 'Updated notification channels and templates');
    set_admin_flash('success', 'Notification settings & templates saved.');
    header('Location: notifications.php');
    exit;
}

$s = get_all_site_settings(true);
$smtpConfigured = $smtpDiag['configured'];
$smsConfigured = ($s['sms_provider'] ?? 'none') !== 'none' && env('SMS_API_KEY', '') !== '';
$waApiConfigured = env('WHATSAPP_API_TOKEN', '') !== '';

$logs = $pdo->query("SELECT * FROM `notification_logs` ORDER BY `id` DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Notifications — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Customer Notification Management</h1>
    <p>Configure Email, SMS, and WhatsApp notification channels and message templates.</p>
  </div>
</div>

<form method="POST" action="notifications.php" class="form-grid" style="gap: 1.25rem;">
  <?= admin_csrf_field() ?>

  <div class="admin-card">
    <div class="admin-card-header"><h2 class="admin-card-title">Channel Integration Status</h2></div>
    <div class="admin-card-body form-grid">
      <label class="admin-toggle">
        <input type="checkbox" name="notify_email_enabled" value="1" <?= is_feature_enabled('notify_email_enabled', false) ? 'checked' : '' ?>>
        <span class="admin-toggle-track"></span>
        <span><strong>Email Notifications</strong> — <span class="badge-status <?= $smtpConfigured ? 'status-active' : 'status-inactive' ?>"><?= $smtpConfigured ? 'SMTP CONFIGURED' : 'SMTP NOT CONFIGURED' ?></span></span>
      </label>

      <label class="admin-toggle">
        <input type="checkbox" name="notify_sms_enabled" value="1" <?= is_feature_enabled('notify_sms_enabled', false) ? 'checked' : '' ?>>
        <span class="admin-toggle-track"></span>
        <span><strong>SMS Notifications</strong> — <span class="badge-status <?= $smsConfigured ? 'status-active' : 'status-inactive' ?>"><?= $smsConfigured ? 'CONFIGURED' : 'SMS notifications are not configured.' ?></span></span>
      </label>

      <label class="admin-toggle">
        <input type="checkbox" name="notify_whatsapp_api_enabled" value="1" <?= is_feature_enabled('notify_whatsapp_api_enabled', false) ? 'checked' : '' ?>>
        <span class="admin-toggle-track"></span>
        <span><strong>WhatsApp Business API</strong> — <span class="badge-status <?= $waApiConfigured ? 'status-active' : 'status-inactive' ?>"><?= $waApiConfigured ? 'CONFIGURED' : 'MANUAL LINK ONLY (API NOT CONFIGURED)' ?></span></span>
      </label>

      <div class="form-row-2col">
        <div class="form-group">
          <label for="sms_provider" class="form-label">SMS Provider</label>
          <select id="sms_provider" name="sms_provider" class="form-select">
            <option value="none" <?= ($s['sms_provider'] ?? 'none') === 'none' ? 'selected' : '' ?>>None</option>
            <option value="fast2sms" <?= ($s['sms_provider'] ?? '') === 'fast2sms' ? 'selected' : '' ?>>Fast2SMS</option>
            <option value="2factor" <?= ($s['sms_provider'] ?? '') === '2factor' ? 'selected' : '' ?>>2Factor</option>
            <option value="msg91" <?= ($s['sms_provider'] ?? '') === 'msg91' ? 'selected' : '' ?>>MSG91</option>
          </select>
        </div>
        <div class="form-group">
          <label for="sms_sender_id" class="form-label">SMS Sender ID (DLT)</label>
          <input type="text" id="sms_sender_id" name="sms_sender_id" class="form-input" value="<?= e($s['sms_sender_id']) ?>" placeholder="e.g. PRTCXY">
        </div>
      </div>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-header"><h2 class="admin-card-title">SMTP Configuration &amp; Email Events</h2></div>
    <div class="admin-card-body form-grid">
      <div style="padding: 0.85rem 1rem; background: var(--admin-surface-subtle); border: 1px solid var(--admin-border); border-radius: 8px; font-size: 0.8125rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap: 0.5rem;">
        <div><strong>SMTP Host:</strong> <code><?= e($smtpDiag['host_masked']) ?></code></div>
        <div><strong>Encryption:</strong> <code><?= e(strtoupper($smtpDiag['encryption'])) ?></code></div>
        <div><strong>SMTP User:</strong> <code><?= e($smtpDiag['user_display']) ?></code></div>
        <div><strong>SMTP Password:</strong> <code><?= $smtpDiag['pass_present'] ? '•••••••• (Configured in .env)' : 'Not Configured' ?></code></div>
      </div>

      <div class="form-group">
        <label for="admin_notify_email" class="form-label">Admin Alert Recipient Email</label>
        <input type="email" id="admin_notify_email" name="admin_notify_email" class="form-input" value="<?= e(get_store_setting('admin_notify_email', env('ADMIN_NOTIFY_EMAIL', ''))) ?>" placeholder="admin@yourdomain.com">
        <span class="admin-helper">Receives alerts for new orders, verified payments, cancellations, and refunds.</span>
      </div>

      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: 0.65rem;">
        <?php foreach ($eventToggles as $evtKey => $evtLabel): ?>
          <label class="admin-toggle">
            <input type="checkbox" name="<?= e($evtKey) ?>" value="1" <?= is_feature_enabled($evtKey, true) ? 'checked' : '' ?>>
            <span class="admin-toggle-track"></span>
            <span><?= e($evtLabel) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-header"><h2 class="admin-card-title">Order Status Message Templates</h2></div>
    <div class="admin-card-body" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: 0.9rem;">
      <?php foreach ($templateKeys as $k => $label): ?>
        <?php $val = get_store_setting('notify_tpl_' . $k, "Hi {customer_name}, your PRINTCASY order {order_number} update: {$label}."); ?>
        <div class="form-group">
          <label for="tpl_<?= e($k) ?>" class="form-label"><?= e($label) ?></label>
          <textarea id="tpl_<?= e($k) ?>" name="templates[<?= e($k) ?>]" rows="2" class="form-input"><?= e($val) ?></textarea>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div style="display: flex; justify-content: flex-end;">
    <button type="submit" class="admin-btn admin-btn-primary">Save Notification Settings</button>
  </div>
</form>

<div class="admin-card" style="margin-top: 1.5rem;">
  <div class="admin-card-header"><h2 class="admin-card-title">Send Test Email</h2></div>
  <div class="admin-card-body">
    <form method="POST" action="notifications.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: center;">
      <?= admin_csrf_field() ?>
      <input type="hidden" name="action" value="send_test_email">
      <input type="email" name="test_email" class="admin-input" placeholder="Enter recipient email to test SMTP..." required style="flex: 1 1 240px; min-width: 0; max-width: 380px;">
      <button type="submit" class="admin-btn admin-btn-secondary">Send Test Email</button>
    </form>
  </div>
</div>

<?php if (!empty($logs)): ?>
<div class="admin-card" style="margin-top: 1.5rem;">
  <div class="admin-card-header"><h2 class="admin-card-title">Notification Delivery Logs</h2></div>
  <div class="admin-table-responsive">
    <table class="admin-table">
      <thead><tr><th>Channel</th><th>Recipient</th><th>Template</th><th>Status</th><th>Date</th></tr></thead>
      <tbody>
        <?php foreach ($logs as $lg): ?>
          <tr>
            <td><?= strtoupper(e($lg['channel'])) ?></td>
            <td><?= e($lg['recipient']) ?></td>
            <td><?= e($lg['subject_or_template'] ?? '-') ?></td>
            <td><?= e($lg['status']) ?></td>
            <td><?= e($lg['created_at']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
