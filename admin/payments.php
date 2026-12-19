<?php
/**
 * PRINTCASY - Admin Payment Management & Gateway Settings
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin']);
require_once dirname(__DIR__) . '/includes/RazorpayService.php';

$pdo = getDB();
$rzp = new RazorpayService();
$diag = $rzp->getDiagnosticStatus();
$testResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: payments.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'save_payment_settings') {
        $advPct = max(1, min(99, (int) ($_POST['partial_cod_advance_pct'] ?? 25)));
        $balPct = 100 - $advPct;
        $minAdv = max(0, round((float) ($_POST['partial_cod_min_advance'] ?? 0), 2));

        update_store_setting('razorpay_enabled', !empty($_POST['razorpay_enabled']) ? '1' : '0');
        update_store_setting('payment_full_online_enabled', !empty($_POST['payment_full_online_enabled']) ? '1' : '0');
        update_store_setting('payment_cod_enabled', !empty($_POST['payment_cod_enabled']) ? '1' : '0');
        update_store_setting('payment_partial_cod_enabled', !empty($_POST['payment_partial_cod_enabled']) ? '1' : '0');
        update_store_setting('partial_cod_advance_pct', (string) $advPct);
        update_store_setting('partial_cod_balance_pct', (string) $balPct);
        update_store_setting('partial_cod_min_advance', number_format($minAdv, 2, '.', ''));

        log_admin_audit('payment_settings_updated', 'settings', 'payments', "adv={$advPct}%, cod={$balPct}%");
        set_admin_flash('success', 'Payment settings updated.');
        header('Location: payments.php');
        exit;
    } elseif ($action === 'test_razorpay') {
        if (!$rzp->isConfigured()) {
            $testResult = ['ok' => false, 'msg' => 'Razorpay credentials are not configured in .env / server environment.'];
        } else {
            try {
                $ord = $rzp->createOrder(100, 'rcpt_adm_test_' . time());
                $testResult = ['ok' => true, 'msg' => 'Connected to Razorpay API (' . ($diag['mode'] ?? 'test') . ' mode). Test order created: ' . ($ord['id'] ?? 'OK')];
                log_admin_audit('razorpay_connectivity_test', 'payment_gateway', 'razorpay', 'Success: ' . ($ord['id'] ?? ''));
            } catch (Throwable $e) {
                $testResult = ['ok' => false, 'msg' => 'Razorpay API test failed: ' . $e->getMessage()];
                log_admin_audit('razorpay_connectivity_test', 'payment_gateway', 'razorpay', 'Failed: ' . $e->getMessage());
            }
        }
    }
}

$settings = get_all_site_settings(true);
$recentPayments = $pdo->query("
    SELECT p.*, o.order_number, o.customer_name, o.payment_option
    FROM `payments` p
    JOIN `orders` o ON p.order_id = o.id
    ORDER BY p.id DESC
    LIMIT 20
")->fetchAll(PDO::FETCH_ASSOC);

$maskedKeyId = defined('RAZORPAY_KEY_ID') && RAZORPAY_KEY_ID !== ''
    ? substr(RAZORPAY_KEY_ID, 0, 12) . str_repeat('*', max(0, strlen(RAZORPAY_KEY_ID) - 12))
    : 'Not Configured';

$pageTitle = 'Payment Management — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Payment Management &amp; Gateway</h1>
    <p>Configure Razorpay, split-payment rules, and review payment transactions.</p>
  </div>
</div>

<?php if ($testResult !== null): ?>
  <div class="alert-box <?= $testResult['ok'] ? 'alert-success' : 'alert-error' ?>" role="alert" style="margin-bottom: 1.25rem;">
    <span class="alert-message"><?= e($testResult['msg']) ?></span>
  </div>
<?php endif; ?>

<div class="admin-grid-2" style="margin-bottom: 1.5rem;">
  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">Razorpay Gateway Status</h2>
      <span class="badge-status <?= $rzp->isConfigured() ? 'status-active' : 'status-failed' ?>">
        <?= $rzp->isConfigured() ? strtoupper(e($diag['mode'])) . ' CONNECTED' : 'NOT CONFIGURED' ?>
      </span>
    </div>
    <div class="admin-card-body" style="display: flex; flex-direction: column; gap: 0.75rem; font-size: 0.85rem;">
      <div><strong>Key ID:</strong> <code><?= e($maskedKeyId) ?></code></div>
      <div><strong>Key Secret:</strong> <code><?= $diag['key_secret_present'] ? '•••••••••••• (Loaded from .env)' : 'Missing' ?></code></div>
      <div><strong>cURL Extension:</strong> <?= $diag['curl_loaded'] ? 'Available' : 'Missing' ?></div>
      <p style="font-size: 0.76rem; color: var(--admin-text-muted); margin: 0;">
        Credentials are read from server environment / <code>.env</code> and are never exposed in browser HTML or GitHub.
      </p>
      <form method="POST" action="payments.php">
        <?= admin_csrf_field() ?>
        <input type="hidden" name="action" value="test_razorpay">
        <button type="submit" class="admin-btn admin-btn-secondary admin-btn-sm">Test Razorpay Connectivity</button>
      </form>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">Payment Options &amp; Partial COD</h2>
    </div>
    <div class="admin-card-body">
      <form method="POST" action="payments.php" class="form-grid">
        <?= admin_csrf_field() ?>
        <input type="hidden" name="action" value="save_payment_settings">

        <label class="admin-toggle">
          <input type="checkbox" name="razorpay_enabled" value="1" <?= is_feature_enabled('razorpay_enabled', true) ? 'checked' : '' ?>>
          <span class="admin-toggle-track"></span>
          <span>Enable Razorpay Gateway</span>
        </label>
        <label class="admin-toggle">
          <input type="checkbox" name="payment_full_online_enabled" value="1" <?= is_feature_enabled('payment_full_online_enabled', true) ? 'checked' : '' ?>>
          <span class="admin-toggle-track"></span>
          <span>Enable 100% Online Payment</span>
        </label>
        <label class="admin-toggle">
          <input type="checkbox" name="payment_partial_cod_enabled" value="1" <?= is_feature_enabled('payment_partial_cod_enabled', true) ? 'checked' : '' ?>>
          <span class="admin-toggle-track"></span>
          <span>Enable Partial COD (Advance + COD)</span>
        </label>
        <label class="admin-toggle">
          <input type="checkbox" name="payment_cod_enabled" value="1" <?= is_feature_enabled('payment_cod_enabled', false) ? 'checked' : '' ?>>
          <span class="admin-toggle-track"></span>
          <span>Enable 100% Cash on Delivery (if supported)</span>
        </label>

        <div class="form-row-2col">
          <div class="form-group">
            <label for="partial_cod_advance_pct" class="form-label">Advance %</label>
            <input type="number" id="partial_cod_advance_pct" name="partial_cod_advance_pct" min="1" max="99" class="form-input" value="<?= e($settings['partial_cod_advance_pct']) ?>">
          </div>
          <div class="form-group">
            <label for="partial_cod_min_advance" class="form-label">Min Advance (₹)</label>
            <input type="number" id="partial_cod_min_advance" name="partial_cod_min_advance" step="0.01" min="0" class="form-input" value="<?= e($settings['partial_cod_min_advance']) ?>">
          </div>
        </div>

        <button type="submit" class="admin-btn admin-btn-primary">Save Payment Settings</button>
      </form>
    </div>
  </div>
</div>

<div class="admin-card">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Recent Payment Transactions (<?= count($recentPayments) ?>)</h2>
  </div>
  <div class="admin-table-responsive">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Order</th>
          <th>Customer</th>
          <th>Option</th>
          <th>Gateway Order / Payment ID</th>
          <th>Amount</th>
          <th>Status</th>
          <th>Date</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($recentPayments as $p): ?>
          <tr>
            <td><a href="order-details.php?id=<?= (int) $p['order_id'] ?>"><strong><?= e($p['order_number']) ?></strong></a></td>
            <td><?= e($p['customer_name']) ?></td>
            <td><?= e($p['payment_option'] ?? 'full_prepaid') ?></td>
            <td style="font-size: 0.75rem;">
              <code><?= e($p['gateway_order_id'] ?: '-') ?></code><br>
              <code><?= e($p['gateway_payment_id'] ?: '-') ?></code>
            </td>
            <td><strong><?= format_inr_price((float) $p['amount']) ?></strong></td>
            <td><span class="badge-status status-<?= e($p['payment_status']) ?>"><?= strtoupper(e($p['payment_status'])) ?></span></td>
            <td style="font-size: 0.78rem; color: var(--admin-text-muted);"><?= e($p['created_at']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
