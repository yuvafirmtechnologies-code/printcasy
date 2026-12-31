<?php
/**
 * CoverCraft / PRINTCASY - Admin Order Details & Status Transition (Phase 5)
 * Redesigned with Compact Full-Page Two-Column Layout & Forest Green Theme
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin', 'order_manager', 'customer_support']);

$pdo = getDB();
$orderId = (int) ($_GET['id'] ?? ($_POST['order_id'] ?? 0));

if ($orderId <= 0) {
    header('Location: orders.php');
    exit;
}

$order = get_order_by_id($orderId);
if (!$order) {
    set_admin_flash('error', "Order #{$orderId} not found.");
    header('Location: orders.php');
    exit;
}

// Handle Order Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header("Location: order-details.php?id={$orderId}");
        exit;
    }

    $action = $_POST['action'] ?? '';

    // Action 1: Update Order Status & Fulfillment Tracking
    if ($action === 'update_order_status') {
        $newStatus = trim($_POST['order_status'] ?? '');
        $courierName = sanitize_text($_POST['courier_name'] ?? '');
        $trackingNumber = sanitize_text($_POST['tracking_number'] ?? '');
        $comment = trim($_POST['comment'] ?? '');

        $validStatuses = ['pending', 'processing', 'printed', 'shipped', 'delivered', 'cancelled'];
        if (!in_array($newStatus, $validStatuses, true)) {
            set_admin_flash('error', 'Invalid order status selected.');
        } else {
            $prevStatus = $order['order_status'];
            $adminUser = get_current_admin();
            $adminName = $adminUser['full_name'] ?? ($adminUser['username'] ?? 'admin');

            $pdo->beginTransaction();
            try {
                // Update orders table
                $upSql = "UPDATE `orders` SET `order_status` = :st, `updated_at` = CURRENT_TIMESTAMP";
                $upParams = [':st' => $newStatus, ':id' => $orderId];

                if (!empty($courierName)) {
                    $upSql .= ", `courier_name` = :cname";
                    $upParams[':cname'] = $courierName;
                }
                if (!empty($trackingNumber)) {
                    $upSql .= ", `tracking_number` = :track";
                    $upParams[':track'] = $trackingNumber;
                }
                if ($newStatus === 'shipped') {
                    $upSql .= ", `dispatched_at` = CURRENT_TIMESTAMP";
                } elseif ($newStatus === 'delivered') {
                    $upSql .= ", `delivered_at` = CURRENT_TIMESTAMP";
                }

                $upSql .= " WHERE `id` = :id";
                $pdo->prepare($upSql)->execute($upParams);

                // Insert into order_status_history
                $histStmt = $pdo->prepare("
                    INSERT INTO `order_status_history` (
                        `order_id`, `previous_status`, `new_status`,
                        `comment`, `courier_name`, `tracking_number`, `created_by`
                    ) VALUES (
                        :oid, :prev, :new, :comm, :cname, :track, :by
                    )
                ");
                $histStmt->execute([
                    ':oid'   => $orderId,
                    ':prev'  => $prevStatus,
                    ':new'   => $newStatus,
                    ':comm'  => $comment ?: null,
                    ':cname' => $courierName ?: null,
                    ':track' => $trackingNumber ?: null,
                    ':by'    => $adminName
                ]);

                $pdo->commit();
                set_admin_flash('success', "Order status successfully updated to '" . strtoupper($newStatus) . "'.");
                if (session_status() === PHP_SESSION_ACTIVE) {
                    @session_write_close();
                }
                $statusEmailMap = [
                    'processing' => 'processing',
                    'shipped'    => 'dispatched',
                    'delivered'  => 'delivered',
                    'cancelled'  => 'cancelled',
                ];
                if (isset($statusEmailMap[$newStatus]) && $newStatus !== $prevStatus) {
                    require_once dirname(__DIR__) . '/includes/EmailService.php';
                    notify_order_event($orderId, $statusEmailMap[$newStatus]);
                }
                header("Location: order-details.php?id={$orderId}");
                exit;

            } catch (Throwable $e) {
                $pdo->rollBack();
                set_admin_flash('error', "Failed to update order status: " . $e->getMessage());
            }
        }
    }

    // Action 2: Update Payment Status (Authorized Workflow)
    if ($action === 'update_payment_status') {
        $adminUser = get_current_admin();
        $adminRole = $adminUser['role'] ?? '';

        if (!in_array($adminRole, ['super_admin', 'admin'], true)) {
            set_admin_flash('error', 'Unauthorized: Administrator privileges required to adjust payment status.');
        } else {
            $newPayStatus = trim($_POST['payment_status'] ?? '');
            $validPayStatuses = ['pending', 'partially_paid', 'paid', 'failed', 'refunded'];
            if (!in_array($newPayStatus, $validPayStatuses, true)) {
                set_admin_flash('error', 'Invalid payment status selected.');
            } else {
                $prevPayStatus = $order['payment_status'];
                $pdo->beginTransaction();
                try {
                    $pdo->prepare("UPDATE `orders` SET `payment_status` = :ps, `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id")
                        ->execute([':ps' => $newPayStatus, ':id' => $orderId]);

                    $pdo->prepare("UPDATE `payments` SET `payment_status` = :ps, `updated_at` = CURRENT_TIMESTAMP WHERE `order_id` = :oid")
                        ->execute([':ps' => ($newPayStatus === 'paid' ? 'captured' : $newPayStatus), ':oid' => $orderId]);

                    $adminName = $adminUser['full_name'] ?? ($adminUser['username'] ?? 'admin');
                    $pdo->prepare("
                        INSERT INTO `order_status_history` (
                            `order_id`, `previous_status`, `new_status`, `comment`, `created_by`
                        ) VALUES (
                            :oid, :prev, :new, :comm, :by
                        )
                    ")->execute([
                        ':oid'  => $orderId,
                        ':prev' => $order['order_status'],
                        ':new'  => $order['order_status'],
                        ':comm' => "Payment status updated: " . strtoupper($prevPayStatus) . " → " . strtoupper($newPayStatus),
                        ':by'   => $adminName . " ({$adminRole})"
                    ]);

                    $pdo->commit();
                    set_admin_flash('success', "Payment status successfully updated to '" . strtoupper($newPayStatus) . "'.");
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        @session_write_close();
                    }
                    if ($newPayStatus === 'refunded' && $prevPayStatus !== 'refunded') {
                        require_once dirname(__DIR__) . '/includes/EmailService.php';
                        notify_order_event($orderId, 'refunded');
                    }
                    header("Location: order-details.php?id={$orderId}");
                    exit;
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    set_admin_flash('error', "Failed to update payment status: " . $e->getMessage());
                }
            }
        }
    }
}

// Reload order after update
$order = get_order_by_id($orderId);
$orderItems = get_order_items($orderId);
$payment = get_order_payment($orderId);

// Check if there are custom uploaded photos
$hasCustomItems = false;
foreach ($orderItems as $it) {
    if (!empty($it['design_id'])) {
        $hasCustomItems = true;
        break;
    }
}

// Extract PIN code if available in address
$pinCode = null;
if (preg_match('/\b\d{6}\b/', $order['delivery_address'] ?? '', $matches)) {
    $pinCode = $matches[0];
}

// Fetch order status history
$historyStmt = $pdo->prepare("SELECT * FROM `order_status_history` WHERE `order_id` = :oid ORDER BY `id` DESC");
$historyStmt->execute([':oid' => $orderId]);
$historyEntries = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Order ' . ($order['order_number'] ?? "#{$orderId}") . ' — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<style>
/* Scoped styles for Compact Viewport-Fit Order Details Dashboard */
.order-details-wrapper {
  display: flex;
  flex-direction: column;
  gap: 0.55rem;
  max-width: 1520px;
  margin: 0 auto;
}

