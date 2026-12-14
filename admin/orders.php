<?php
/**
 * CoverCraft - Admin Order Management (Phase 5)
 *
 * Full-featured orders list with search, status filters, date range, pagination, and CSV export.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_login();

$pdo = getDB();

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $search = trim($_GET['q'] ?? '');
    $payStatus = trim($_GET['payment_status'] ?? '');
    $ordStatus = trim($_GET['order_status'] ?? '');
    $fromDate = trim($_GET['from_date'] ?? '');
    $toDate = trim($_GET['to_date'] ?? '');

    $where = [];
    $params = [];

    if ($search !== '') {
        $where[] = "(o.order_number LIKE :q OR o.customer_name LIKE :q OR o.email LIKE :q OR o.phone LIKE :q)";
        $params[':q'] = "%{$search}%";
    }
    if ($payStatus !== '' && $payStatus !== 'all') {
        $where[] = "o.payment_status = :pstatus";
        $params[':pstatus'] = $payStatus;
    }
    if ($ordStatus !== '' && $ordStatus !== 'all') {
        $where[] = "o.order_status = :ostatus";
        $params[':ostatus'] = $ordStatus;
    }
    if ($fromDate !== '') {
        $where[] = "DATE(o.created_at) >= :from";
        $params[':from'] = $fromDate;
    }
    if ($toDate !== '') {
        $where[] = "DATE(o.created_at) <= :to";
        $params[':to'] = $toDate;
    }

    $whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

    $exportStmt = $pdo->prepare("
        SELECT 
            o.order_number,
            o.customer_name,
            o.email,
            o.phone,
            o.subtotal,
            o.shipping_charge,
            o.total_amount,
            o.payment_status,
            o.order_status,
            o.courier_name,
            o.tracking_number,
            o.created_at
        FROM `orders` o
        {$whereSql}
        ORDER BY o.id DESC
    ");
    $exportStmt->execute($params);
    $rows = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="covercraft_orders_' . date('Ymd_His') . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Order Number', 'Customer Name', 'Email', 'Phone',
        'Subtotal (INR)', 'Shipping (INR)', 'Total Amount (INR)',
        'Payment Status', 'Order Status', 'Courier', 'Tracking Number', 'Placed At'
    ]);

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['order_number'], $r['customer_name'], $r['email'], $r['phone'],
            $r['subtotal'], $r['shipping_charge'], $r['total_amount'],
            $r['payment_status'], $r['order_status'],
            $r['courier_name'] ?? 'N/A', $r['tracking_number'] ?? 'N/A',
            $r['created_at']
        ]);
    }
    fclose($out);
    exit;
}

// Filter parameters
$search = trim($_GET['q'] ?? '');
$payStatus = trim($_GET['payment_status'] ?? 'all');
$ordStatus = trim($_GET['order_status'] ?? 'all');
$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(o.order_number LIKE :q OR o.customer_name LIKE :q OR o.email LIKE :q OR o.phone LIKE :q)";
    $params[':q'] = "%{$search}%";
}
if ($payStatus !== '' && $payStatus !== 'all') {
    $where[] = "o.payment_status = :pstatus";
    $params[':pstatus'] = $payStatus;
}
if ($ordStatus !== '' && $ordStatus !== 'all') {
    $where[] = "o.order_status = :ostatus";
    $params[':ostatus'] = $ordStatus;
}
if ($fromDate !== '') {
    $where[] = "DATE(o.created_at) >= :from";
    $params[':from'] = $fromDate;
}
if ($toDate !== '') {
    $where[] = "DATE(o.created_at) <= :to";
    $params[':to'] = $toDate;
}

$whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

// Count Total Filtered Rows
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM `orders` o {$whereSql}");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();

// Pagination
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Fetch Paginated Orders
$queryStmt = $pdo->prepare("
    SELECT 
        o.id,
        o.order_number,
        o.customer_name,
        o.email,
        o.phone,
        o.total_amount,
        o.payment_status,
        o.order_status,
        o.created_at,
        COUNT(oi.id) AS item_count
    FROM `orders` o
    LEFT JOIN `order_items` oi ON o.id = oi.order_id
    {$whereSql}
    GROUP BY o.id
    ORDER BY o.id DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$queryStmt->execute($params);
$orders = $queryStmt->fetchAll(PDO::FETCH_ASSOC);

// Build query string for pagination links
$filterParams = $_GET;
unset($filterParams['page'], $filterParams['export']);
$queryString = http_build_query($filterParams);
$pageUrlPrefix = "orders.php?" . ($queryString ? $queryString . '&' : '') . "page=";

$pageTitle = 'Orders Management — CoverCraft Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Customer Orders</h1>
    <p>Search, inspect, and fulfill customized phone cover orders.</p>
  </div>
  <div class="page-header-actions">
    <a href="orders.php?export=csv<?= $queryString ? '&' . e($queryString) : '' ?>" class="secondary-btn">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
      <span>Export CSV</span>
    </a>
  </div>
</div>

<!-- Search & Multi-Filter Bar -->
<div class="filter-bar">
  <form method="GET" action="orders.php" style="display: flex; gap: 0.75rem; align-items: center; flex-wrap: wrap; width: 100%;">
    <input type="text" name="q" class="form-input" placeholder="Search order #, customer, phone, email..." value="<?= e($search) ?>" style="flex: 1; min-width: 220px;">

    <div class="filter-group">
      <label for="payment_status" style="font-size: 0.75rem; font-weight: 700; color: var(--admin-text-muted);">Payment:</label>
      <select id="payment_status" name="payment_status" class="filter-select">
        <option value="all" <?= ($payStatus === 'all') ? 'selected' : '' ?>>All Payments</option>
        <option value="paid" <?= ($payStatus === 'paid') ? 'selected' : '' ?>>Paid</option>
        <option value="pending" <?= ($payStatus === 'pending') ? 'selected' : '' ?>>Pending</option>
        <option value="failed" <?= ($payStatus === 'failed') ? 'selected' : '' ?>>Failed</option>
        <option value="refunded" <?= ($payStatus === 'refunded') ? 'selected' : '' ?>>Refunded</option>
      </select>
    </div>

    <div class="filter-group">
      <label for="order_status" style="font-size: 0.75rem; font-weight: 700; color: var(--admin-text-muted);">Status:</label>
      <select id="order_status" name="order_status" class="filter-select">
        <option value="all" <?= ($ordStatus === 'all') ? 'selected' : '' ?>>All Statuses</option>
        <option value="pending" <?= ($ordStatus === 'pending') ? 'selected' : '' ?>>Pending</option>
        <option value="processing" <?= ($ordStatus === 'processing') ? 'selected' : '' ?>>Processing / In Print</option>
        <option value="printed" <?= ($ordStatus === 'printed') ? 'selected' : '' ?>>Printed (QC)</option>
        <option value="shipped" <?= ($ordStatus === 'shipped') ? 'selected' : '' ?>>Dispatched</option>
        <option value="delivered" <?= ($ordStatus === 'delivered') ? 'selected' : '' ?>>Delivered</option>
        <option value="cancelled" <?= ($ordStatus === 'cancelled') ? 'selected' : '' ?>>Cancelled</option>
      </select>
    </div>

    <div class="filter-group">
      <label for="from_date" style="font-size: 0.75rem; font-weight: 700; color: var(--admin-text-muted);">From:</label>
      <input type="date" id="from_date" name="from_date" class="filter-input" value="<?= e($fromDate) ?>">
    </div>

    <div class="filter-group">
      <label for="to_date" style="font-size: 0.75rem; font-weight: 700; color: var(--admin-text-muted);">To:</label>
      <input type="date" id="to_date" name="to_date" class="filter-input" value="<?= e($toDate) ?>">
    </div>

    <button type="submit" class="primary-btn btn-sm" style="padding: 0.5rem 0.85rem;">Apply</button>
    <?php if ($search !== '' || $payStatus !== 'all' || $ordStatus !== 'all' || $fromDate !== '' || $toDate !== ''): ?>
      <a href="orders.php" class="secondary-btn btn-sm" style="padding: 0.5rem 0.85rem;">Reset</a>
    <?php endif; ?>
  </form>
</div>

<!-- Orders Table -->
<div class="admin-card">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Orders List (<?= number_format($totalRows) ?> found)</h2>
    <span style="font-size: 0.75rem; color: var(--admin-text-muted);">
      Showing <?= $totalRows > 0 ? ($offset + 1) : 0 ?>–<?= min($offset + $perPage, $totalRows) ?> of <?= $totalRows ?>
    </span>
  </div>

  <div class="admin-table-responsive">
    <table class="admin-table" aria-label="Customer Orders">
      <thead>
        <tr>
          <th>Order #</th>
          <th>Customer Details</th>
          <th>Items</th>
          <th>Total</th>
          <th>Payment</th>
          <th>Order Status</th>
          <th>Date Placed</th>
          <th style="text-align: right;">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($orders)): ?>
          <tr>
            <td colspan="8" style="text-align: center; padding: 2.5rem; color: var(--admin-text-muted);">
              No customer orders match the applied filters.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($orders as $ord): ?>
            <tr>
              <td>
                <a href="order-details.php?id=<?= (int) $ord['id'] ?>" style="font-family: monospace; font-weight: 700; color: var(--admin-primary, #173F32); text-decoration: none;">
                  <?= e($ord['order_number']) ?>
                </a>
              </td>
              <td>
                <strong><?= e($ord['customer_name']) ?></strong><br>
                <small style="color: var(--admin-text-muted);"><?= e($ord['phone']) ?> • <?= e($ord['email']) ?></small>
              </td>
              <td><?= (int) $ord['item_count'] ?> item<?= (int) $ord['item_count'] !== 1 ? 's' : '' ?></td>
              <td><strong><?= format_inr_price((float) $ord['total_amount']) ?></strong></td>
              <td>
                <span class="badge-status status-<?= e($ord['payment_status']) ?>">
                  <?= strtoupper(e($ord['payment_status'])) ?>
                </span>
              </td>
              <td>
                <span class="badge-status status-<?= e($ord['order_status']) ?>">
                  <?= strtoupper(e($ord['order_status'])) ?>
                </span>
              </td>
              <td style="color: var(--admin-text-muted); font-size: 0.8125rem;">
                <?= date('d M Y, h:i A', strtotime($ord['created_at'])) ?>
              </td>
              <td style="text-align: right;">
                <a href="order-details.php?id=<?= (int) $ord['id'] ?>" class="secondary-btn btn-sm" style="color: var(--admin-primary, #173F32); padding: 0.35rem 0.65rem;">
                  <span>Manage</span>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination Controls -->
  <?php if ($totalPages > 1): ?>
    <div style="display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.5rem; border-top: 1px solid var(--admin-border);">
      <span style="font-size: 0.8125rem; color: var(--admin-text-muted);">
        Page <?= $page ?> of <?= $totalPages ?>
      </span>
      <div style="display: flex; gap: 0.5rem;">
        <?php if ($page > 1): ?>
          <a href="<?= e($pageUrlPrefix . ($page - 1)) ?>" class="secondary-btn btn-sm">&laquo; Previous</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a href="<?= e($pageUrlPrefix . ($page + 1)) ?>" class="secondary-btn btn-sm">Next &raquo;</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

