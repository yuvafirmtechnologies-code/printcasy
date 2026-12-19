<?php
/**
 * PRINTCASY - Admin Inventory & Stock Management
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin', 'product_manager']);

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: inventory.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $productId = (int) ($_POST['product_id'] ?? 0);

    if ($action === 'update_stock' && $productId > 0) {
        $qty = max(0, (int) ($_POST['stock_qty'] ?? 0));
        $threshold = max(0, (int) ($_POST['low_stock_threshold'] ?? 10));
        $requestedStatus = trim((string) ($_POST['stock_status'] ?? 'in_stock'));
        $note = sanitize_text($_POST['adjustment_note'] ?? '');

        if (!in_array($requestedStatus, ['in_stock', 'low_stock', 'out_of_stock'], true)) {
            $requestedStatus = 'in_stock';
        }
        // Quantity 0 automatically marks Out of Stock
        if ($qty === 0) {
            $requestedStatus = 'out_of_stock';
        } elseif ($requestedStatus === 'in_stock' && $qty <= $threshold) {
            $requestedStatus = 'low_stock';
        }

        $prevStmt = $pdo->prepare("SELECT product_name, stock_qty, stock_status FROM `products` WHERE id = :id LIMIT 1");
        $prevStmt->execute([':id' => $productId]);
        $prev = $prevStmt->fetch(PDO::FETCH_ASSOC);

        if ($prev) {
            $prevQty = (int) $prev['stock_qty'];
            $delta = $qty - $prevQty;

            $pdo->beginTransaction();
            try {
                $pdo->prepare("
                    UPDATE `products`
                    SET `stock_qty` = :qty,
                        `low_stock_threshold` = :thresh,
                        `stock_status` = :st,
                        `updated_at` = CURRENT_TIMESTAMP
                    WHERE `id` = :id
                ")->execute([
                    ':qty'    => $qty,
                    ':thresh' => $threshold,
                    ':st'     => $requestedStatus,
                    ':id'     => $productId,
                ]);

                $pdo->prepare("
                    INSERT INTO `inventory_transactions` (`product_id`, `change_qty`, `previous_qty`, `new_qty`, `reason`)
                    VALUES (:pid, :chg, :prev, :newq, :reason)
                ")->execute([
                    ':pid'    => $productId,
                    ':chg'    => $delta,
                    ':prev'   => $prevQty,
                    ':newq'   => $qty,
                    ':reason' => $note !== '' ? $note : "Manual stock update ({$requestedStatus})",
                ]);

                $pdo->commit();
                log_admin_audit('inventory_update', 'product', (string) $productId, "Qty {$prevQty} -> {$qty}, status={$requestedStatus}");
                set_admin_flash('success', "Stock updated for '{$prev['product_name']}'.");
            } catch (Throwable $e) {
                $pdo->rollBack();
                set_admin_flash('error', 'Failed to update stock: ' . $e->getMessage());
            }
        }
        header('Location: inventory.php');
        exit;
    }
}

$filter = trim($_GET['filter'] ?? 'all');
$where = '';
if ($filter === 'in_stock') {
    $where = "WHERE p.status = 'active' AND p.stock_status = 'in_stock' AND p.stock_qty > p.low_stock_threshold";
} elseif ($filter === 'low_stock') {
    $where = "WHERE p.status = 'active' AND (p.stock_status = 'low_stock' OR (p.stock_qty > 0 AND p.stock_qty <= p.low_stock_threshold))";
} elseif ($filter === 'out_of_stock') {
    $where = "WHERE p.stock_status = 'out_of_stock' OR p.stock_qty = 0";
} elseif ($filter === 'inactive') {
    $where = "WHERE p.status = 'inactive'";
}

$products = $pdo->query("
    SELECT p.id, p.product_name, p.slug, p.sku, p.status, p.stock_qty, p.low_stock_threshold, p.stock_status, p.updated_at
    FROM `products` p
    {$where}
    ORDER BY p.id ASC
")->fetchAll(PDO::FETCH_ASSOC);

$recentLogs = $pdo->query("
    SELECT it.*, p.product_name
    FROM `inventory_transactions` it
    JOIN `products` p ON it.product_id = p.id
    ORDER BY it.id DESC
    LIMIT 15
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Inventory & Stock — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Inventory &amp; Stock Management</h1>
    <p>Manage product quantities, low-stock thresholds, and manual availability overrides.</p>
  </div>
</div>

<div class="filter-bar">
  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <?php foreach (['all' => 'All', 'in_stock' => 'In Stock', 'low_stock' => 'Low Stock', 'out_of_stock' => 'Out of Stock', 'inactive' => 'Inactive'] as $k => $lbl): ?>
      <a href="inventory.php?filter=<?= urlencode($k) ?>" class="admin-btn admin-btn-sm <?= $filter === $k ? 'admin-btn-primary' : 'admin-btn-secondary' ?>"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="admin-card">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Product Stock Levels (<?= count($products) ?>)</h2>
  </div>
  <div class="admin-table-responsive">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Product</th>
          <th>Visibility</th>
          <th>Current Stock</th>
          <th>Threshold</th>
          <th>Availability Status</th>
          <th>Adjustment &amp; Save</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($products)): ?>
          <tr><td colspan="6" style="text-align: center; padding: 2rem; color: var(--admin-text-muted);">No products match this stock filter.</td></tr>
        <?php else: ?>
          <?php foreach ($products as $prod): ?>
            <tr>
              <td>
                <strong><?= e($prod['product_name']) ?></strong><br>
                <code style="font-size: 0.72rem; color: var(--admin-text-muted);"><?= e($prod['sku'] ?: $prod['slug']) ?></code>
              </td>
              <td>
                <span class="badge-status status-<?= e($prod['status']) ?>"><?= strtoupper(e($prod['status'])) ?></span>
              </td>
              <td colspan="4">
                <form method="POST" action="inventory.php" style="display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: center;">
                  <?= admin_csrf_field() ?>
                  <input type="hidden" name="action" value="update_stock">
                  <input type="hidden" name="product_id" value="<?= (int) $prod['id'] ?>">
                  <input type="number" name="stock_qty" min="0" value="<?= (int) $prod['stock_qty'] ?>" class="form-input" style="width: 82px; padding: 0.3rem 0.45rem;" title="Quantity">
                  <input type="number" name="low_stock_threshold" min="0" value="<?= (int) ($prod['low_stock_threshold'] ?? 10) ?>" class="form-input" style="width: 72px; padding: 0.3rem 0.45rem;" title="Low stock threshold">
                  <select name="stock_status" class="form-select" style="width: auto; min-width: 135px; padding: 0.3rem 0.45rem;">
                    <option value="in_stock" <?= $prod['stock_status'] === 'in_stock' ? 'selected' : '' ?>>In Stock</option>
                    <option value="low_stock" <?= $prod['stock_status'] === 'low_stock' ? 'selected' : '' ?>>Low Stock</option>
                    <option value="out_of_stock" <?= $prod['stock_status'] === 'out_of_stock' ? 'selected' : '' ?>>Out of Stock</option>
                  </select>
                  <input type="text" name="adjustment_note" placeholder="Adjustment note (optional)" class="admin-input" style="flex: 1 1 150px; min-width: 140px; padding: 0.35rem 0.55rem;">
                  <button type="submit" class="admin-btn admin-btn-primary admin-btn-sm">Update</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (!empty($recentLogs)): ?>
<div class="admin-card">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Recent Stock Adjustments</h2>
  </div>
  <div class="admin-table-responsive">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Date</th>
          <th>Product</th>
          <th>Change</th>
          <th>Before → After</th>
          <th>Reason</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($recentLogs as $lg): ?>
          <tr>
            <td style="font-size: 0.8rem; color: var(--admin-text-muted);"><?= e($lg['created_at']) ?></td>
            <td><strong><?= e($lg['product_name']) ?></strong></td>
            <td><?= (int) $lg['change_qty'] >= 0 ? '+' . (int) $lg['change_qty'] : (int) $lg['change_qty'] ?></td>
            <td><?= (int) $lg['previous_qty'] ?> → <strong><?= (int) $lg['new_qty'] ?></strong></td>
            <td><?= e($lg['reason']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