@media (min-width: 992px) {
  .admin-content {
    padding: 0.65rem 1rem !important;
    height: calc(100vh - 60px);
    height: calc(100dvh - 60px);
    overflow: hidden;
    display: flex;
    flex-direction: column;
  }
  .order-details-wrapper {
    flex: 1 1 auto;
    min-height: 0;
    width: 100%;
    overflow: hidden;
  }
  .order-main-grid {
    flex: 1 1 auto;
    min-height: 0;
    align-items: stretch !important;
  }
  .order-grid-column {
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
    min-height: 0;
    overflow: hidden;
  }
  .order-card-flex-grow {
    flex: 1 1 auto;
    min-height: 0;
    display: flex;
    flex-direction: column;
  }
  .order-card-flex-grow .product-items-list,
  .order-card-flex-grow .audit-log-wrap {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
  }
}

.order-top-bar {
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 0.5rem;
  padding: 0.45rem 0.75rem;
  background: #ffffff;
  border: 1px solid var(--admin-border);
  border-radius: 8px;
  box-shadow: var(--admin-shadow-sm);
}

.order-top-left {
  display: flex;
  align-items: center;
  gap: 0.55rem;
  flex-wrap: wrap;
}

.order-top-title {
  font-size: 1.05rem;
  font-weight: 800;
  color: var(--admin-navy);
  margin: 0;
  letter-spacing: -0.01em;
}

.order-top-meta {
  font-size: 0.75rem;
  color: var(--admin-text-muted);
}

.order-top-actions {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  flex-wrap: wrap;
}

.order-main-grid {
  display: grid;
  grid-template-columns: 1.08fr 0.92fr;
  gap: 0.6rem;
  align-items: start;
}

