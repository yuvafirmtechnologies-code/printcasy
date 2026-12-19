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
                set_admin_flash('success', "Order status successfully updated to '" . strtoupper($newStatus) . "'.");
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
                    if ($newPayStatus === 'refunded' && $prevPayStatus !== 'refunded') {
                        require_once dirname(__DIR__) . '/includes/EmailService.php';
                        notify_order_event($orderId, 'refunded');
                    }
                    set_admin_flash('success', "Payment status successfully updated to '" . strtoupper($newPayStatus) . "'.");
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
/* Scoped styles for Compact Full-Page Order Details Layout */
.admin-content {
  padding: 1rem 1.25rem !important;
}

.order-details-wrapper {
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
  max-width: 1440px;
  margin: 0 auto;
}

.order-top-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 0.5rem;
  padding-bottom: 0.4rem;
  border-bottom: 1px solid var(--admin-border);
}

.order-top-left {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  flex-wrap: wrap;
}

.order-top-title {
  font-size: 1.25rem;
  font-weight: 800;
  color: var(--admin-navy);
  margin: 0;
  letter-spacing: -0.01em;
}

.order-top-meta {
  font-size: 0.78rem;
  color: var(--admin-text-muted);
  display: flex;
  align-items: center;
  gap: 0.4rem;
}

.order-top-actions {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  flex-wrap: wrap;
}

/* Two-column layout */
.order-main-grid {
  display: grid;
  grid-template-columns: 1.08fr 0.92fr;
  gap: 0.65rem;
  align-items: start;
}

