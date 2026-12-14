<?php
/**
 * CoverCraft - Admin Sales & Financial Reports (Phase 5)
 *
 * Real-time daily, monthly, product-wise sales, and status analytics with CSV export.
 * Verified revenue is strictly calculated from orders with payment_status = 'paid'.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_login();

$pdo = getDB();

$reportType = $_GET['type'] ?? 'daily';

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="covercraft_' . $reportType . '_report_' . date('Ymd_His') . '.csv"');

    $out = fopen('php://output', 'w');

    if ($reportType === 'monthly') {
        fputcsv($out, ['Month', 'Total Orders', 'Verified Paid Orders', 'Verified Revenue (INR)']);
        $stmt = $pdo->query("
            SELECT 
                DATE_FORMAT(created_at, '%Y-%m') AS sale_month,
                COUNT(*) AS total_orders,
                SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) AS paid_orders,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END), 0) AS revenue
            FROM `orders`
            GROUP BY DATE_FORMAT(created_at, '%Y-%m')
            ORDER BY sale_month DESC
        ");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            fputcsv($out, [$r['sale_month'], $r['total_orders'], $r['paid_orders'], $r['revenue']]);
        }
    } elseif ($reportType === 'products') {
        fputcsv($out, ['Product Name', 'Total Line Items', 'Paid Units Sold', 'Verified Revenue (INR)']);
        $stmt = $pdo->query("
            SELECT 
                oi.product_name_snapshot,
                COUNT(oi.id) AS total_units_ordered,
                SUM(CASE WHEN o.payment_status = 'paid' THEN oi.quantity ELSE 0 END) AS paid_units_sold,
                COALESCE(SUM(CASE WHEN o.payment_status = 'paid' THEN oi.unit_price * oi.quantity ELSE 0 END), 0) AS total_revenue
            FROM `order_items` oi
            JOIN `orders` o ON oi.order_id = o.id
            GROUP BY oi.product_name_snapshot
            ORDER BY total_revenue DESC
        ");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            fputcsv($out, [$r['product_name_snapshot'], $r['total_units_ordered'], $r['paid_units_sold'], $r['total_revenue']]);
        }
    } else {
        // Daily Report Default
        fputcsv($out, ['Date', 'Total Orders Placed', 'Paid Orders', 'Verified Revenue (INR)']);
        $stmt = $pdo->query("
            SELECT 
                DATE(created_at) AS sale_date,
                COUNT(*) AS total_orders,
                SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) AS paid_orders,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END), 0) AS revenue
            FROM `orders`
            GROUP BY DATE(created_at)
            ORDER BY sale_date DESC
        ");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            fputcsv($out, [$r['sale_date'], $r['total_orders'], $r['paid_orders'], $r['revenue']]);
        }
    }

    fclose($out);
    exit;
}

// Total Verified Revenue & Total Paid Orders All-time
$verifiedRevenue = (float) $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM `orders` WHERE payment_status = 'paid'")->fetchColumn();
$paidOrdersCount = (int) $pdo->query("SELECT COUNT(*) FROM `orders` WHERE payment_status = 'paid'")->fetchColumn();

// Daily Report Data
$dailyStmt = $pdo->query("
    SELECT 
        DATE(created_at) AS sale_date,
        COUNT(*) AS total_orders,
        SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) AS paid_orders,
        COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END), 0) AS revenue
    FROM `orders`
    GROUP BY DATE(created_at)
    ORDER BY sale_date DESC
    LIMIT 30
");
$dailyRows = $dailyStmt->fetchAll(PDO::FETCH_ASSOC);

// Monthly Report Data
$monthlyStmt = $pdo->query("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') AS sale_month,
        COUNT(*) AS total_orders,
        SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) AS paid_orders,
        COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END), 0) AS revenue
    FROM `orders`
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY sale_month DESC
");
$monthlyRows = $monthlyStmt->fetchAll(PDO::FETCH_ASSOC);

// Product Sales Data
$productStmt = $pdo->query("
    SELECT 
        oi.product_name_snapshot,
        COUNT(oi.id) AS total_units_ordered,
        SUM(CASE WHEN o.payment_status = 'paid' THEN oi.quantity ELSE 0 END) AS paid_units_sold,
        COALESCE(SUM(CASE WHEN o.payment_status = 'paid' THEN oi.unit_price * oi.quantity ELSE 0 END), 0) AS total_revenue
    FROM `order_items` oi
    JOIN `orders` o ON oi.order_id = o.id
    GROUP BY oi.product_name_snapshot
    ORDER BY total_revenue DESC
");
$productRows = $productStmt->fetchAll(PDO::FETCH_ASSOC);

// Order Status Distribution
$statusStmt = $pdo->query("SELECT order_status, COUNT(*) AS count FROM `orders` GROUP BY order_status");
$statusDistribution = $statusStmt->fetchAll(PDO::FETCH_ASSOC);

// Payment Status Distribution
$payStmt = $pdo->query("SELECT payment_status, COUNT(*) AS count, COALESCE(SUM(total_amount), 0) AS amount FROM `orders` GROUP BY payment_status");
$payDistribution = $payStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Reports & Sales Analytics — CoverCraft Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Sales Analytics & Audit Reports</h1>
    <p>Financial breakdowns computed strictly from verified database transactions.</p>
  </div>
  <div class="page-header-actions">
    <a href="reports.php?export=csv&type=<?= urlencode($reportType) ?>" class="secondary-btn">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
      <span>Export Current Table (CSV)</span>
    </a>
  </div>
</div>

<!-- Top Summary Cards -->
<div class="stat-cards-grid">
  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Total Verified Revenue</span>
      <span class="stat-value" style="color: #16a34a;"><?= format_inr_price($verifiedRevenue) ?></span>
      <span class="stat-subtext">From <?= $paidOrdersCount ?> successful payments</span>
    </div>
    <div class="stat-icon-wrap icon-green">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
    </div>
  </div>

  <div class="stat-card">
    <div class="stat-content">
      <span class="stat-label">Paid Orders Completed</span>
      <span class="stat-value"><?= number_format($paidOrdersCount) ?></span>
      <span class="stat-subtext">Razorpay verified transactions</span>
    </div>
    <div class="stat-icon-wrap icon-blue">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
    </div>
  </div>
</div>

<!-- Report Navigation Tabs -->
<div style="display: flex; gap: 0.5rem; border-bottom: 2px solid var(--admin-border); margin-bottom: 1.5rem;">
  <a href="reports.php?type=daily" class="sidebar-link <?= ($reportType === 'daily') ? 'active' : '' ?>" style="border-radius: 6px 6px 0 0; background: <?= ($reportType === 'daily') ? '#0f172a' : '#ffffff' ?>; color: <?= ($reportType === 'daily') ? '#ffffff' : '#475569' ?>; border: 1px solid var(--admin-border); border-bottom: none;">
    <span>Daily Sales Report</span>
  </a>
  <a href="reports.php?type=monthly" class="sidebar-link <?= ($reportType === 'monthly') ? 'active' : '' ?>" style="border-radius: 6px 6px 0 0; background: <?= ($reportType === 'monthly') ? '#0f172a' : '#ffffff' ?>; color: <?= ($reportType === 'monthly') ? '#ffffff' : '#475569' ?>; border: 1px solid var(--admin-border); border-bottom: none;">
    <span>Monthly Sales Report</span>
  </a>
  <a href="reports.php?type=products" class="sidebar-link <?= ($reportType === 'products') ? 'active' : '' ?>" style="border-radius: 6px 6px 0 0; background: <?= ($reportType === 'products') ? '#0f172a' : '#ffffff' ?>; color: <?= ($reportType === 'products') ? '#ffffff' : '#475569' ?>; border: 1px solid var(--admin-border); border-bottom: none;">
    <span>Product-Wise Sales</span>
  </a>
</div>

<!-- Active Table Content -->
<?php if ($reportType === 'monthly'): ?>
  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">Monthly Revenue & Orders Breakdown</h2>
    </div>
    <div class="admin-table-responsive">
      <table class="admin-table" aria-label="Monthly Sales">
        <thead>
          <tr>
            <th>Month</th>
            <th>Total Orders</th>
            <th>Paid Orders</th>
            <th style="text-align: right;">Verified Revenue (INR)</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($monthlyRows as $mr): ?>
            <tr>
              <td><strong><?= date('F Y', strtotime($mr['sale_month'] . '-01')) ?></strong></td>
              <td><?= (int) $mr['total_orders'] ?></td>
              <td><span class="badge-status status-paid"><?= (int) $mr['paid_orders'] ?> PAID</span></td>
              <td style="text-align: right;"><strong style="color: #16a34a;"><?= format_inr_price((float) $mr['revenue']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

<?php elseif ($reportType === 'products'): ?>
  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">Product-Wise Performance & Units Sold</h2>
    </div>
    <div class="admin-table-responsive">
      <table class="admin-table" aria-label="Product Performance">
        <thead>
          <tr>
            <th>Product Name</th>
            <th>Total Ordered</th>
            <th>Paid Units Delivered / In Print</th>
            <th style="text-align: right;">Total Generated Revenue</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($productRows as $pr): ?>
            <tr>
              <td><strong><?= e($pr['product_name_snapshot']) ?></strong></td>
              <td><?= (int) $pr['total_units_ordered'] ?> item(s)</td>
              <td><span class="badge-status status-paid"><?= (int) $pr['paid_units_sold'] ?> unit(s)</span></td>
              <td style="text-align: right;"><strong style="color: #16a34a;"><?= format_inr_price((float) $pr['total_revenue']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

<?php else: ?>
  <!-- Daily Report Default -->
  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">Daily Sales Performance (Last 30 Days)</h2>
    </div>
    <div class="admin-table-responsive">
      <table class="admin-table" aria-label="Daily Sales">
        <thead>
          <tr>
            <th>Date</th>
            <th>Total Orders</th>
            <th>Paid Orders</th>
            <th style="text-align: right;">Verified Revenue (INR)</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($dailyRows)): ?>
            <tr><td colspan="4" style="text-align: center; padding: 2rem;">No sales records found.</td></tr>
          <?php else: ?>
            <?php foreach ($dailyRows as $dr): ?>
              <tr>
                <td><strong><?= date('d M Y (D)', strtotime($dr['sale_date'])) ?></strong></td>
                <td><?= (int) $dr['total_orders'] ?></td>
                <td><span class="badge-status status-paid"><?= (int) $dr['paid_orders'] ?> PAID</span></td>
                <td style="text-align: right;"><strong style="color: #16a34a;"><?= format_inr_price((float) $dr['revenue']) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<!-- Distribution Breakdowns Grid -->
<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-top: 1.5rem;">
  <!-- Order Status Breakdown -->
  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">Order Status Distribution</h2>
    </div>
    <div class="admin-card-body" style="padding: 0;">
      <table class="admin-table">
        <thead>
          <tr><th>Status</th><th style="text-align: right;">Count</th></tr>
        </thead>
        <tbody>
          <?php foreach ($statusDistribution as $sd): ?>
            <tr>
              <td><span class="badge-status status-<?= e($sd['order_status']) ?>"><?= strtoupper(e($sd['order_status'])) ?></span></td>
              <td style="text-align: right; font-weight: 700;"><?= (int) $sd['count'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Payment Status Breakdown -->
  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">Payment Status Breakdown</h2>
    </div>
    <div class="admin-card-body" style="padding: 0;">
      <table class="admin-table">
        <thead>
          <tr><th>Payment Status</th><th>Count</th><th style="text-align: right;">Total Amount</th></tr>
        </thead>
        <tbody>
          <?php foreach ($payDistribution as $pd): ?>
            <tr>
              <td><span class="badge-status status-<?= e($pd['payment_status']) ?>"><?= strtoupper(e($pd['payment_status'])) ?></span></td>
              <td><?= (int) $pd['count'] ?></td>
              <td style="text-align: right; font-weight: 700;"><?= format_inr_price((float) $pd['amount']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