.order-card-compact {
  background: #ffffff;
  border: 1px solid var(--admin-border);
  border-radius: 8px;
  box-shadow: var(--admin-shadow-sm);
  overflow: hidden;
  flex-shrink: 0;
}

.order-card-header-compact {
  padding: 0.42rem 0.75rem;
  background: var(--admin-surface-subtle);
  border-bottom: 1px solid var(--admin-border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.4rem;
  flex-shrink: 0;
}

.order-card-header-compact h2 {
  font-size: 0.82rem;
  font-weight: 700;
  color: var(--admin-navy);
  margin: 0;
  display: flex;
  align-items: center;
  gap: 0.35rem;
}

.order-card-body-compact {
  padding: 0.55rem 0.75rem;
}

/* Customer & Delivery */
.cust-deliv-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.5rem;
}

.info-pane {
  background: #f8fafc;
  border: 1px solid var(--admin-border);
  border-radius: 6px;
  padding: 0.45rem 0.6rem;
  font-size: 0.76rem;
  line-height: 1.35;
}

.info-pane-title {
  font-size: 0.65rem;
  text-transform: uppercase;
  font-weight: 700;
  color: var(--admin-text-muted);
  margin-bottom: 0.2rem;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.35rem;
}

.cust-name {
  font-weight: 700;
  font-size: 0.84rem;
  color: var(--admin-navy);
  margin-bottom: 0.15rem;
}

.contact-link {
  display: block;
  color: var(--admin-text-main);
  text-decoration: none;
  font-size: 0.75rem;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.contact-link:hover {
  color: var(--admin-primary);
}

.copy-mini-btn {
  background: #ffffff;
  border: 1px solid var(--admin-border);
  color: var(--admin-primary);
  border-radius: 4px;
  font-size: 0.65rem;
  font-weight: 600;
  padding: 1px 6px;
  cursor: pointer;
}

.copy-mini-btn:hover {
  background: #eff6ff;
  border-color: var(--admin-primary);
}

.pin-pill {
  background: #eff6ff;
  color: var(--admin-primary);
  border: 1px solid #bfdbfe;
  font-weight: 700;
  padding: 1px 5px;
  border-radius: 4px;
  font-size: 0.65rem;
}

/* Ordered Products */
.product-items-list {
  display: flex;
  flex-direction: column;
}

.product-item-row {
  display: grid;
  grid-template-columns: 46px 1fr auto;
  gap: 0.6rem;
  align-items: center;
  padding: 0.45rem 0.75rem;
  border-bottom: 1px solid var(--admin-border-subtle);
}

.product-item-row:last-child {
  border-bottom: none;
}

.item-thumb-box {
  width: 46px;
  height: 46px;
  border-radius: 6px;
  border: 1px solid var(--admin-border);
  background: #f8fafc;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  padding: 2px;
}

.item-details {
  min-width: 0;
}

.item-title {
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--admin-navy);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.item-badges {
  display: flex;
  align-items: center;
  gap: 0.3rem;
  flex-wrap: wrap;
  margin: 0.15rem 0;
}

.badge-cover-type,
.badge-phone-spec {
  font-size: 0.65rem;
  font-weight: 600;
  padding: 1px 5px;
  border-radius: 4px;
  background: #f1f5f9;
  color: #334155;
}

.badge-cover-type.badge-custom {
  background: #eff6ff;
  color: var(--admin-primary);
}

.item-pricing-text {
  font-size: 0.74rem;
  color: var(--admin-text-muted);
}

.item-custom-upload-box {
  display: flex;
  align-items: center;
  gap: 0.4rem;
}

.upload-thumb-link {
  width: 42px;
  height: 42px;
  border-radius: 5px;
  border: 1px solid var(--admin-border);
  overflow: hidden;
  display: block;
  flex-shrink: 0;
}

.upload-thumb-link img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

/* Financial Summary */
.financial-summary-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.6rem;
  align-items: start;
}

.summary-rows {
  display: flex;
  flex-direction: column;
  gap: 0.22rem;
  font-size: 0.76rem;
}

.summary-line {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
}

.grand-total-line {
  border-top: 1px dashed var(--admin-border);
  padding-top: 0.25rem;
  margin-top: 0.15rem;
  font-size: 0.85rem;
  font-weight: 800;
  color: var(--admin-navy);
}

.gateway-box {
  background: #f8fafc;
  border: 1px solid var(--admin-border);
  border-radius: 6px;
  padding: 0.45rem 0.6rem;
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  font-size: 0.74rem;
}

.code-ref {
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 0.7rem;
  background: #e2e8f0;
  padding: 1px 4px;
  border-radius: 3px;
  color: #0f172a;
}

/* Fulfillment Form & Future Shiprocket Slot */
.form-compact-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.45rem;
}

