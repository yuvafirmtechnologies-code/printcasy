<?php
/**
 * CoverCraft - Admin Live Overview Dashboard (Phase 5)
 *
 * Displays real-time verified business metrics and recent orders from MySQL.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_login();

$pdo = getDB();

$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');
$dateWhere = '';
$dateParams = [];
if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
    $dateWhere .= " AND DATE(created_at) >= :from_d";
    $dateParams[':from_d'] = $fromDate;
}
if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
    $dateWhere .= " AND DATE(created_at) <= :to_d";
    $dateParams[':to_d'] = $toDate;
}

$qVal = function(string $sql, array $params = []) use ($pdo) {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchColumn();
};

// 1. Fetch live metrics directly from MySQL (Never fabricated)
$totalOrders = (int) $qVal("SELECT COUNT(*) FROM `orders` WHERE 1=1 {$dateWhere}", $dateParams);
$todaysOrders = (int) $pdo->query("SELECT COUNT(*) FROM `orders` WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$totalCustomers = (int) $pdo->query("SELECT COUNT(*) FROM `customers`")->fetchColumn();
$todaysCustomers = (int) $pdo->query("SELECT COUNT(*) FROM `customers` WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$totalPaidOrders = (int) $qVal("SELECT COUNT(*) FROM `orders` WHERE `payment_status` IN ('paid', 'partially_paid') {$dateWhere}", $dateParams);
$pendingOrders = (int) $qVal("SELECT COUNT(*) FROM `orders` WHERE `order_status` = 'pending' {$dateWhere}", $dateParams);
$printingOrders = (int) $qVal("SELECT COUNT(*) FROM `orders` WHERE `payment_status` IN ('paid', 'partially_paid') AND `order_status` IN ('processing', 'pending') {$dateWhere}", $dateParams);
$dispatchedOrders = (int) $qVal("SELECT COUNT(*) FROM `orders` WHERE `order_status` = 'shipped' {$dateWhere}", $dateParams);
$deliveredOrders = (int) $qVal("SELECT COUNT(*) FROM `orders` WHERE `order_status` = 'delivered' {$dateWhere}", $dateParams);
$cancelledOrders = (int) $qVal("SELECT COUNT(*) FROM `orders` WHERE `order_status` = 'cancelled' {$dateWhere}", $dateParams);
$pendingOnlinePayments = (int) $qVal("SELECT COUNT(*) FROM `orders` WHERE `payment_status` = 'pending' {$dateWhere}", $dateParams);
$partiallyPaidOrders = (int) $qVal("SELECT COUNT(*) FROM `orders` WHERE `payment_status` = 'partially_paid' {$dateWhere}", $dateParams);
$pendingCodBalance = (float) $qVal("SELECT COALESCE(SUM(`cod_balance`), 0.00) FROM `orders` WHERE `payment_status` = 'partially_paid' AND `delivery_payment_status` = 'cod_pending' {$dateWhere}", $dateParams);
$refundedCount = (int) $qVal("SELECT COUNT(*) FROM `orders` WHERE `payment_status` = 'refunded' {$dateWhere}", $dateParams);
$verifiedRevenue = (float) $qVal("SELECT COALESCE(SUM(CASE WHEN `payment_status` = 'partially_paid' THEN `advance_paid` ELSE `total_amount` END), 0.00) FROM `orders` WHERE `payment_status` IN ('paid', 'partially_paid') {$dateWhere}", $dateParams);
$todaysSales = (float) $pdo->query("SELECT COALESCE(SUM(CASE WHEN `payment_status` = 'partially_paid' THEN `advance_paid` ELSE `total_amount` END), 0.00) FROM `orders` WHERE `payment_status` IN ('paid', 'partially_paid') AND DATE(created_at) = CURDATE()")->fetchColumn();

$totalProducts = (int) $pdo->query("SELECT COUNT(*) FROM `products` WHERE `status` = 'active'")->fetchColumn();
$inactiveProducts = (int) $pdo->query("SELECT COUNT(*) FROM `products` WHERE `status` = 'inactive'")->fetchColumn();
$outOfStockProducts = (int) $pdo->query("SELECT COUNT(*) FROM `products` WHERE `stock_status` = 'out_of_stock' OR `stock_qty` = 0")->fetchColumn();
$lowStockProducts = (int) $pdo->query("SELECT COUNT(*) FROM `products` WHERE `status` = 'active' AND (`stock_status` = 'low_stock' OR (`stock_qty` > 0 AND `stock_qty` <= `low_stock_threshold`))")->fetchColumn();

// 2. Fetch Recent 10 Orders with line items count
$recentOrdersStmt = $pdo->prepare("
    SELECT 
        o.id,
        o.order_number,
        o.customer_name,
        o.phone,
        o.total_amount,
        o.advance_paid,
        o.cod_balance,
        o.payment_option,
        o.payment_status,
        o.order_status,
        o.created_at,
        COUNT(oi.id) AS item_count
    FROM `orders` o
    LEFT JOIN `order_items` oi ON o.id = oi.order_id
    WHERE 1=1 " . str_replace('created_at', 'o.created_at', $dateWhere) . "
    GROUP BY o.id
    ORDER BY o.id DESC
    LIMIT 10
");
$recentOrdersStmt->execute($dateParams);
$recentOrders = $recentOrdersStmt->fetchAll(PDO::FETCH_ASSOC);

$recentPayments = $pdo->query("
    SELECT p.amount, p.payment_status, p.gateway_payment_id, p.created_at, o.id AS order_id, o.order_number
    FROM `payments` p
    JOIN `orders` o ON p.order_id = o.id
    ORDER BY p.id DESC
    LIMIT 6
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Dashboard — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Store Overview & Metrics</h1>
    <p>Real-time analytics and order status calculated from verified database records.</p>
  </div>
  <div class="page-header-actions">
    <a href="print-queue.php" class="admin-btn admin-btn-primary">
      <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
      <span>Open Print Queue</span>
    </a>
    <a href="product-add.php" class="admin-btn admin-btn-secondary">
      <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
      <span>Add Product</span>
    </a>
  </div>
</div>

<!-- Date Range Filter -->
<div class="filter-bar">
  <form method="GET" action="dashboard.php" class="filter-group" style="flex-wrap: wrap; width: 100%;">
    <label for="dash_from_date" class="admin-label">Date Range:</label>
    <input id="dash_from_date" type="date" name="from_date" value="<?= e($fromDate) ?>" class="filter-input">
    <span style="color: var(--admin-text-muted); font-size: 0.8125rem;">to</span>
    <input id="dash_to_date" type="date" name="to_date" value="<?= e($toDate) ?>" class="filter-input">
    <button type="submit" class="admin-btn admin-btn-secondary admin-btn-sm">Apply Filter</button>
    <?php if ($fromDate !== '' || $toDate !== ''): ?>
      <a href="dashboard.php" class="admin-btn admin-btn-secondary admin-btn-sm">Reset</a>
    <?php endif; ?>
  </form>
</div>

<!-- Live Metric Cards Grid -->
<div class="stat-cards-grid">
  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Verified Revenue</span>
      <span class="stat-value" style="color: var(--admin-success);"><?= format_inr_price($verifiedRevenue) ?></span>
      <span class="stat-subtext"><?= $totalPaidOrders ?> verified paid order<?= $totalPaidOrders !== 1 ? 's' : '' ?></span>
    </div>
    <div class="stat-icon-wrap icon-green">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Total Orders</span>
      <span class="stat-value"><?= number_format($totalOrders) ?></span>
      <span class="stat-subtext">All time customer placements</span>
    </div>
    <div class="stat-icon-wrap icon-blue">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Awaiting Print</span>
      <span class="stat-value" style="color: var(--admin-warning);"><?= number_format($printingOrders) ?></span>
      <span class="stat-subtext">Paid & ready for UV production</span>
    </div>
    <div class="stat-icon-wrap icon-amber">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Dispatched / Shipped</span>
      <span class="stat-value"><?= number_format($dispatchedOrders) ?></span>
      <span class="stat-subtext">In transit with courier</span>
    </div>
    <div class="stat-icon-wrap icon-purple">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Delivered</span>
      <span class="stat-value"><?= number_format($deliveredOrders) ?></span>
      <span class="stat-subtext">Completed fulfillment</span>
    </div>
    <div class="stat-icon-wrap icon-green">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Active / Inactive Covers</span>
      <span class="stat-value"><?= number_format($totalProducts) ?> <small style="font-size: 0.85rem; color: var(--admin-text-muted);">/ <?= $inactiveProducts ?> off</small></span>
      <span class="stat-subtext">Low stock: <?= $lowStockProducts ?> • Out: <?= $outOfStockProducts ?></span>
    </div>
    <div class="stat-icon-wrap icon-slate">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Today's Orders / Sales</span>
      <span class="stat-value"><?= number_format($todaysOrders) ?></span>
      <span class="stat-subtext">Collected today: <?= format_inr_price($todaysSales) ?></span>
    </div>
    <div class="stat-icon-wrap icon-blue">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Partial COD / Pending COD</span>
      <span class="stat-value"><?= number_format($partiallyPaidOrders) ?></span>
      <span class="stat-subtext">Pending COD: <?= format_inr_price($pendingCodBalance) ?></span>
    </div>
    <div class="stat-icon-wrap icon-amber">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Customers / Cancelled / Refunds</span>
      <span class="stat-value"><?= number_format($totalCustomers) ?> <small style="font-size: 0.85rem; color: var(--admin-text-muted);">(+<?= $todaysCustomers ?> today)</small></span>
      <span class="stat-subtext">Pending Pay: <?= $pendingOnlinePayments ?> • Cancelled: <?= $cancelledOrders ?> • Refunds: <?= $refundedCount ?></span>
    </div>
    <div class="stat-icon-wrap icon-purple">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle></svg>
    </div>
  </div>
</div>

<!-- Recent Orders Table -->
<div class="admin-card">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Recent Customer Orders</h2>
    <a href="orders.php" class="secondary-btn btn-sm">
      <span>View All Orders</span>
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
    </a>
  </div>

  <div class="admin-table-responsive">
    <table class="admin-table" aria-label="Recent Orders">
      <thead>
        <tr>
          <th>Order #</th>
          <th>Customer</th>
          <th>Items</th>
          <th>Total</th>
          <th>Payment</th>
          <th>Status</th>
          <th>Placed On</th>
          <th style="text-align: right;">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recentOrders)): ?>
          <tr>
            <td colspan="8" style="text-align: center; padding: 2rem; color: var(--admin-text-muted);">
              No customer orders recorded in the database yet.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($recentOrders as $ro): ?>
            <tr>
              <td>
                <a href="order-details.php?id=<?= (int) $ro['id'] ?>" style="font-family: monospace; font-weight: 700; color: var(--admin-primary, #173F32); text-decoration: none;">
                  <?= e($ro['order_number']) ?>
                </a>
              </td>
              <td>
                <strong><?= e($ro['customer_name']) ?></strong><br>
                <small style="color: var(--admin-text-muted);"><?= e($ro['phone']) ?></small>
              </td>
              <td><?= (int) $ro['item_count'] ?> item<?= (int) $ro['item_count'] > 1 ? 's' : '' ?></td>
              <td><strong><?= format_inr_price((float) $ro['total_amount']) ?></strong></td>
              <td>
                <span class="badge-status status-<?= e($ro['payment_status']) ?>">
                  <?= strtoupper(e($ro['payment_status'])) ?>
                </span>
              </td>
              <td>
                <span class="badge-status status-<?= e($ro['order_status']) ?>">
                  <?= strtoupper(e($ro['order_status'])) ?>
                </span>
              </td>
              <td style="color: var(--admin-text-muted); font-size: 0.8125rem;">
                <?= date('d M Y, h:i A', strtotime($ro['created_at'])) ?>
              </td>
              <td style="text-align: right;">
                <a href="order-details.php?id=<?= (int) $ro['id'] ?>" class="secondary-btn btn-sm" style="padding: 0.35rem 0.65rem; font-size: 0.8125rem;">
                  <span>Details</span>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Recent Payment Transactions -->
<div class="admin-card" style="margin-top: 1.5rem;">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Recent Payment Transactions</h2>
    <a href="payments.php" class="secondary-btn btn-sm">View All Payments</a>
  </div>
  <div class="admin-table-responsive">
    <table class="admin-table">
      <thead><tr><th>Order</th><th>Gateway Payment ID</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
      <tbody>
        <?php foreach ($recentPayments as $rp): ?>
          <tr>
            <td><a href="order-details.php?id=<?= (int) $rp['order_id'] ?>"><strong><?= e($rp['order_number']) ?></strong></a></td>
            <td><code><?= e($rp['gateway_payment_id'] ?: '-') ?></code></td>
            <td><strong><?= format_inr_price((float) $rp['amount']) ?></strong></td>
            <td><span class="badge-status status-<?= e($rp['payment_status']) ?>"><?= strtoupper(e($rp['payment_status'])) ?></span></td>
            <td style="font-size: 0.78rem; color: var(--admin-text-muted);"><?= e($rp['created_at']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

