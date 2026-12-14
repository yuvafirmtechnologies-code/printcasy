<?php
/**
 * CoverCraft - Admin Layout Sidebar Navigation (Phase 5)
 */

declare(strict_types=1);

$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
$adminUser = get_current_admin();

// Query live badge counts from database
$printQueueBadge = 0;
$pendingOrdersBadge = 0;

try {
    $pdo = getDB();
    $stmt = $pdo->query("SELECT COUNT(*) FROM `orders` WHERE `payment_status` = 'paid' AND `order_status` IN ('processing', 'pending')");
    $printQueueBadge = (int) $stmt->fetchColumn();

    $stmt2 = $pdo->query("SELECT COUNT(*) FROM `orders` WHERE `order_status` = 'pending'");
    $pendingOrdersBadge = (int) $stmt2->fetchColumn();
} catch (Throwable $e) {
    // Graceful fallback
}
?>
<aside class="admin-sidebar" aria-label="Admin Navigation Sidebar">
  <div class="sidebar-header">
    <a href="dashboard.php" class="sidebar-brand">
      <span>CoverCraft</span>
      <span class="sidebar-brand-badge">Admin</span>
    </a>
  </div>

  <nav class="sidebar-nav">
    <span class="nav-section-title">Core Management</span>

    <a href="dashboard.php" class="sidebar-link <?= ($currentScript === 'dashboard.php') ? 'active' : '' ?>">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
      <span>Dashboard</span>
    </a>

    <a href="print-queue.php" class="sidebar-link <?= ($currentScript === 'print-queue.php') ? 'active' : '' ?>">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
      <span>Print Queue</span>
      <?php if ($printQueueBadge > 0): ?>
        <span class="sidebar-badge badge-amber" title="<?= $printQueueBadge ?> paid orders awaiting print"><?= $printQueueBadge ?></span>
      <?php endif; ?>
    </a>

    <a href="orders.php" class="sidebar-link <?= in_array($currentScript, ['orders.php', 'order-details.php'], true) ? 'active' : '' ?>">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
      <span>Orders</span>
      <?php if ($pendingOrdersBadge > 0): ?>
        <span class="sidebar-badge badge-blue"><?= $pendingOrdersBadge ?></span>
      <?php endif; ?>
    </a>

    <span class="nav-section-title">Catalogue</span>

    <a href="products.php" class="sidebar-link <?= in_array($currentScript, ['products.php', 'product-add.php', 'product-edit.php'], true) ? 'active' : '' ?>">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
      <span>Products</span>
    </a>

    <a href="phone-brands.php" class="sidebar-link <?= ($currentScript === 'phone-brands.php') ? 'active' : '' ?>">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg>
      <span>Phone Brands</span>
    </a>

    <a href="phone-models.php" class="sidebar-link <?= ($currentScript === 'phone-models.php') ? 'active' : '' ?>">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
      <span>Phone Models</span>
    </a>

    <span class="nav-section-title">Analytics & Config</span>

    <a href="reports.php" class="sidebar-link <?= ($currentScript === 'reports.php') ? 'active' : '' ?>">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
      <span>Reports & Analytics</span>
    </a>

    <a href="settings.php" class="sidebar-link <?= ($currentScript === 'settings.php') ? 'active' : '' ?>">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
      <span>Store Settings</span>
    </a>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-admin-info">
      <div class="admin-avatar">
        <?= strtoupper(substr($adminUser['full_name'] ?? ($adminUser['username'] ?? 'A'), 0, 1)) ?>
      </div>
      <div class="admin-meta">
        <span class="admin-name"><?= e($adminUser['full_name'] ?? $adminUser['username']) ?></span>
        <span class="admin-role"><?= e($adminUser['role'] ?? 'admin') ?></span>
      </div>
    </div>
  </div>
</aside>