@media (max-width: 960px) {
  .order-main-grid {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 768px) {
  .order-top-bar {
    display: flex !important;
    flex-direction: column !important;
    align-items: stretch !important;
    gap: 0.5rem !important;
  }
  .order-top-left {
    width: 100% !important;
  }
  .order-top-actions {
    width: 100% !important;
    display: flex !important;
    flex-wrap: wrap !important;
    gap: 0.4rem !important;
  }
  .order-top-actions a,
  .order-top-actions button {
    flex: 1 1 calc(50% - 0.4rem) !important;
    box-sizing: border-box !important;
    justify-content: center !important;
    text-align: center !important;
    font-size: 0.75rem !important;
    padding: 0.4rem 0.5rem !important;
  }
}

.order-card-compact {
  background: var(--admin-card-bg, #ffffff);
  border: 1px solid var(--admin-border);
  border-radius: 7px;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
  overflow: hidden;
  margin-bottom: 0.65rem;
}

.order-card-compact:last-child {
  margin-bottom: 0;
}

.order-card-header-compact {
  padding: 0.45rem 0.75rem;
  background: #fcfbfa;
  border-bottom: 1px solid var(--admin-border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 0.4rem;
}

.order-card-header-compact h2 {
  font-size: 0.875rem;
  font-weight: 700;
  color: var(--admin-navy);
  margin: 0;
  display: flex;
  align-items: center;
  gap: 0.35rem;
}

.order-card-body-compact {
  padding: 0.65rem 0.75rem;
}

/* Customer & Delivery Side-by-Side Card */
.cust-deliv-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.65rem;
}

@media (max-width: 640px) {
  .cust-deliv-grid {
    grid-template-columns: 1fr;
  }
}

.info-pane {
  background: #fcfbfa;
  border: 1px solid var(--admin-border-subtle, #e8e2d5);
  border-radius: 5px;
  padding: 0.5rem 0.7rem;
  font-size: 0.8rem;
  line-height: 1.4;
}

.info-pane-title {
  font-size: 0.6875rem;
  text-transform: uppercase;
  font-weight: 700;
  color: var(--admin-text-muted);
  margin-bottom: 0.25rem;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.pin-pill {
  background: #e2ece7;
  color: var(--admin-navy);
  font-weight: 700;
  padding: 1px 5px;
  border-radius: 4px;
  font-size: 0.6875rem;
}

.cust-name {
  font-weight: 700;
  font-size: 0.875rem;
  color: var(--admin-text-main);
  margin-bottom: 0.2rem;
}

.contact-link {
  color: var(--admin-navy);
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  margin-right: 0.65rem;
}

.contact-link:hover {
  text-decoration: underline;
  color: var(--admin-navy);
}

.address-text {
  color: var(--admin-text-main);
  white-space: pre-line;
  line-height: 1.35;
  font-size: 0.78rem;
}

/* Ordered Products Table & List */
.product-items-list {
  display: flex;
  flex-direction: column;
  max-height: 220px;
  overflow-y: auto;
}

.product-item-row {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  padding: 0.45rem 0.75rem;
  border-bottom: 1px solid var(--admin-border-subtle, #e8e2d5);
}

.product-item-row:last-child {
  border-bottom: none;
}

.item-thumb-box {
  width: 44px;
  height: 44px;
  background: #f8fafc;
  border: 1px solid var(--admin-border);
  border-radius: 5px;
  padding: 2px;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}

.item-details {
  flex: 1;
  min-width: 0;
}

.item-title {
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--admin-text-main);
  margin: 0 0 0.15rem 0;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.item-badges {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  flex-wrap: wrap;
  margin-bottom: 0.15rem;
}

.badge-cover-type {
  font-size: 0.65rem;
  font-weight: 700;
  padding: 1px 5px;
  border-radius: 3px;
}

.badge-custom {
  background: #f3e8ff;
  color: #6b21a8;
  border: 1px solid #d8b4fe;
}

.badge-printed {
  background: #e0f2fe;
  color: #0369a1;
  border: 1px solid #bae6fd;
}

.badge-phone-spec {
  background: var(--admin-navy);
  color: #ffffff;
  font-size: 0.65rem;
  padding: 1px 5px;
  border-radius: 3px;
}

.item-pricing-text {
  font-size: 0.72rem;
  color: var(--admin-text-muted);
}

.item-custom-upload-box {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.15rem;
  flex-shrink: 0;
}

.upload-thumb-link {
  width: 38px;
  height: 38px;
  border-radius: 4px;
  border: 1px solid var(--admin-border);
  overflow: hidden;
  display: block;
}

.upload-thumb-link img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

/* Payment & Financial Summary */
.financial-summary-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.65rem;
  font-size: 0.78rem;
}

@media (max-width: 600px) {
  .financial-summary-grid {
    grid-template-columns: 1fr;
  }
}

.summary-rows {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.summary-line {
  display: flex;
  justify-content: space-between;
  align-items: center;
  color: var(--admin-text-muted);
}

.grand-total-line {
  border-top: 1px dashed var(--admin-border);
  padding-top: 0.25rem;
  margin-top: 0.15rem;
  font-size: 0.875rem;
  font-weight: 800;
  color: var(--admin-navy);
}

.gateway-box {
  background: #f8fafc;
  border: 1px solid var(--admin-border-subtle, #e8e2d5);
  border-radius: 5px;
  padding: 0.45rem 0.6rem;
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.code-ref {
  font-family: monospace;
  font-size: 0.72rem;
  background: #f1f5f9;
  padding: 1px 4px;
  border-radius: 3px;
  color: #0f172a;
}

/* Fulfillment Form Compact Styling */
.form-compact-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.5rem;
}

@media (max-width: 600px) {
  .form-compact-grid {
    grid-template-columns: 1fr;
  }
}

.form-field-compact {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
  margin-bottom: 0.4rem;
}

.form-field-compact label {
  font-size: 0.72rem;
  font-weight: 700;
  color: var(--admin-text-main);
}

.input-compact {
  padding: 0.35rem 0.55rem;
  font-size: 0.78rem;
  border: 1px solid var(--admin-border);
  border-radius: 5px;
  background: #ffffff;
}

.input-compact:focus {
  outline: none;
  border-color: var(--admin-primary);
  box-shadow: 0 0 0 2px rgba(23, 63, 50, 0.15);
}

.shipping-status-banner {
  background: #eaf3ee;
  border: 1px solid #c2decb;
  border-radius: 5px;
  padding: 0.35rem 0.6rem;
  margin-bottom: 0.5rem;
  font-size: 0.75rem;
  color: var(--admin-navy);
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 0.4rem;
}

/* Audit Log Feed */
.audit-log-container {
  max-height: 125px;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
}

.audit-entry-item {
  padding: 0.4rem 0.65rem;
  border-bottom: 1px solid var(--admin-border-subtle, #e8e2d5);
  font-size: 0.72rem;
  line-height: 1.35;
}

.audit-entry-item:last-child {
  border-bottom: none;
}

.audit-entry-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 0.1rem;
}

.audit-entry-status {
  font-weight: 700;
  color: var(--admin-navy);
}

.audit-entry-date {
  color: var(--admin-text-muted);
  font-size: 0.6875rem;
}

.audit-entry-comment {
  color: #334155;
  font-style: italic;
  margin: 0.1rem 0;
}

.audit-entry-meta {
  color: var(--admin-text-muted);
  font-size: 0.65rem;
}

/* Print Invoice Stylesheet */
@media print {
  .admin-sidebar,
  .admin-topbar,
  .order-top-actions,
  .fulfillment-action-card,
  .audit-log-card,
  .admin-flash-alert,
  .download-btn-row,
  .pay-update-form,
  .btn-sm-back {
    display: none !important;
  }

  .admin-layout,
  .admin-main,
  .admin-content {
    margin: 0 !important;
    padding: 0 !important;
    background: #ffffff !important;
    width: 100% !important;
  }

  .order-details-wrapper {
    max-width: 100% !important;
  }

  .order-main-grid {
    grid-template-columns: 1fr 1fr !important;
    gap: 12px !important;
  }

  .order-card-compact {
    border: 1px solid #777 !important;
    box-shadow: none !important;
    break-inside: avoid;
    page-break-inside: avoid;
  }
}
</style>

<div class="order-details-wrapper">
  <!-- Top Order Bar (Single Clean Horizontal Row) -->
  <div class="order-top-bar">
    <div class="order-top-left">
      <a href="orders.php" class="secondary-btn btn-sm btn-sm-back" style="padding: 0.25rem 0.65rem; font-size: 0.78rem;" title="Return to Orders list">
        <span>&larr; Back to Orders</span>
      </a>
      <h1 class="order-top-title">Order <?= e($order['order_number']) ?></h1>
      <span class="badge-status status-<?= e($order['order_status']) ?>" style="font-size: 0.72rem; padding: 2px 7px;">
        <?= strtoupper(e($order['order_status'])) ?>
      </span>
      <span class="badge-status status-<?= e($order['payment_status']) ?>" style="font-size: 0.72rem; padding: 2px 7px;">
        PAYMENT: <?= strtoupper(e($order['payment_status'])) ?>
      </span>
      <div class="order-top-meta">
        <span>Placed <?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></span>
      </div>
    </div>

    <div class="order-top-actions">
      <!-- Print Order Details Action -->
      <button type="button" onclick="window.print()" class="primary-btn btn-sm" style="padding: 0.25rem 0.65rem; font-size: 0.78rem;" title="Print this order slip / invoice">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
        <span>Print Order</span>
      </button>

      <?php if ($hasCustomItems): ?>
        <a href="download-order-zip.php?order_id=<?= $orderId ?>" class="secondary-btn btn-sm" style="padding: 0.25rem 0.65rem; font-size: 0.78rem;" title="Download all customer photos in a ZIP archive">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
          <span>Download All Photos (ZIP)</span>
        </a>
      <?php endif; ?>

      <a href="print-queue.php" class="secondary-btn btn-sm" style="padding: 0.25rem 0.65rem; font-size: 0.78rem;">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
        <span>Print Queue</span>
      </a>
    </div>
  </div>

  <!-- Customer & Delivery Information Card (Side by Side) -->
  <div class="order-card-compact">
    <div class="order-card-header-compact">
      <h2>
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
        <span>Customer & Delivery Details</span>
      </h2>
      <?php if (!empty($order['courier_name']) || !empty($order['tracking_number'])): ?>
        <span class="badge-status" style="background: var(--admin-navy); color: #ffffff; font-size: 0.7rem; padding: 1px 6px;">
          🚚 <?= e($order['courier_name'] ?: 'Courier') ?> <?= !empty($order['tracking_number']) ? '• AWB: ' . e($order['tracking_number']) : '' ?>
        </span>
      <?php endif; ?>
    </div>
    <div class="order-card-body-compact">
      <div class="cust-deliv-grid">
        <!-- Customer Info Column -->
        <div class="info-pane">
          <div class="info-pane-title">
            <span>Customer Contact</span>
            <span>Buyer</span>
          </div>
          <div class="cust-name"><?= e($order['customer_name']) ?></div>
          <div>
            <a href="tel:<?= e($order['phone']) ?>" class="contact-link" title="Call customer">
              📞 <strong><?= e($order['phone']) ?></strong>
            </a>
            <a href="mailto:<?= e($order['email']) ?>" class="contact-link" title="Email customer">
              ✉️ <?= e($order['email']) ?>
            </a>
          </div>
        </div>

        <!-- Delivery Address Column -->
        <div class="info-pane">
          <div class="info-pane-title">
            <span>Shipping Destination</span>
            <?php if (!empty($pinCode)): ?>
              <span class="pin-pill">PIN: <?= e($pinCode) ?></span>
            <?php endif; ?>
          </div>
          <div class="address-text"><?= e($order['delivery_address']) ?></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Main Two-Column Grid: Left (Products & Financials), Right (Fulfillment & Audit) -->
  <div class="order-main-grid">
    <!-- LEFT COLUMN: Products & Payment -->
    <div class="order-grid-column">
      <!-- Ordered Products Card -->
      <div class="order-card-compact">
        <div class="order-card-header-compact">
          <h2>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
            <span>Ordered Covers (<?= count($orderItems) ?>)</span>
          </h2>
          <span style="font-size: 0.78rem; font-weight: 700; color: var(--admin-primary);"><?= e($order['formatted_subtotal']) ?></span>
        </div>
        <div class="product-items-list">
          <?php foreach ($orderItems as $item): ?>
            <div class="product-item-row">
              <!-- Product Model Cover Image -->
              <div class="item-thumb-box">
                <img src="../<?= e($item['product_image']) ?>" alt="<?= e($item['product_name_snapshot']) ?>" style="max-width: 100%; max-height: 100%; object-fit: contain;">
              </div>

              <!-- Product Details -->
              <div class="item-details">
                <div class="item-title"><?= e($item['product_name_snapshot']) ?></div>
                <div class="item-badges">
                  <span class="badge-cover-type <?= !empty($item['is_custom']) ? 'badge-custom' : 'badge-printed' ?>">
                    <?= !empty($item['is_custom']) ? '✨ Custom Cover' : '🎨 Printed Cover' ?>
                  </span>
                  <span class="badge-phone-spec">
                    <?= e($item['phone_brand_snapshot']) ?> • <?= e($item['phone_model_snapshot']) ?>
                  </span>
                  <?php if (!empty($item['cover_type_snapshot'])): ?>
                    <span class="badge-phone-spec" style="background: var(--admin-primary); color: #fff; font-weight: 700;">
                      <?= e($item['cover_type_label'] ?? $item['cover_type_snapshot']) ?>
                    </span>
                  <?php endif; ?>
                </div>
                <div class="item-pricing-text">
                  Qty: <strong><?= (int) $item['quantity'] ?></strong> × <?= e($item['formatted_unit_price']) ?> = <strong style="color: var(--admin-primary);"><?= e($item['formatted_subtotal']) ?></strong>
                </div>
              </div>

              <!-- Customer Upload Image (if Custom Cover) -->
              <?php if (!empty($item['design_id'])): ?>
                <div class="item-custom-upload-box">
                  <a href="../view-upload.php?order_item_id=<?= (int) $item['order_item_id'] ?>" target="_blank" class="upload-thumb-link" title="Click to view full original customer upload">
                    <img src="../view-upload.php?order_item_id=<?= (int) $item['order_item_id'] ?>" alt="Customer Photo">
                  </a>
                  <a href="download-photo.php?order_item_id=<?= (int) $item['order_item_id'] ?>" class="secondary-btn btn-sm download-btn-row" style="font-size: 0.625rem; padding: 1px 4px;" title="Download photo">
                    <span>Download</span>
                  </a>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Payment & Financial Summary Card -->
      <div class="order-card-compact">
        <div class="order-card-header-compact">
          <h2>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
            <span>Payment & Financial Summary</span>
          </h2>
          <span class="badge-status status-<?= e($order['payment_status']) ?>" style="font-size: 0.7rem; padding: 1px 6px;">
            <?= strtoupper(e($order['payment_status'])) ?>
          </span>
        </div>
        <div class="order-card-body-compact">
          <div class="financial-summary-grid">
            <!-- Price Totals -->
            <div class="summary-rows">
              <div class="summary-line">
                <span>Items Subtotal:</span>
                <strong><?= e($order['formatted_subtotal']) ?></strong>
              </div>
              <div class="summary-line">
                <span>Delivery Charges:</span>
                <strong style="color: #16a34a;"><?= e($order['formatted_shipping']) ?></strong>
              </div>
              <div class="summary-line grand-total-line">
                <span>Grand Total:</span>
                <strong style="font-size: 0.95rem;"><?= e($order['formatted_total']) ?></strong>
              </div>
              <?php if (($order['payment_option'] ?? 'full_prepaid') === 'partial_cod_25'): ?>
                <?php
                  $admTot = (float) ($order['total_amount'] ?? 0);
                  $admAdv = (float) ($order['advance_paid'] ?? 0);
                  $admAdvPct = ($admTot > 0 && $admAdv > 0) ? (int) round(($admAdv / $admTot) * 100) : (int) site_setting('partial_cod_advance_pct', '25');
                  $admBalPct = max(0, 100 - $admAdvPct);
                ?>
                <div class="summary-line" style="color: #16a34a;">
                  <span>Advance Paid (<?= $admAdvPct ?>% Online):</span>
                  <strong><?= format_inr_price($admAdv) ?></strong>
                </div>
                <div class="summary-line" style="color: #b45309;">
                  <span>COD Balance (<?= $admBalPct ?>% Due):</span>
                  <strong><?= format_inr_price((float) ($order['cod_balance'] ?? 0)) ?></strong>
                </div>
                <div class="summary-line">
                  <span>Delivery Payment:</span>
                  <strong><?= ($order['delivery_payment_status'] ?? 'cod_pending') === 'cod_collected' ? 'COD Collected' : 'COD Pending' ?></strong>
                </div>
              <?php endif; ?>
            </div>
            <?php if (($order['payment_option'] ?? 'full_prepaid') === 'partial_cod_25'): ?>
              <div style="grid-column: 1 / -1; background: #fffbeb; border: 1px solid #fcd34d; color: #92400e; padding: 0.55rem 0.75rem; border-radius: 6px; font-size: 0.76rem; line-height: 1.45;">
                <strong>Partial COD Order:</strong> Confirm your courier (e.g. Shiprocket/Delhivery) supports Partial COD collection of <strong><?= format_inr_price((float) ($order['cod_balance'] ?? 0)) ?></strong> before booking. Do <strong>not</strong> book the full order value (<?= e($order['formatted_total']) ?>) as COD.
              </div>
            <?php endif; ?>

            <!-- Gateway Details & Authorized Status -->
            <div class="gateway-box">
              <div>
                Method: <strong><?= strtoupper(e($payment['payment_method'] ?? 'Online UPI / Card')) ?></strong> (<?= strtoupper(e($payment['gateway'] ?? 'Razorpay')) ?>)
              </div>
              <?php if (!empty($payment['gateway_payment_id'])): ?>
                <div>
                  Payment ID: <span class="code-ref"><?= e($payment['gateway_payment_id']) ?></span>
                </div>
              <?php endif; ?>
              <?php if (!empty($payment['gateway_order_id'])): ?>
                <div style="font-size: 0.7rem; color: var(--admin-text-muted);">
                  Ref: <?= e($payment['gateway_order_id']) ?>
                </div>
              <?php endif; ?>

              <!-- Authorized Payment Status Adjustment (Admins) -->
              <form method="POST" action="order-details.php?id=<?= $orderId ?>" class="pay-update-form" style="margin-top: 0.25rem; display: flex; gap: 0.3rem; align-items: center;">
                <?= admin_csrf_field() ?>
                <input type="hidden" name="action" value="update_payment_status">
                <input type="hidden" name="order_id" value="<?= $orderId ?>">
                <select name="payment_status" class="input-compact" style="font-size: 0.7rem; padding: 1px 4px; height: 24px;">
                  <option value="paid" <?= ($order['payment_status'] === 'paid') ? 'selected' : '' ?>>Mark Paid</option>
                  <option value="partially_paid" <?= ($order['payment_status'] === 'partially_paid') ? 'selected' : '' ?>>Partially Paid</option>
                  <option value="pending" <?= ($order['payment_status'] === 'pending') ? 'selected' : '' ?>>Mark Pending</option>
                  <option value="failed" <?= ($order['payment_status'] === 'failed') ? 'selected' : '' ?>>Mark Failed</option>
                  <option value="refunded" <?= ($order['payment_status'] === 'refunded') ? 'selected' : '' ?>>Mark Refunded</option>
                </select>
                <button type="submit" class="secondary-btn btn-sm" style="font-size: 0.6875rem; padding: 1px 5px; height: 24px;" onclick="return confirm('Confirm update payment status?')">
                  Update
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- RIGHT COLUMN: Fulfillment Management & Audit Log -->
    <div class="order-grid-column">
      <!-- Fulfillment & Shipping Management Card -->
      <div class="order-card-compact fulfillment-action-card">
        <div class="order-card-header-compact">
          <h2>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
            <span>Fulfillment & Shipping Controls</span>
          </h2>
          <span class="badge-status status-<?= e($order['order_status']) ?>" style="font-size: 0.7rem; padding: 1px 6px;">
            <?= strtoupper(e($order['order_status'])) ?>
          </span>
        </div>
        <div class="order-card-body-compact">
          <?php if (!empty($order['courier_name']) || !empty($order['tracking_number'])): ?>
            <div class="shipping-status-banner">
              <div>
                <strong>Active Shipping:</strong> <?= e($order['courier_name'] ?: 'Courier') ?>
                <?php if (!empty($order['tracking_number'])): ?>
                  • AWB: <span class="code-ref"><?= e($order['tracking_number']) ?></span>
                <?php endif; ?>
              </div>
              <?php if (!empty($order['dispatched_at'])): ?>
                <span style="font-size: 0.7rem;">Dispatched: <?= date('d M Y', strtotime($order['dispatched_at'])) ?></span>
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

            <button type="submit" class="primary-btn full-btn" style="margin-top: 0.15rem; padding: 0.4rem 0.85rem; font-size: 0.78rem;">
              <span>Update Fulfillment Status</span>
            </button>
          </form>
        </div>
      </div>

      <!-- Order Status History & Audit Log Card -->
      <div class="order-card-compact audit-log-card">
        <div class="order-card-header-compact">
          <h2>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            <span>Order Status History & Audit Log</span>
          </h2>
          <span style="font-size: 0.7rem; color: var(--admin-text-muted);"><?= count($historyEntries) ?> events</span>
        </div>
        <div class="order-card-body-compact" style="padding: 0;">
          <div class="audit-log-container">
            <?php if (empty($historyEntries)): ?>
              <div style="padding: 0.65rem; color: var(--admin-text-muted); font-size: 0.78rem; text-align: center;">
                No status changes logged yet. Current status: <strong><?= strtoupper(e($order['order_status'])) ?></strong>.
              </div>
            <?php else: ?>
              <?php foreach ($historyEntries as $h): ?>
                <div class="audit-entry-item">
                  <div class="audit-entry-header">
                    <span class="audit-entry-status">
                      <?= strtoupper(e($h['previous_status'] ?? 'pending')) ?> &rarr; <?= strtoupper(e($h['new_status'])) ?>
                    </span>
                    <span class="audit-entry-date"><?= date('d M Y, h:i A', strtotime($h['created_at'])) ?></span>
                  </div>
                  <?php if (!empty($h['comment'])): ?>
                    <div class="audit-entry-comment">"<?= e($h['comment']) ?>"</div>
                  <?php endif; ?>
                  <?php if (!empty($h['courier_name']) || !empty($h['tracking_number'])): ?>
                    <div style="color: #0369a1; font-weight: 600; font-size: 0.7rem;">
                      🚚 Courier: <?= e($h['courier_name'] ?? 'N/A') ?> <?= !empty($h['tracking_number']) ? '| AWB: ' . e($h['tracking_number']) : '' ?>
                    </div>
                  <?php endif; ?>
                  <div class="audit-entry-meta">Updated by: <?= e($h['created_by']) ?></div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
