<?php
/**
 * PRINTCASY - Admin Customer Management
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin', 'order_manager', 'customer_support']);

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: customers.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $cid = (int) ($_POST['customer_id'] ?? 0);
    if ($action === 'toggle_customer' && $cid > 0) {
        $cur = $pdo->prepare("SELECT status, full_name FROM `customers` WHERE id = ?");
        $cur->execute([$cid]);
        $row = $cur->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $next = ($row['status'] ?? 'active') === 'active' ? 'disabled' : 'active';
            $pdo->prepare("UPDATE `customers` SET status = ? WHERE id = ?")->execute([$next, $cid]);
            log_admin_audit('customer_status_changed', 'customer', (string) $cid, "{$row['full_name']} -> {$next}");
            set_admin_flash('success', "Customer '{$row['full_name']}' is now {$next}.");
        }
        header('Location: customers.php');
        exit;
    }
}

$q = trim($_GET['q'] ?? '');
$where = '';
$params = [];
if ($q !== '') {
    $where = "WHERE (c.full_name LIKE :q1 OR c.phone LIKE :q2 OR c.email LIKE :q3)";
    $params = [':q1' => "%{$q}%", ':q2' => "%{$q}%", ':q3' => "%{$q}%"];
}

$stmt = $pdo->prepare("
    SELECT c.id, c.full_name, c.email, c.phone, c.status, c.created_at,
           COUNT(o.id) AS order_count,
           COALESCE(SUM(o.total_amount), 0) AS total_spent,
           MAX(o.created_at) AS last_order_at
    FROM `customers` c
    LEFT JOIN `orders` o ON o.customer_id = c.id
    {$where}
    GROUP BY c.id
    ORDER BY c.id DESC
    LIMIT 100
");
$stmt->execute($params);
$registered = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Also aggregate guest customers from orders
$guestOrders = $pdo->query("
    SELECT customer_name, phone, email, COUNT(id) AS order_count, COALESCE(SUM(total_amount), 0) AS total_spent, MAX(created_at) AS last_order_at
    FROM `orders`
    WHERE `customer_id` IS NULL
    GROUP BY phone, customer_name, email
    ORDER BY last_order_at DESC
    LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Customers — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Customer Management</h1>
    <p>View registered accounts, guest buyers, order counts, and account status.</p>
  </div>
</div>

<div class="filter-bar" style="margin-bottom: 1.25rem;">
  <form method="GET" action="customers.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
    <input type="text" name="q" class="form-input" placeholder="Search registered customers..." value="<?= e($q) ?>" style="min-width: 240px;">
    <button type="submit" class="admin-btn admin-btn-secondary admin-btn-sm">Search</button>
    <?php if ($q !== ''): ?><a href="customers.php" class="admin-btn admin-btn-secondary admin-btn-sm">Clear</a><?php endif; ?>
  </form>
</div>

<div class="admin-card" style="margin-bottom: 1.5rem;">
  <div class="admin-card-header"><h2 class="admin-card-title">Registered Customers (<?= count($registered) ?>)</h2></div>
  <div class="admin-table-responsive">
    <table class="admin-table">
      <thead><tr><th>ID</th><th>Name</th><th>Phone / Email</th><th>Orders</th><th>Total Purchased</th><th>Status</th><th style="text-align: right;">Action</th></tr></thead>
      <tbody>
        <?php if (empty($registered)): ?>
          <tr><td colspan="7" style="text-align: center; padding: 1.5rem; color: var(--admin-text-muted);">No registered customer accounts yet.</td></tr>
        <?php else: ?>
          <?php foreach ($registered as $c): ?>
            <tr>
              <td>#<?= (int) $c['id'] ?></td>
              <td><strong><?= e($c['full_name']) ?></strong></td>
              <td style="font-size: 0.8rem;"><?= e($c['phone'] ?: '-') ?><br><?= e($c['email']) ?></td>
              <td><?= (int) $c['order_count'] ?></td>
              <td><strong><?= format_inr_price((float) $c['total_spent']) ?></strong></td>
              <td><span class="badge-status status-<?= ($c['status'] ?? 'active') === 'active' ? 'active' : 'inactive' ?>"><?= strtoupper(e($c['status'] ?? 'active')) ?></span></td>
              <td style="text-align: right;">
                <form method="POST" action="customers.php" style="display: inline;">
                  <?= admin_csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_customer">
                  <input type="hidden" name="customer_id" value="<?= (int) $c['id'] ?>">
                  <button type="submit" class="admin-btn admin-btn-secondary admin-btn-sm"><?= ($c['status'] ?? 'active') === 'active' ? 'Disable' : 'Enable' ?></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="admin-card">
  <div class="admin-card-header"><h2 class="admin-card-title">Guest Buyers (From Orders: <?= count($guestOrders) ?>)</h2></div>
  <div class="admin-table-responsive">
    <table class="admin-table">
      <thead><tr><th>Name</th><th>Phone</th><th>Email</th><th>Orders</th><th>Total</th><th>Last Order</th></tr></thead>
      <tbody>
        <?php foreach ($guestOrders as $g): ?>
          <tr>
            <td><strong><?= e($g['customer_name']) ?></strong></td>
            <td><?= e($g['phone']) ?></td>
            <td><?= e($g['email'] ?: '-') ?></td>
            <td><?= (int) $g['order_count'] ?></td>
            <td><strong><?= format_inr_price((float) $g['total_spent']) ?></strong></td>
            <td style="font-size: 0.8rem; color: var(--admin-text-muted);"><?= e($g['last_order_at']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