.form-field-compact {
  display: flex;
  flex-direction: column;
  gap: 0.12rem;
  margin-bottom: 0.35rem;
}

.form-field-compact label {
  font-size: 0.7rem;
  font-weight: 700;
  color: var(--admin-text-main);
}

.input-compact {
  padding: 0.3rem 0.5rem;
  font-size: 0.76rem;
  border: 1px solid var(--admin-border);
  border-radius: 5px;
  background: #ffffff;
  width: 100%;
}

.input-compact:focus {
  outline: none;
  border-color: var(--admin-primary);
  box-shadow: 0 0 0 2px rgba(0, 102, 204, 0.14);
}

.shipping-status-banner {
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  border-radius: 5px;
  padding: 0.3rem 0.55rem;
  margin-bottom: 0.4rem;
  font-size: 0.73rem;
  color: var(--admin-navy);
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 0.35rem;
}

.shiprocket-future-bar {
  margin-top: 0.45rem;
  padding-top: 0.45rem;
  border-top: 1px dashed var(--admin-border);
  display: flex;
  flex-wrap: wrap;
  gap: 0.3rem;
  align-items: center;
}

.shiprocket-slot-label {
  font-size: 0.65rem;
  font-weight: 700;
  text-transform: uppercase;
  color: var(--admin-text-muted);
  margin-right: 0.2rem;
}

.shiprocket-slot-btn {
  font-size: 0.66rem;
  padding: 2px 6px;
  border-radius: 4px;
  border: 1px dashed #cbd5e1;
  background: #f8fafc;
  color: #64748b;
  cursor: not-allowed;
}

/* Audit Timeline */
.audit-entry-item {
  padding: 0.38rem 0.7rem;
  border-bottom: 1px solid var(--admin-border-subtle);
  font-size: 0.72rem;
  line-height: 1.3;
}

.audit-entry-item:last-child {
  border-bottom: none;
}

.audit-entry-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.4rem;
}

.audit-entry-status {
  font-weight: 700;
  color: var(--admin-navy);
}

.audit-entry-date {
  color: var(--admin-text-muted);
  font-size: 0.67rem;
}

.audit-entry-comment {
  color: #334155;
  font-style: italic;
  margin-top: 0.1rem;
}

.audit-entry-meta {
  color: var(--admin-text-muted);
  font-size: 0.65rem;
}

/* Laptop 1366x768 & 1280x720 Height Tightening */
@media (min-width: 992px) and (max-height: 820px) {
  .admin-content {
    padding: 0.45rem 0.85rem !important;
  }
  .order-details-wrapper {
    gap: 0.4rem;
  }
  .order-top-bar {
    padding: 0.35rem 0.65rem;
  }
  .order-card-header-compact {
    padding: 0.32rem 0.65rem;
  }
  .order-card-body-compact {
    padding: 0.42rem 0.65rem;
  }
  .order-grid-column {
    gap: 0.4rem;
  }
  .item-thumb-box,
  .upload-thumb-link {
    width: 38px;
    height: 38px;
  }
  .product-item-row {
    grid-template-columns: 38px 1fr auto;
    padding: 0.35rem 0.65rem;
  }
  .form-field-compact {
    margin-bottom: 0.25rem;
  }
  .input-compact {
    padding: 0.24rem 0.45rem;
    font-size: 0.74rem;
  }
}

/* Tablet & Mobile */
@media (max-width: 991px) {
  .order-main-grid {
    grid-template-columns: 1fr;
  }
  .cust-deliv-grid,
  .financial-summary-grid,
  .form-compact-grid {
    grid-template-columns: 1fr;
  }
  .order-top-actions a,
  .order-top-actions button {
    flex: 1 1 auto;
    justify-content: center;
  }
}

@media print {
  .admin-sidebar,
  .admin-topbar,
  .order-top-actions,
  .fulfillment-action-card,
  .audit-log-card,
  .admin-flash-alert,
  .download-btn-row,
  .pay-update-form,
  .btn-sm-back,
  .copy-mini-btn {
    display: none !important;
  }
  .admin-layout,
  .admin-main,
  .admin-content {
    margin: 0 !important;
    padding: 0 !important;
    height: auto !important;
    overflow: visible !important;
    background: #ffffff !important;
    width: 100% !important;
  }
  .order-main-grid {
    grid-template-columns: 1fr 1fr !important;
    gap: 12px !important;
  }
}
</style>

