<?php
/**
 * PRINTCASY - Customer Account & My Orders Page
 *
 * View order history, real-time shipment status, and customer account details.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();

$customer = get_logged_in_customer();

if (!$customer) {
    header('Location: login.php?redirect=my-orders.php');
    exit;
}

$orders = get_customer_orders((int) $customer['id'], $customer['email'], $customer['phone']);

$pageTitle = 'My Orders — PRINTCASY';
$pageDescription = 'View your recent mobile back cover orders, payment confirmations, and live shipment tracking.';

include __DIR__ . '/includes/header.php';
?>

  <main class="site-main" style="padding: 2rem 0 3rem; background: var(--bg-body, #F7F3E8); min-height: 70vh;">
    <div class="site-container">

      <!-- Breadcrumbs -->
      <nav class="breadcrumb-nav" aria-label="Breadcrumb">
        <ol class="breadcrumb-list">
          <li class="breadcrumb-item"><a href="index.php">Home</a></li>
          <li class="breadcrumb-separator">/</li>
          <li class="breadcrumb-item active" aria-current="page">My Orders</li>
        </ol>
      </nav>

      <!-- Account Header Banner -->
      <div style="background: #ffffff; border: 1.5px solid var(--border-light, #D9CDB5); border-radius: 16px; padding: 1.5rem 2rem; margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; box-shadow: 0 4px 6px -1px rgba(23, 63, 50, 0.04);">
        <div>
          <h1 style="font-size: 1.75rem; font-weight: 800; color: var(--color-forest-green, #173F32); margin: 0 0 0.25rem;">
            Hello, <?= e($customer['full_name']) ?>!
          </h1>
          <p style="margin: 0; color: var(--text-muted, #4A6357); font-size: 0.95rem;">
            <?= e($customer['email']) ?> <?= !empty($customer['phone']) ? '• ' . e($customer['phone']) : '' ?>
          </p>
        </div>
        <div style="display: flex; gap: 0.75rem;">
          <a href="logout.php" class="secondary-btn" style="padding: 0.5rem 1rem; font-size: 0.88rem;">
            <span>Sign Out</span>
          </a>
        </div>
      </div>

      <!-- Flash Messages -->
      <?php if (!empty($_SESSION['flash_success'])): ?>
        <div class="flash-alert flash-success" role="alert" style="margin-bottom: 1.5rem;">
          <span class="flash-icon" aria-hidden="true">✓</span>
          <div class="flash-text"><?= e($_SESSION['flash_success']) ?></div>
        </div>
        <?php unset($_SESSION['flash_success']); ?>
      <?php endif; ?>

      <!-- Orders Section -->
      <div style="background: #ffffff; border: 1.5px solid var(--border-light, #D9CDB5); border-radius: 16px; padding: 1.75rem; box-shadow: 0 4px 6px -1px rgba(23, 63, 50, 0.04);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem; flex-wrap: wrap; gap: 0.5rem;">
          <h2 style="font-size: 1.25rem; font-weight: 700; color: var(--color-forest-green, #173F32); margin: 0;">Order History</h2>
          <span style="font-size: 0.88rem; color: #64748b;">Total: <strong><?= count($orders) ?></strong> order(s)</span>
        </div>

        <?php if (empty($orders)): ?>
          <div style="text-align: center; padding: 3rem 1.5rem; color: #64748b;">
            <div style="font-size: 3rem; margin-bottom: 1rem;">📦</div>
            <h3 style="font-size: 1.2rem; font-weight: 700; color: #1e293b; margin-bottom: 0.5rem;">No orders placed yet</h3>
            <p style="margin-bottom: 1.5rem; max-width: 420px; margin-left: auto; margin-right: auto;">
              Explore our wide range of designer phone cases or upload your custom photo to create a personalized back cover.
            </p>
            <div style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap;">
              <a href="brands.php?flow=printed" class="primary-btn"><span>🎨 Browse Printed Covers</span></a>
              <a href="customize.php" class="secondary-btn"><span>✨ Customize Cover</span></a>
            </div>
          </div>
        <?php else: ?>
          <div style="overflow-x: auto;">
            <table class="my-orders-table">
              <thead>
                <tr>
                  <th>Order Reference</th>
                  <th>Date</th>
                  <th>Items</th>
                  <th>Total Amount</th>
                  <th>Payment</th>
                  <th>Delivery Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($orders as $ord): ?>
                  <tr>
                    <td>
                      <strong style="color: var(--color-forest-green, #173F32); font-family: monospace; font-size: 0.95rem;">
                        <?= e($ord['order_number']) ?>
                      </strong>
                    </td>
                    <td style="color: #64748b; font-size: 0.85rem;">
                      <?= e($ord['formatted_date']) ?>
                    </td>
                    <td>
                      <span style="font-weight: 600;"><?= (int) $ord['item_count'] ?> item(s)</span>
                    </td>
                    <td>
                      <strong style="color: var(--color-dark-green, #102D24); font-size: 1rem;"><?= e($ord['formatted_total']) ?></strong>
                    </td>
                    <td>
                      <?php if ($ord['payment_status'] === 'paid'): ?>
                        <span class="status-badge status-paid">✓ Paid</span>
                      <?php elseif ($ord['payment_status'] === 'failed'): ?>
                        <span class="status-badge" style="background: #fee2e2; color: #b91c1c;">✕ Failed</span>
                      <?php else: ?>
                        <span class="status-badge status-pending">Pending</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php 
                        $statusClass = match($ord['order_status']) {
                            'delivered' => 'status-paid',
                            'shipped', 'dispatched' => 'status-shipped',
                            'printing', 'processing' => 'status-pending',
                            default => 'status-pending'
                        };
                      ?>
                      <span class="status-badge <?= $statusClass ?>">
                        <?= ucfirst(e($ord['order_status'])) ?>
                      </span>
                    </td>
                    <td>
                      <a 
                        href="track-order.php?order_number=<?= urlencode($ord['order_number']) ?>&verify=<?= urlencode($ord['phone'] ?: $ord['email']) ?>" 
                        class="primary-btn" 
                        style="padding: 0.4rem 0.85rem; font-size: 0.82rem; text-decoration: none; display: inline-flex; align-items: center; gap: 0.35rem;"
                      >
                        <span>Track Order →</span>
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

      </div>

    </div>
  </main>

<?php
include __DIR__ . '/includes/footer.php';
?>
