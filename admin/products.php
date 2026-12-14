<?php
/**
 * CoverCraft - Admin Product Management (Phase 5)
 *
 * List, activate/deactivate, and safely delete mobile cover products.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_login();

$pdo = getDB();

// Handle Actions (Toggle Status, Safe Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $productId = (int) ($_POST['product_id'] ?? 0);
    $token = $_POST['_admin_csrf_token'] ?? null;

    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed. Action aborted.');
        header('Location: products.php');
        exit;
    }

    if ($action === 'toggle_status' && $productId > 0) {
        $stmt = $pdo->prepare("SELECT status FROM `products` WHERE id = :id");
        $stmt->execute([':id' => $productId]);
        $current = $stmt->fetchColumn();
        if ($current !== false) {
            $newStatus = ($current === 'active') ? 'inactive' : 'active';
            $upStmt = $pdo->prepare("UPDATE `products` SET `status` = :st, `updated_at` = CURRENT_TIMESTAMP WHERE id = :id");
            $upStmt->execute([':st' => $newStatus, ':id' => $productId]);
            set_admin_flash('success', "Product status changed to '{$newStatus}'.");
        }
        header('Location: products.php');
        exit;
    }

    if ($action === 'bulk_update_prices') {
        $prices = $_POST['prices'] ?? [];
        if (!is_array($prices) || empty($prices)) {
            set_admin_flash('error', 'No price data received for bulk update.');
            header('Location: products.php');
            exit;
        }

        $pdo->beginTransaction();
        $updated = 0;
        $errors = [];

        try {
            $upStmt = $pdo->prepare("
                UPDATE `products` 
                SET `regular_price` = :reg, 
                    `sale_price`    = :sale, 
                    `price`         = :price, 
                    `updated_at`    = CURRENT_TIMESTAMP 
                WHERE `id` = :id
            ");

            foreach ($prices as $pid => $data) {
                $pid = (int) $pid;
                $regRaw = trim($data['regular_price'] ?? '');
                $saleRaw = trim($data['sale_price'] ?? '');

                if ($regRaw === '' || !is_numeric($regRaw) || (float) $regRaw <= 0) {
                    $errors[] = "Product #{$pid}: Regular Price must be greater than zero.";
                    continue;
                }

                $regVal = round((float) $regRaw, 2);
                $saleVal = null;

                if ($saleRaw !== '') {
                    if (!is_numeric($saleRaw) || (float) $saleRaw < 0) {
                        $errors[] = "Product #{$pid}: Sale Price cannot be negative.";
                        continue;
                    }
                    $saleFloat = round((float) $saleRaw, 2);
                    if ($saleFloat >= $regVal) {
                        $errors[] = "Product #{$pid}: Sale Price (₹{$saleFloat}) must be strictly lower than Regular Price (₹{$regVal}).";
                        continue;
                    }
                    $saleVal = $saleFloat;
                }

                $effectivePrice = ($saleVal !== null && $saleVal > 0) ? $saleVal : $regVal;

                $upStmt->execute([
                    ':reg'   => $regVal,
                    ':sale'  => $saleVal,
                    ':price' => $effectivePrice,
                    ':id'    => $pid,
                ]);
                $updated++;
            }

            if (!empty($errors)) {
                $pdo->rollBack();
                set_admin_flash('error', 'Bulk update failed: ' . implode(' ', $errors));
            } else {
                $pdo->commit();
                set_admin_flash('success', "Bulk prices updated successfully for {$updated} product(s).");
            }
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_admin_flash('error', 'Bulk update error: ' . $e->getMessage());
        }

        header('Location: products.php');
        exit;
    }

    if ($action === 'delete' && $productId > 0) {
        // Safe Delete Check: Verify if product has dependent order items
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM `order_items` WHERE `product_id` = :id");
        $checkStmt->execute([':id' => $productId]);
        $orderCount = (int) $checkStmt->fetchColumn();

        if ($orderCount > 0) {
            set_admin_flash('error', "Cannot delete product #{$productId}: It is referenced in {$orderCount} historical order item(s). You can deactivate it to hide it from the storefront instead.");
        } else {
            // Delete associated product images first
            $pdo->prepare("DELETE FROM `product_images` WHERE `product_id` = :id")->execute([':id' => $productId]);
            $pdo->prepare("DELETE FROM `products` WHERE `id` = :id")->execute([':id' => $productId]);
            set_admin_flash('success', "Product #{$productId} deleted successfully.");
        }
        header('Location: products.php');
        exit;
    }
}

// Search & Filter parameters
$searchQuery = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? 'all');

$where = [];
$params = [];
if ($searchQuery !== '') {
    $where[] = "(p.product_name LIKE :q1 OR p.slug LIKE :q2)";
    $params[':q1'] = "%{$searchQuery}%";
    $params[':q2'] = "%{$searchQuery}%";
}
if (in_array($statusFilter, ['active', 'inactive', 'draft'], true)) {
    $where[] = "p.status = :st";
    $params[':st'] = $statusFilter;
}
$whereSql = !empty($where) ? ("WHERE " . implode(" AND ", $where)) : "";

// Fetch products with primary thumbnail and order references count
$stmt = $pdo->prepare("
    SELECT 
        p.id,
        p.product_name,
        p.slug,
        p.regular_price,
        p.sale_price,
        p.price,
        p.status,
        p.created_at,
        p.updated_at,
        COALESCE(pi.image_path, 'assets/images/products/cover-1-front.svg') AS primary_image,
        COUNT(DISTINCT oi.id) AS order_item_count
    FROM `products` p
    LEFT JOIN `product_images` pi ON p.id = pi.product_id AND pi.is_primary = 1
    LEFT JOIN `order_items` oi ON p.id = oi.product_id
    {$whereSql}
    GROUP BY p.id
    ORDER BY p.id ASC
");
$stmt->execute($params);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Product Management — CoverCraft Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Cover Products</h1>
    <p>Manage customized mobile back cover designs, prices, and storefront availability.</p>
  </div>
  <div class="page-header-actions">
    <button type="button" class="secondary-btn" onclick="toggleBulkPriceEditor()" title="Quickly edit regular and sale prices for all products">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
      <span>Bulk Price Editor</span>
    </button>
    <a href="product-add.php" class="primary-btn">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
      <span>Add New Cover</span>
    </a>
  </div>
</div>

<!-- Collapsible Bulk Price Editor Card -->
<div id="bulkPriceCard" class="admin-card" style="display: <?= !empty($_GET['bulk']) ? 'block' : 'none' ?>; margin-bottom: 1.5rem; border: 2px solid #2563eb;">
  <div class="admin-card-header" style="background: var(--admin-border-subtle, #EFE9DB); display: flex; justify-content: space-between; align-items: center;">
    <div>
      <h2 class="admin-card-title" style="color: var(--admin-primary, #173F32); margin: 0 0 0.25rem 0;">Bulk Price Editor</h2>
      <p style="font-size: 0.8125rem; color: var(--admin-primary, #173F32); margin: 0;">Adjust Regular and Sale prices across the entire catalogue in one click. Leave Sale Price empty to sell at Regular Price.</p>
    </div>
    <button type="button" class="secondary-btn btn-sm" onclick="toggleBulkPriceEditor()">✕ Close</button>
  </div>
  <div class="admin-card-body">
    <form method="POST" action="products.php">
      <?= admin_csrf_field() ?>
      <input type="hidden" name="action" value="bulk_update_prices">
      
      <div class="admin-table-responsive">
        <table class="admin-table" style="margin-bottom: 1rem;">
          <thead>
            <tr>
              <th>Product</th>
              <th style="width: 170px;">Regular Price (₹)</th>
              <th style="width: 170px;">Sale Price (₹, Optional)</th>
              <th>Effective Selling Price</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($products as $p): ?>
              <tr>
                <td>
                  <strong><?= e($p['product_name']) ?></strong><br>
                  <code style="font-size: 0.75rem; color: var(--admin-text-muted);"><?= e($p['slug']) ?></code>
                </td>
                <td>
                  <input type="number" step="0.01" min="0.01" name="prices[<?= (int)$p['id'] ?>][regular_price]" value="<?= e((string)((float)$p['regular_price'] > 0 ? $p['regular_price'] : $p['price'])) ?>" class="form-input" style="padding: 0.35rem 0.5rem; font-size: 0.875rem;" required>
                </td>
                <td>
                  <input type="number" step="0.01" min="0" name="prices[<?= (int)$p['id'] ?>][sale_price]" value="<?= e($p['sale_price'] !== null ? (string)$p['sale_price'] : '') ?>" placeholder="No sale" class="form-input" style="padding: 0.35rem 0.5rem; font-size: 0.875rem;">
                </td>
                <td>
                  <span style="font-weight: 600; color: #16a34a; font-size: 0.9375rem;"><?= format_inr_price((float)$p['price']) ?></span>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div style="display: flex; justify-content: flex-end; gap: 0.75rem;">
        <button type="button" class="secondary-btn" onclick="toggleBulkPriceEditor()">Cancel</button>
        <button type="submit" class="primary-btn">
          <span>Save All Pricing Changes</span>
        </button>
      </div>
    </form>
  </div>
</div>
<script>
function toggleBulkPriceEditor() {
  const el = document.getElementById('bulkPriceCard');
  if (el) {
    el.style.display = (el.style.display === 'none' || el.style.display === '') ? 'block' : 'none';
  }
}
</script>

<!-- Search & Status Filter Bar -->
<div class="filter-bar" style="margin-bottom: 1.25rem;">
  <form method="GET" action="products.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: center; width: 100%;">
    <input type="text" name="q" class="form-input" placeholder="Search product name or slug..." value="<?= e($searchQuery) ?>" style="flex: 1; min-width: 200px; max-width: 360px;">
    <select name="status" class="form-input" style="width: auto; min-width: 150px;">
      <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Statuses</option>
      <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
      <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
      <option value="draft" <?= $statusFilter === 'draft' ? 'selected' : '' ?>>Draft</option>
    </select>
    <button type="submit" class="secondary-btn">Filter</button>
    <?php if ($searchQuery !== '' || $statusFilter !== 'all'): ?>
      <a href="products.php" class="secondary-btn">Clear</a>
    <?php endif; ?>
  </form>
</div>

<div class="admin-card">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Catalogue Products (<?= count($products) ?>)</h2>
  </div>

  <div class="admin-table-responsive">
    <table class="admin-table" aria-label="Products Table">
      <thead>
        <tr>
          <th style="width: 70px;">Image</th>
          <th>Product Name & Slug</th>
          <th>Price</th>
          <th>Status</th>
          <th>Orders</th>
          <th>Last Updated</th>
          <th style="text-align: right;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($products as $prod): ?>
          <tr>
            <td>
              <div style="position: relative; width: 52px; height: 52px; background: #f8fafc; border: 1px solid var(--admin-border); border-radius: 6px; padding: 2px; display: flex; align-items: center; justify-content: center;">
                <img src="../<?= e($prod['primary_image']) ?>" alt="<?= e($prod['product_name']) ?>" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                <?php if (!empty($prod['video_path']) && file_exists(ROOT_PATH . DIRECTORY_SEPARATOR . $prod['video_path'])): ?>
                  <span style="position: absolute; bottom: 2px; right: 2px; width: 16px; height: 16px; background: var(--admin-primary, #173F32); color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 8px; line-height: 1;" title="Preview Video Attached">
                    ▶
                  </span>
                <?php endif; ?>
              </div>
            </td>
            <td>
              <strong><?= e($prod['product_name']) ?></strong><br>
              <code style="font-size: 0.75rem; color: var(--admin-text-muted);"><?= e($prod['slug']) ?></code>
              <?php if (!empty($prod['video_path']) && file_exists(ROOT_PATH . DIRECTORY_SEPARATOR . $prod['video_path'])): ?>
                <span class="badge-status status-paid" style="font-size: 0.625rem; padding: 1px 5px; margin-left: 0.25rem;">VIDEO</span>
              <?php endif; ?>
            </td>
            <td>
              <?php 
                $reg = (float) $prod['regular_price'] > 0 ? (float) $prod['regular_price'] : (float) $prod['price'];
                $sale = ($prod['sale_price'] !== null && $prod['sale_price'] !== '') ? (float) $prod['sale_price'] : null;
                $hasSale = ($sale !== null && $sale > 0 && $sale < $reg);
                $pct = $hasSale ? (int) round((1 - ($sale / $reg)) * 100) : 0;
              ?>
              <?php if ($hasSale): ?>
                <div style="display: flex; flex-direction: column; gap: 3px;">
                  <div style="display: flex; align-items: baseline; gap: 0.35rem;">
                    <strong style="color: #16a34a; font-size: 0.9375rem;"><?= format_inr_price($sale) ?></strong>
                    <del style="color: #94a3b8; font-size: 0.8125rem;"><?= format_inr_price($reg) ?></del>
                  </div>
                  <span class="badge-status" style="font-size: 0.625rem; width: fit-content; padding: 1px 6px; background: #dcfce7; color: #15803d; border: 1px solid #86efac; border-radius: 4px; font-weight: 600;"><?= $pct ?>% OFF</span>
                </div>
              <?php else: ?>
                <strong style="color: #0f172a; font-size: 0.9375rem;"><?= format_inr_price($reg) ?></strong>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge-status status-<?= e($prod['status']) ?>">
                <?= strtoupper(e($prod['status'])) ?>
              </span>
            </td>
            <td>
              <?= (int) $prod['order_item_count'] ?> item<?= (int) $prod['order_item_count'] !== 1 ? 's' : '' ?>
            </td>
            <td style="color: var(--admin-text-muted); font-size: 0.8125rem;">
              <?= date('d M Y, h:i A', strtotime($prod['updated_at'])) ?>
            </td>
            <td style="text-align: right;">
              <div style="display: inline-flex; align-items: center; gap: 0.5rem;">
                <a href="../product.php?slug=<?= urlencode($prod['slug']) ?>" target="_blank" class="secondary-btn btn-sm" title="View live page on store">
                  <span>View</span>
                </a>

                <a href="product-edit.php?id=<?= (int) $prod['id'] ?>" class="secondary-btn btn-sm" style="color: var(--admin-primary, #173F32);">
                  <span>Edit</span>
                </a>

                <form method="POST" action="products.php" style="display: inline;">
                  <?= admin_csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_status">
                  <input type="hidden" name="product_id" value="<?= (int) $prod['id'] ?>">
                  <button type="submit" class="secondary-btn btn-sm" title="Toggle Active / Inactive">
                    <span><?= ($prod['status'] === 'active') ? 'Deactivate' : 'Activate' ?></span>
                  </button>
                </form>

                <?php if ((int) $prod['order_item_count'] === 0): ?>
                  <form method="POST" action="products.php" style="display: inline;">
                    <?= admin_csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="product_id" value="<?= (int) $prod['id'] ?>">
                    <button type="submit" class="secondary-btn btn-sm btn-confirm-delete" style="color: #dc2626;" data-confirm-message="Delete product '<?= e($prod['product_name']) ?>'?">
                      <span>Delete</span>
                    </button>
                  </form>
                <?php else: ?>
                  <button type="button" class="secondary-btn btn-sm" disabled style="opacity: 0.5; cursor: not-allowed;" title="Cannot delete: product is locked by past orders">
                    <span>Locked</span>
                  </button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

