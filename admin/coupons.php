<?php
/**
 * PRINTCASY - Admin Coupons & Offers Management
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin', 'product_manager']);

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: coupons.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'create_coupon') {
        $code = strtoupper(preg_replace('/[^A-Z0-9_-]/i', '', trim((string) ($_POST['code'] ?? ''))));
        $desc = sanitize_text($_POST['description'] ?? '');
        $type = ($_POST['discount_type'] ?? 'percent') === 'flat' ? 'flat' : 'percent';
        $val = max(0.01, round((float) ($_POST['discount_value'] ?? 0), 2));
        $minOrd = max(0, round((float) ($_POST['min_order_amount'] ?? 0), 2));
        $maxDisc = $_POST['max_discount_amount'] !== '' ? max(0, round((float) $_POST['max_discount_amount'], 2)) : null;
        $limit = $_POST['usage_limit'] !== '' ? max(1, (int) $_POST['usage_limit']) : null;
        $expires = trim((string) ($_POST['expires_at'] ?? '')) !== '' ? str_replace('T', ' ', trim((string) $_POST['expires_at'])) . ':00' : null;
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

        if (strlen($code) < 3) {
            set_admin_flash('error', 'Coupon code must be at least 3 alphanumeric characters.');
        } else {
            try {
                $pdo->prepare("
                    INSERT INTO `coupons` (`code`, `description`, `discount_type`, `discount_value`, `min_order_amount`, `max_discount_amount`, `usage_limit`, `expires_at`, `status`)
                    VALUES (:c, :d, :t, :v, :min, :max, :lim, :exp, :st)
                ")->execute([
                    ':c' => $code, ':d' => $desc, ':t' => $type, ':v' => $val,
                    ':min' => $minOrd, ':max' => $maxDisc, ':lim' => $limit, ':exp' => $expires, ':st' => $status
                ]);
                log_admin_audit('coupon_created', 'coupon', $code, "{$type} {$val}");
                set_admin_flash('success', "Coupon '{$code}' created.");
            } catch (Throwable $e) {
                set_admin_flash('error', 'Could not create coupon: ' . $e->getMessage());
            }
        }
        header('Location: coupons.php');
        exit;
    } elseif ($action === 'toggle_coupon') {
        $cid = (int) ($_POST['coupon_id'] ?? 0);
        if ($cid > 0) {
            $cur = $pdo->prepare("SELECT status, code FROM `coupons` WHERE id = ?");
            $cur->execute([$cid]);
            $row = $cur->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $next = $row['status'] === 'active' ? 'inactive' : 'active';
                $pdo->prepare("UPDATE `coupons` SET status = ? WHERE id = ?")->execute([$next, $cid]);
                log_admin_audit('coupon_toggled', 'coupon', (string) $cid, "{$row['code']} -> {$next}");
                set_admin_flash('success', "Coupon '{$row['code']}' is now {$next}.");
            }
        }
        header('Location: coupons.php');
        exit;
    } elseif ($action === 'delete_coupon') {
        $cid = (int) ($_POST['coupon_id'] ?? 0);
        if ($cid > 0) {
            $pdo->prepare("DELETE FROM `coupons` WHERE id = ?")->execute([$cid]);
            log_admin_audit('coupon_deleted', 'coupon', (string) $cid, 'Deleted coupon');
            set_admin_flash('success', 'Coupon deleted.');
        }
        header('Location: coupons.php');
        exit;
    }
}

$coupons = $pdo->query("SELECT * FROM `coupons` ORDER BY `id` DESC")->fetchAll(PDO::FETCH_ASSOC);
$pageTitle = 'Coupons & Offers — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Coupons &amp; Offers</h1>
    <p>Create and manage discount codes validated server-side.</p>
  </div>
</div>

<div class="admin-card" style="margin-bottom: 1.5rem;">
  <div class="admin-card-header"><h2 class="admin-card-title">Create New Coupon</h2></div>
  <div class="admin-card-body">
    <form method="POST" action="coupons.php" class="form-grid">
      <?= admin_csrf_field() ?>
      <input type="hidden" name="action" value="create_coupon">

      <div class="form-row-2col">
        <div class="form-group">
          <label for="code" class="form-label">Coupon Code *</label>
          <input type="text" id="code" name="code" class="form-input" placeholder="e.g. SAVE10" required>
        </div>
        <div class="form-group">
          <label for="description" class="form-label">Description</label>
          <input type="text" id="description" name="description" class="form-input" placeholder="10% off on orders above ₹499">
        </div>
      </div>

      <div class="form-row-2col">
        <div class="form-group">
          <label for="discount_type" class="form-label">Discount Type</label>
          <select id="discount_type" name="discount_type" class="form-select">
            <option value="percent">Percentage (%)</option>
            <option value="flat">Flat Amount (₹)</option>
          </select>
        </div>
        <div class="form-group">
          <label for="discount_value" class="form-label">Discount Value *</label>
          <input type="number" step="0.01" min="0.01" id="discount_value" name="discount_value" class="form-input" required>
        </div>
      </div>

      <div class="form-row-2col">
        <div class="form-group">
          <label for="min_order_amount" class="form-label">Min Order Amount (₹)</label>
          <input type="number" step="0.01" min="0" id="min_order_amount" name="min_order_amount" class="form-input" value="0">
        </div>
        <div class="form-group">
          <label for="max_discount_amount" class="form-label">Max Discount Cap (₹, optional)</label>
          <input type="number" step="0.01" min="0" id="max_discount_amount" name="max_discount_amount" class="form-input">
        </div>
      </div>

      <div class="form-row-2col">
        <div class="form-group">
          <label for="usage_limit" class="form-label">Total Usage Limit (optional)</label>
          <input type="number" min="1" id="usage_limit" name="usage_limit" class="form-input">
        </div>
        <div class="form-group">
          <label for="expires_at" class="form-label">Expiry Date (optional)</label>
          <input type="datetime-local" id="expires_at" name="expires_at" class="form-input">
        </div>
      </div>

      <div><button type="submit" class="admin-btn admin-btn-primary">Create Coupon</button></div>
    </form>
  </div>
</div>

<div class="admin-card">
  <div class="admin-card-header"><h2 class="admin-card-title">Existing Coupons (<?= count($coupons) ?>)</h2></div>
  <div class="admin-table-responsive">
    <table class="admin-table">
      <thead><tr><th>Code</th><th>Discount</th><th>Min Order</th><th>Usage</th><th>Status</th><th style="text-align: right;">Actions</th></tr></thead>
      <tbody>
        <?php foreach ($coupons as $c): ?>
          <tr>
            <td><strong><code><?= e($c['code']) ?></code></strong><br><small style="color: var(--admin-text-muted);"><?= e($c['description'] ?? '') ?></small></td>
            <td><?= $c['discount_type'] === 'percent' ? e($c['discount_value']) . '%' : format_inr_price((float) $c['discount_value']) ?></td>
            <td><?= format_inr_price((float) $c['min_order_amount']) ?></td>
            <td><?= (int) $c['used_count'] ?><?= $c['usage_limit'] ? ' / ' . (int) $c['usage_limit'] : '' ?></td>
            <td><span class="badge-status status-<?= e($c['status']) ?>"><?= strtoupper(e($c['status'])) ?></span></td>
            <td style="text-align: right;">
              <form method="POST" action="coupons.php" style="display: inline;">
                <?= admin_csrf_field() ?>
                <input type="hidden" name="action" value="toggle_coupon">
                <input type="hidden" name="coupon_id" value="<?= (int) $c['id'] ?>">
                <button type="submit" class="admin-btn admin-btn-secondary admin-btn-sm"><?= $c['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
              </form>
              <form method="POST" action="coupons.php" style="display: inline;">
                <?= admin_csrf_field() ?>
                <input type="hidden" name="action" value="delete_coupon">
                <input type="hidden" name="coupon_id" value="<?= (int) $c['id'] ?>">
                <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm btn-confirm-delete" data-confirm-message="Delete coupon <?= e($c['code']) ?>?">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