<div class="order-details-wrapper">
  <!-- Compact Top Order Bar -->
  <div class="order-top-bar">
    <div class="order-top-left">
      <a href="orders.php" class="admin-btn admin-btn-secondary admin-btn-sm btn-sm-back" title="Return to Orders list">&larr; Back to Orders</a>
      <h1 class="order-top-title">Order <?= e($order['order_number']) ?></h1>
      <span class="badge-status status-<?= e($order['order_status']) ?>"><?= strtoupper(e($order['order_status'])) ?></span>
      <span class="badge-status status-<?= e($order['payment_status']) ?>">PAYMENT: <?= strtoupper(e($order['payment_status'])) ?></span>
      <span class="order-top-meta">Placed <?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></span>
    </div>

    <div class="order-top-actions">
      <button type="button" onclick="window.print()" class="admin-btn admin-btn-primary admin-btn-sm" title="Print this order slip / invoice">Print Order</button>
      <?php if ($hasCustomItems): ?>
        <a href="download-order-zip.php?order_id=<?= $orderId ?>" class="admin-btn admin-btn-secondary admin-btn-sm" title="Download all customer photos in a ZIP archive">Download All Photos</a>
      <?php endif; ?>
      <a href="print-queue.php" class="admin-btn admin-btn-secondary admin-btn-sm">Print Queue</a>
    </div>
  </div>

  <!-- Main 2-Column Viewport-Locked Grid -->
  <div class="order-main-grid">
    <!-- LEFT COLUMN: Customer/Delivery + Ordered Products -->
    <div class="order-grid-column">
      <!-- Customer & Delivery Details -->
      <div class="order-card-compact">
        <div class="order-card-header-compact">
          <h2>Customer &amp; Delivery Details</h2>
          <?php if (!empty($order['courier_name']) || !empty($order['tracking_number'])): ?>
            <span class="badge-status" style="background: var(--admin-navy); color: #ffffff;">
              <?= e($order['courier_name'] ?: 'Courier') ?> <?= !empty($order['tracking_number']) ? '• ' . e($order['tracking_number']) : '' ?>
            </span>
          <?php endif; ?>
        </div>
        <div class="order-card-body-compact">
          <div class="cust-deliv-grid">
            <div class="info-pane">
              <div class="info-pane-title">
                <span>Customer</span>
                <button type="button" class="copy-mini-btn" onclick="copyOrderField(this, <?= e(json_encode((string) $order['phone'])) ?>)">Copy Phone</button>
              </div>
              <div class="cust-name"><?= e($order['customer_name']) ?></div>
              <a href="tel:<?= e($order['phone']) ?>" class="contact-link">📞 <strong><?= e($order['phone']) ?></strong></a>
              <?php if (!empty($order['email'])): ?>
                <a href="mailto:<?= e($order['email']) ?>" class="contact-link">✉️ <?= e($order['email']) ?></a>
              <?php endif; ?>
            </div>

            <div class="info-pane">
              <div class="info-pane-title">
                <span>Shipping Address</span>
                <div style="display: flex; align-items: center; gap: 0.25rem;">
                  <?php if (!empty($pinCode)): ?>
                    <span class="pin-pill">PIN: <?= e($pinCode) ?></span>
                  <?php endif; ?>
                  <button type="button" class="copy-mini-btn" onclick="copyOrderField(this, <?= e(json_encode((string) $order['delivery_address'])) ?>)">Copy</button>
                </div>
              </div>
              <div><?= e($order['delivery_address']) ?></div>
            </div>
          </div>
        </div>
      </div>

      <!-- Ordered Products (Scrolls internally if many items) -->
      <div class="order-card-compact order-card-flex-grow">
        <div class="order-card-header-compact">
          <h2>Ordered Products (<?= count($orderItems) ?>)</h2>
          <span style="font-size: 0.76rem; font-weight: 700; color: var(--admin-primary);"><?= e($order['formatted_subtotal']) ?></span>
        </div>
        <div class="product-items-list">
          <?php foreach ($orderItems as $item): ?>
            <div class="product-item-row">
              <div class="item-thumb-box">
                <img src="../<?= e($item['product_image']) ?>" alt="<?= e($item['product_name_snapshot']) ?>" style="max-width: 100%; max-height: 100%; object-fit: contain;">
              </div>

              <div class="item-details">
                <div class="item-title"><?= e($item['product_name_snapshot']) ?></div>
                <div class="item-badges">
                  <span class="badge-cover-type <?= !empty($item['is_custom']) ? 'badge-custom' : '' ?>">
                    <?= !empty($item['is_custom']) ? 'Custom Cover' : 'Printed Cover' ?>
                  </span>
                  <span class="badge-phone-spec"><?= e($item['phone_brand_snapshot']) ?> • <?= e($item['phone_model_snapshot']) ?></span>
                  <?php if (!empty($item['cover_type_snapshot'])): ?>
                    <span class="badge-phone-spec" style="background: var(--admin-primary); color: #fff;"><?= e($item['cover_type_label'] ?? $item['cover_type_snapshot']) ?></span>
                  <?php endif; ?>
                </div>
                <div class="item-pricing-text">
                  Qty: <strong><?= (int) $item['quantity'] ?></strong> × <?= e($item['formatted_unit_price']) ?> = <strong style="color: var(--admin-primary);"><?= e($item['formatted_subtotal']) ?></strong>
                </div>
              </div>

              <?php if (!empty($item['design_id'])): ?>
                <div class="item-custom-upload-box">
                  <a href="../view-upload.php?order_item_id=<?= (int) $item['order_item_id'] ?>" target="_blank" class="upload-thumb-link" title="View customer upload">
                    <img src="../view-upload.php?order_item_id=<?= (int) $item['order_item_id'] ?>" alt="Customer Photo">
                  </a>
                  <a href="download-photo.php?order_item_id=<?= (int) $item['order_item_id'] ?>" class="admin-btn admin-btn-secondary admin-btn-sm download-btn-row" style="font-size: 0.68rem; padding: 2px 7px;" title="Download photo">Download</a>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- RIGHT COLUMN: Financial Summary + Fulfillment + Timeline -->
    <div class="order-grid-column">
      <!-- Payment & Financial Summary -->
      <div class="order-card-compact">
        <div class="order-card-header-compact">
          <h2>Payment &amp; Financial Summary</h2>
          <span class="badge-status status-<?= e($order['payment_status']) ?>"><?= strtoupper(e($order['payment_status'])) ?></span>
        </div>
        <div class="order-card-body-compact">
          <div class="financial-summary-grid">
            <div class="summary-rows">
              <div class="summary-line"><span>Items Subtotal:</span><strong><?= e($order['formatted_subtotal']) ?></strong></div>
              <div class="summary-line"><span>Delivery Charges:</span><strong style="color: var(--admin-success);"><?= e($order['formatted_shipping']) ?></strong></div>
              <?php if (!empty($order['discount_amount']) && (float) $order['discount_amount'] > 0): ?>
                <div class="summary-line" style="color: var(--admin-success);">
                  <span>Discount<?= !empty($order['coupon_code']) ? ' (' . e($order['coupon_code']) . ')' : '' ?>:</span>
                  <strong>-<?= format_inr_price((float) $order['discount_amount']) ?></strong>
                </div>
              <?php endif; ?>
              <div class="summary-line grand-total-line"><span>Grand Total:</span><strong><?= e($order['formatted_total']) ?></strong></div>
              <?php if (($order['payment_option'] ?? 'full_prepaid') === 'partial_cod_25'): ?>
                <?php
                  $admTot = (float) ($order['total_amount'] ?? 0);
                  $admAdv = (float) ($order['advance_paid'] ?? 0);
                  $admAdvPct = ($admTot > 0 && $admAdv > 0) ? (int) round(($admAdv / $admTot) * 100) : (int) site_setting('partial_cod_advance_pct', '25');
                  $admBalPct = max(0, 100 - $admAdvPct);
                ?>
                <div class="summary-line" style="color: var(--admin-success);"><span>Advance (<?= $admAdvPct ?>%):</span><strong><?= format_inr_price($admAdv) ?></strong></div>
                <div class="summary-line" style="color: var(--admin-warning);"><span>COD Balance (<?= $admBalPct ?>%):</span><strong><?= format_inr_price((float) ($order['cod_balance'] ?? 0)) ?></strong></div>
              <?php endif; ?>
            </div>

            <div class="gateway-box">
              <div>Method: <strong><?= strtoupper(e($payment['payment_method'] ?? 'Online UPI / Card')) ?></strong> (<?= strtoupper(e($payment['gateway'] ?? 'Razorpay')) ?>)</div>
              <?php if (!empty($payment['gateway_payment_id'])): ?>
                <div>Payment ID: <span class="code-ref"><?= e($payment['gateway_payment_id']) ?></span></div>
              <?php endif; ?>
              <?php if (!empty($payment['gateway_order_id'])): ?>
                <div style="font-size: 0.68rem; color: var(--admin-text-muted);">Ref: <?= e($payment['gateway_order_id']) ?></div>
              <?php endif; ?>
              <form method="POST" action="order-details.php?id=<?= $orderId ?>" class="pay-update-form" style="margin-top: 0.2rem; display: flex; gap: 0.3rem; align-items: center;">
                <?= admin_csrf_field() ?>
                <input type="hidden" name="action" value="update_payment_status">
                <input type="hidden" name="order_id" value="<?= $orderId ?>">
                <select name="payment_status" class="input-compact" style="font-size: 0.7rem; padding: 2px 4px;">
                  <option value="paid" <?= ($order['payment_status'] === 'paid') ? 'selected' : '' ?>>Mark Paid</option>
                  <option value="partially_paid" <?= ($order['payment_status'] === 'partially_paid') ? 'selected' : '' ?>>Partially Paid</option>
                  <option value="pending" <?= ($order['payment_status'] === 'pending') ? 'selected' : '' ?>>Mark Pending</option>
                  <option value="failed" <?= ($order['payment_status'] === 'failed') ? 'selected' : '' ?>>Mark Failed</option>
                  <option value="refunded" <?= ($order['payment_status'] === 'refunded') ? 'selected' : '' ?>>Mark Refunded</option>
                </select>
                <button type="submit" class="admin-btn admin-btn-secondary admin-btn-sm" style="padding: 2px 8px; font-size: 0.7rem;" onclick="return confirm('Confirm update payment status?')">Update</button>
              </form>
            </div>
          </div>
          <?php if (($order['payment_option'] ?? 'full_prepaid') === 'partial_cod_25'): ?>
            <div style="margin-top: 0.4rem; background: #fffbeb; border: 1px solid #fcd34d; color: #92400e; padding: 0.35rem 0.55rem; border-radius: 5px; font-size: 0.71rem;">
              <strong>Partial COD:</strong> Confirm courier collects <strong><?= format_inr_price((float) ($order['cod_balance'] ?? 0)) ?></strong> COD balance only (not full <?= e($order['formatted_total']) ?>).
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Fulfillment & Shipping Controls -->
      <div class="order-card-compact fulfillment-action-card">
        <div class="order-card-header-compact">
          <h2>Fulfillment &amp; Shipping Controls</h2>
          <span class="badge-status status-<?= e($order['order_status']) ?>"><?= strtoupper(e($order['order_status'])) ?></span>
        </div>
        <div class="order-card-body-compact">
          <?php if (!empty($order['courier_name']) || !empty($order['tracking_number'])): ?>
            <div class="shipping-status-banner">
              <div><strong>Shipping:</strong> <?= e($order['courier_name'] ?: 'Courier') ?><?= !empty($order['tracking_number']) ? ' • AWB: <span class="code-ref">' . e($order['tracking_number']) . '</span>' : '' ?></div>
              <?php if (!empty($order['dispatched_at'])): ?>
                <span>Dispatched: <?= date('d M Y', strtotime($order['dispatched_at'])) ?></span>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <form method="POST" action="order-details.php?id=<?= $orderId ?>" novalidate>
            <?= admin_csrf_field() ?>
            <input type="hidden" name="action" value="update_order_status">
            <input type="hidden" name="order_id" value="<?= $orderId ?>">

            <div class="form-compact-grid">
              <div class="form-field-compact">
                <label for="order_status">Order Status</label>
                <select id="order_status" name="order_status" class="input-compact" required>
                  <option value="pending" <?= ($order['order_status'] === 'pending') ? 'selected' : '' ?>>PENDING</option>
                  <option value="processing" <?= ($order['order_status'] === 'processing') ? 'selected' : '' ?>>PROCESSING / PRINTING</option>
                  <option value="printed" <?= ($order['order_status'] === 'printed') ? 'selected' : '' ?>>PRINTED (QUALITY CHECK)</option>
                  <option value="shipped" <?= ($order['order_status'] === 'shipped') ? 'selected' : '' ?>>SHIPPED / DISPATCHED</option>
                  <option value="delivered" <?= ($order['order_status'] === 'delivered') ? 'selected' : '' ?>>DELIVERED</option>
                  <option value="cancelled" <?= ($order['order_status'] === 'cancelled') ? 'selected' : '' ?>>CANCELLED</option>
                </select>
              </div>
              <div class="form-field-compact">
                <label for="courier_name">Courier Name</label>
                <input type="text" id="courier_name" name="courier_name" class="input-compact" value="<?= e($order['courier_name'] ?? '') ?>" placeholder="e.g. Blue Dart, Delhivery" list="courier_list">
                <datalist id="courier_list">
                  <option value="Blue Dart Express">
                  <option value="Delhivery">
                  <option value="DTDC Express">
                  <option value="India Post (Speed Post)">
                  <option value="XpressBees">
                  <option value="Shadowfax">
                </datalist>
              </div>
            </div>

            <div class="form-compact-grid">
              <div class="form-field-compact">
                <label for="tracking_number">Tracking Number / AWB</label>
                <input type="text" id="tracking_number" name="tracking_number" class="input-compact" value="<?= e($order['tracking_number'] ?? '') ?>" placeholder="e.g. BD987654321IN">
              </div>
              <div class="form-field-compact">
                <label for="comment">Status Note</label>
                <input type="text" id="comment" name="comment" class="input-compact" placeholder="e.g. Dispatched via Blue Dart">
              </div>
            </div>

            <button type="submit" class="admin-btn admin-btn-primary admin-btn-sm full-btn">Update Fulfillment Status</button>
          </form>

          <!-- Reserved Shiprocket Integration Toolbar -->
          <div class="shiprocket-future-bar" aria-label="Shiprocket Courier Actions (Configure API to enable)">
            <span class="shiprocket-slot-label">Shiprocket:</span>
            <button type="button" class="shiprocket-slot-btn" disabled title="Configure Shiprocket API in Shipping Settings to enable">Check Courier Availability</button>
            <button type="button" class="shiprocket-slot-btn" disabled title="Configure Shiprocket API in Shipping Settings to enable">Select Courier</button>
            <button type="button" class="shiprocket-slot-btn" disabled title="Configure Shiprocket API in Shipping Settings to enable">Generate AWB</button>
            <button type="button" class="shiprocket-slot-btn" disabled title="Configure Shiprocket API in Shipping Settings to enable">Download Shipping Label</button>
            <button type="button" class="shiprocket-slot-btn" disabled title="Configure Shiprocket API in Shipping Settings to enable">Print Shipping Label</button>
            <button type="button" class="shiprocket-slot-btn" disabled title="Configure Shiprocket API in Shipping Settings to enable">Request Pickup</button>
          </div>
        </div>
      </div>

      <!-- Compact Order Status Timeline (Scrolls internally + Expandable Modal) -->
      <div class="order-card-compact audit-log-card order-card-flex-grow">
        <div class="order-card-header-compact">
          <h2>Order Status Timeline (<?= count($historyEntries) ?>)</h2>
          <?php if (count($historyEntries) > 2): ?>
            <button type="button" class="copy-mini-btn" data-modal-target="modal-full-history">Expand History</button>
          <?php endif; ?>
        </div>
        <div class="audit-log-wrap">
          <?php if (empty($historyEntries)): ?>
            <div style="padding: 0.55rem; color: var(--admin-text-muted); font-size: 0.74rem; text-align: center;">
              No status changes logged yet. Current: <strong><?= strtoupper(e($order['order_status'])) ?></strong>.
            </div>
          <?php else: ?>
            <?php foreach (array_slice($historyEntries, 0, 5) as $h): ?>
              <div class="audit-entry-item">
                <div class="audit-entry-header">
                  <span class="audit-entry-status"><?= strtoupper(e($h['previous_status'] ?? 'pending')) ?> &rarr; <?= strtoupper(e($h['new_status'])) ?></span>
                  <span class="audit-entry-date"><?= date('d M Y, h:i A', strtotime($h['created_at'])) ?></span>
                </div>
                <?php if (!empty($h['comment'])): ?>
                  <div class="audit-entry-comment">"<?= e($h['comment']) ?>"</div>
                <?php endif; ?>
                <div class="audit-entry-meta">By: <?= e($h['created_by']) ?></div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Expandable Full History Modal -->
