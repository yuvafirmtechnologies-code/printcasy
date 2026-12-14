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

// 1. Fetch live metrics directly from MySQL (Never fabricated)
$totalOrders = (int) $pdo->query("SELECT COUNT(*) FROM `orders`")->fetchColumn();
$totalPaidOrders = (int) $pdo->query("SELECT COUNT(*) FROM `orders` WHERE `payment_status` = 'paid'")->fetchColumn();
$pendingOrders = (int) $pdo->query("SELECT COUNT(*) FROM `orders` WHERE `order_status` = 'pending'")->fetchColumn();
$printingOrders = (int) $pdo->query("SELECT COUNT(*) FROM `orders` WHERE `payment_status` = 'paid' AND `order_status` IN ('processing', 'pending')")->fetchColumn();
$dispatchedOrders = (int) $pdo->query("SELECT COUNT(*) FROM `orders` WHERE `order_status` = 'shipped'")->fetchColumn();
$deliveredOrders = (int) $pdo->query("SELECT COUNT(*) FROM `orders` WHERE `order_status` = 'delivered'")->fetchColumn();
$verifiedRevenue = (float) $pdo->query("SELECT COALESCE(SUM(`total_amount`), 0.00) FROM `orders` WHERE `payment_status` = 'paid'")->fetchColumn();
$totalProducts = (int) $pdo->query("SELECT COUNT(*) FROM `products` WHERE `status` = 'active'")->fetchColumn();

// 2. Fetch Recent 10 Orders with line items count
$recentOrdersStmt = $pdo->query("
    SELECT 
        o.id,
        o.order_number,
        o.customer_name,
        o.phone,
        o.total_amount,
        o.payment_status,
        o.order_status,
        o.created_at,
        COUNT(oi.id) AS item_count
    FROM `orders` o
    LEFT JOIN `order_items` oi ON o.id = oi.order_id
    GROUP BY o.id
    ORDER BY o.id DESC
    LIMIT 10
");
$recentOrders = $recentOrdersStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Dashboard — CoverCraft Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Store Overview & Metrics</h1>
    <p>Real-time analytics and order status calculated from verified database records.</p>
  </div>
  <div class="page-header-actions">
    <a href="print-queue.php" class="primary-btn">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
      <span>Open Print Queue</span>
    </a>
    <a href="product-add.php" class="secondary-btn">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
      <span>Add Product</span>
    </a>
  </div>
</div>

<!-- Live Metric Cards Grid -->
<div class="stat-cards-grid">
  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Verified Revenue</span>
      <span class="stat-value" style="color: #16a34a;"><?= format_inr_price($verifiedRevenue) ?></span>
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
      <span class="stat-value" style="color: #d97706;"><?= number_format($printingOrders) ?></span>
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
      <span class="stat-label">Active Covers</span>
      <span class="stat-value"><?= number_format($totalProducts) ?></span>
      <span class="stat-subtext">Live on storefront</span>
    </div>
    <div class="stat-icon-wrap icon-slate">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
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

<?php require_once __DIR__ . '/includes/footer.php'; ?>