<div id="modal-full-history" class="admin-modal-overlay">
  <div class="admin-modal">
    <div class="modal-header">
      <h3 class="modal-title">Full Order Timeline — <?= e($order['order_number']) ?></h3>
      <button type="button" class="modal-close-btn" data-modal-close aria-label="Close">&times;</button>
    </div>
    <div style="max-height: 60vh; overflow-y: auto; border: 1px solid var(--admin-border); border-radius: 6px;">
      <?php foreach ($historyEntries as $h): ?>
        <div class="audit-entry-item">
          <div class="audit-entry-header">
            <span class="audit-entry-status"><?= strtoupper(e($h['previous_status'] ?? 'pending')) ?> &rarr; <?= strtoupper(e($h['new_status'])) ?></span>
            <span class="audit-entry-date"><?= date('d M Y, h:i A', strtotime($h['created_at'])) ?></span>
          </div>
          <?php if (!empty($h['comment'])): ?>
            <div class="audit-entry-comment">"<?= e($h['comment']) ?>"</div>
          <?php endif; ?>
          <?php if (!empty($h['courier_name']) || !empty($h['tracking_number'])): ?>
            <div style="color: var(--admin-info); font-weight: 600; font-size: 0.7rem;">
              Courier: <?= e($h['courier_name'] ?? 'N/A') ?> <?= !empty($h['tracking_number']) ? '| AWB: ' . e($h['tracking_number']) : '' ?>
            </div>
          <?php endif; ?>
          <div class="audit-entry-meta">Updated by: <?= e($h['created_by']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="modal-footer">
      <button type="button" class="admin-btn admin-btn-secondary admin-btn-sm" data-modal-close>Close</button>
    </div>
  </div>
</div>

<script>
function copyOrderField(btn, text) {
  if (!navigator.clipboard) return;
  navigator.clipboard.writeText(text).then(function() {
    const orig = btn.textContent;
    btn.textContent = 'Copied!';
    setTimeout(function() { btn.textContent = orig; }, 1400);
  }).catch(function() {});
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
