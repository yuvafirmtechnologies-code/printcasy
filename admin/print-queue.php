<?php
/**
 * CoverCraft - Admin Dedicated Print Queue & Production Pipeline (Phase 5)
 *
 * Enforces production workflow for paid orders only:
 * 1. New Paid Order -> 2. Ready to Print -> 3. Printing -> 4. Quality Check -> 5. Dispatched -> 6. Delivered
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_login();

$pdo = getDB();

// Handle Stage Transitions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: print-queue.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $orderId = (int) ($_POST['order_id'] ?? 0);

    if ($orderId > 0) {
        $ordStmt = $pdo->prepare("SELECT id, order_number, order_status, payment_status FROM `orders` WHERE id = :id");
        $ordStmt->execute([':id' => $orderId]);
        $ord = $ordStmt->fetch(PDO::FETCH_ASSOC);

        if (!$ord || $ord['payment_status'] !== 'paid') {
            set_admin_flash('error', 'Only verified paid orders can enter the printing workflow.');
            header('Location: print-queue.php');
            exit;
        }

        $adminUser = get_current_admin();
        $adminName = $adminUser['full_name'] ?? ($adminUser['username'] ?? 'admin');
        $prevStatus = $ord['order_status'];
        $newStatus = null;
        $courierName = null;
        $trackingNumber = null;
        $comment = null;

        if ($action === 'start_printing') {
            $newStatus = 'processing';
            $comment = 'Printing started on UV flatbed machine.';
        } elseif ($action === 'pass_qc') {
            $newStatus = 'printed';
            $comment = 'UV printing completed and passed quality inspection.';
        } elseif ($action === 'dispatch_order') {
            $newStatus = 'shipped';
            $courierName = sanitize_text($_POST['courier_name'] ?? 'Standard Courier');
            $trackingNumber = sanitize_text($_POST['tracking_number'] ?? '');
            $comment = "Dispatched via {$courierName} (Tracking: {$trackingNumber}).";
        } elseif ($action === 'mark_delivered') {
            $newStatus = 'delivered';
            $comment = 'Order confirmed delivered to customer address.';
        }

        if ($newStatus) {
            $pdo->beginTransaction();
            try {
                $upSql = "UPDATE `orders` SET `order_status` = :st, `updated_at` = CURRENT_TIMESTAMP";
                $upParams = [':st' => $newStatus, ':id' => $orderId];

                if ($newStatus === 'shipped') {
                    $upSql .= ", `courier_name` = :cname, `tracking_number` = :track, `dispatched_at` = CURRENT_TIMESTAMP";
                    $upParams[':cname'] = $courierName;
                    $upParams[':track'] = $trackingNumber;
                } elseif ($newStatus === 'delivered') {
                    $upSql .= ", `delivered_at` = CURRENT_TIMESTAMP";
                }
                $upSql .= " WHERE `id` = :id";
                $pdo->prepare($upSql)->execute($upParams);

                // Audit history
                $histStmt = $pdo->prepare("
                    INSERT INTO `order_status_history` (
                        `order_id`, `previous_status`, `new_status`, `comment`,
                        `courier_name`, `tracking_number`, `created_by`
                    ) VALUES (
                        :oid, :prev, :new, :comm, :cname, :track, :by
                    )
                ");
                $histStmt->execute([
                    ':oid'   => $orderId,
                    ':prev'  => $prevStatus,
                    ':new'   => $newStatus,
                    ':comm'  => $comment,
                    ':cname' => $courierName,
                    ':track' => $trackingNumber,
                    ':by'    => $adminName
                ]);

                $pdo->commit();
                set_admin_flash('success', "Order {$ord['order_number']} status advanced to '" . strtoupper($newStatus) . "'.");
                header('Location: print-queue.php');
                exit;

            } catch (Throwable $e) {
                $pdo->rollBack();
                set_admin_flash('error', "Failed to advance stage: " . $e->getMessage());
            }
        }
    }
}

// Filter tab
$currentTab = $_GET['tab'] ?? 'in_production';

$whereClause = "WHERE o.payment_status = 'paid'";
if ($currentTab === 'ready') {
    $whereClause .= " AND o.order_status = 'pending'";
} elseif ($currentTab === 'printing') {
    $whereClause .= " AND o.order_status = 'processing'";
} elseif ($currentTab === 'qc_passed') {
    $whereClause .= " AND o.order_status = 'printed'";
} elseif ($currentTab === 'shipped') {
    $whereClause .= " AND o.order_status = 'shipped'";
} else {
    // Default: All in active production
    $whereClause .= " AND o.order_status IN ('pending', 'processing', 'printed')";
}

// Fetch paid line items awaiting printing with customer design details
$stmt = $pdo->query("
    SELECT 
        oi.id AS order_item_id,
        oi.order_id,
        oi.product_name_snapshot,
        oi.phone_brand_snapshot,
        oi.phone_model_snapshot,
        oi.quantity,
        oi.unit_price,
        o.order_number,
        o.customer_name,
        o.order_status,
        o.created_at AS order_date,
        o.courier_name,
        o.tracking_number,
        cd.id AS design_id,
        cd.original_filename,
        cd.stored_filename,
        cd.file_size
    FROM `order_items` oi
    JOIN `orders` o ON oi.order_id = o.id
    LEFT JOIN `custom_designs` cd ON oi.id = cd.order_item_id
    {$whereClause}
    ORDER BY o.id ASC, oi.id ASC
");
$queueItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Counts for tabs
$counts = [
    'in_production' => (int) $pdo->query("SELECT COUNT(*) FROM `order_items` oi JOIN `orders` o ON oi.order_id = o.id WHERE o.payment_status = 'paid' AND o.order_status IN ('pending', 'processing', 'printed')")->fetchColumn(),
    'ready'         => (int) $pdo->query("SELECT COUNT(*) FROM `order_items` oi JOIN `orders` o ON oi.order_id = o.id WHERE o.payment_status = 'paid' AND o.order_status = 'pending'")->fetchColumn(),
    'printing'      => (int) $pdo->query("SELECT COUNT(*) FROM `order_items` oi JOIN `orders` o ON oi.order_id = o.id WHERE o.payment_status = 'paid' AND o.order_status = 'processing'")->fetchColumn(),
    'qc_passed'     => (int) $pdo->query("SELECT COUNT(*) FROM `order_items` oi JOIN `orders` o ON oi.order_id = o.id WHERE o.payment_status = 'paid' AND o.order_status = 'printed'")->fetchColumn(),
    'shipped'       => (int) $pdo->query("SELECT COUNT(*) FROM `order_items` oi JOIN `orders` o ON oi.order_id = o.id WHERE o.payment_status = 'paid' AND o.order_status = 'shipped'")->fetchColumn()
];

$pageTitle = 'Print Queue & Production Pipeline — CoverCraft Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Custom Cover Print Queue</h1>
    <p>Manage physical production, UV printing workflow, quality checks, and courier dispatch.</p>
  </div>
</div>

<!-- Pipeline Stage Tabs -->
<div style="display: flex; gap: 0.5rem; border-bottom: 2px solid var(--admin-border); margin-bottom: 1.5rem; overflow-x: auto;">
  <a href="print-queue.php?tab=in_production" class="sidebar-link <?= ($currentTab === 'in_production') ? 'active' : '' ?>" style="border-radius: 6px 6px 0 0; background: <?= ($currentTab === 'in_production') ? '#0f172a' : '#ffffff' ?>; color: <?= ($currentTab === 'in_production') ? '#ffffff' : '#475569' ?>; border: 1px solid var(--admin-border); border-bottom: none;">
    <span>All Active Production (<?= $counts['in_production'] ?>)</span>
  </a>

  <a href="print-queue.php?tab=ready" class="sidebar-link <?= ($currentTab === 'ready') ? 'active' : '' ?>" style="border-radius: 6px 6px 0 0; background: <?= ($currentTab === 'ready') ? '#0f172a' : '#ffffff' ?>; color: <?= ($currentTab === 'ready') ? '#ffffff' : '#475569' ?>; border: 1px solid var(--admin-border); border-bottom: none;">
    <span>1. Ready to Print (<?= $counts['ready'] ?>)</span>
  </a>

  <a href="print-queue.php?tab=printing" class="sidebar-link <?= ($currentTab === 'printing') ? 'active' : '' ?>" style="border-radius: 6px 6px 0 0; background: <?= ($currentTab === 'printing') ? '#0f172a' : '#ffffff' ?>; color: <?= ($currentTab === 'printing') ? '#ffffff' : '#475569' ?>; border: 1px solid var(--admin-border); border-bottom: none;">
    <span>2. In Printing (<?= $counts['printing'] ?>)</span>
  </a>

  <a href="print-queue.php?tab=qc_passed" class="sidebar-link <?= ($currentTab === 'qc_passed') ? 'active' : '' ?>" style="border-radius: 6px 6px 0 0; background: <?= ($currentTab === 'qc_passed') ? '#0f172a' : '#ffffff' ?>; color: <?= ($currentTab === 'qc_passed') ? '#ffffff' : '#475569' ?>; border: 1px solid var(--admin-border); border-bottom: none;">
    <span>3. Quality Checked (<?= $counts['qc_passed'] ?>)</span>
  </a>

  <a href="print-queue.php?tab=shipped" class="sidebar-link <?= ($currentTab === 'shipped') ? 'active' : '' ?>" style="border-radius: 6px 6px 0 0; background: <?= ($currentTab === 'shipped') ? '#0f172a' : '#ffffff' ?>; color: <?= ($currentTab === 'shipped') ? '#ffffff' : '#475569' ?>; border: 1px solid var(--admin-border); border-bottom: none;">
    <span>4. Dispatched / In Transit (<?= $counts['shipped'] ?>)</span>
  </a>
</div>

<!-- Print Queue Cards List -->
<?php if (empty($queueItems)): ?>
  <div class="admin-card">
    <div class="admin-card-body" style="text-align: center; padding: 3rem 1.5rem; color: var(--admin-text-muted);">
      <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin-bottom: 1rem; color: #94a3b8;"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
      <h3 style="font-size: 1.15rem; font-weight: 700; color: var(--admin-text-main); margin: 0 0 0.5rem 0;">Print Queue is Clear</h3>
      <p style="margin: 0;">No paid customer orders are currently in this production stage.</p>
    </div>
  </div>
<?php else: ?>
  <div class="print-queue-grid">
    <?php foreach ($queueItems as $item): ?>
      <div class="print-card">
        <!-- Customer Photo Media Column -->
        <div class="print-card-media">
          <?php if (!empty($item['design_id'])): ?>
            <a href="../view-upload.php?order_item_id=<?= (int) $item['order_item_id'] ?>" target="_blank" title="View customer photo full size">
              <img src="../view-upload.php?order_item_id=<?= (int) $item['order_item_id'] ?>" alt="Customer Photo" class="print-thumb">
            </a>
          <?php else: ?>
            <div class="print-thumb" style="display: flex; align-items: center; justify-content: center; font-size: 0.75rem; color: var(--admin-text-muted);">
              No Photo
            </div>
          <?php endif; ?>

          <span class="badge-status status-paid" style="font-size: 0.625rem;">PAID ORDER</span>
        </div>

        <!-- Specifications & Details Column -->
        <div class="print-card-details">
          <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
            <a href="order-details.php?id=<?= (int) $item['order_id'] ?>" class="print-order-ref">
              <?= e($item['order_number']) ?>
            </a>
            <span style="font-size: 0.8125rem; color: var(--admin-text-muted);">
              Customer: <strong><?= e($item['customer_name']) ?></strong> • Placed on <?= date('d M Y, h:i A', strtotime($item['order_date'])) ?>
            </span>
          </div>

          <h3 class="print-item-title"><?= e($item['product_name_snapshot']) ?></h3>

          <div class="print-specs">
            <span class="print-device-badge">BRAND: <?= e($item['phone_brand_snapshot']) ?></span>
            <span class="print-device-badge" style="background: var(--admin-primary, #173F32);">MODEL: <?= e($item['phone_model_snapshot']) ?></span>
            <span class="badge-status status-<?= e($item['order_status']) ?>">STATUS: <?= strtoupper(e($item['order_status'])) ?></span>
            <span style="font-size: 0.8125rem; color: #0f172a; font-weight: 700;">Qty: <?= (int) $item['quantity'] ?></span>
          </div>

          <?php if (!empty($item['original_filename'])): ?>
            <div style="font-size: 0.75rem; color: var(--admin-text-muted);">
              Customer File: <code><?= e($item['original_filename']) ?></code> (<?= format_file_size((int) $item['file_size']) ?>)
            </div>
          <?php endif; ?>

          <?php if ($item['order_status'] === 'shipped' && (!empty($item['courier_name']) || !empty($item['tracking_number']))): ?>
            <div style="font-size: 0.8125rem; color: #0369a1; font-weight: 600;">
              Dispatched with <strong><?= e($item['courier_name']) ?></strong> (Tracking: <code><?= e($item['tracking_number']) ?></code>)
            </div>
          <?php endif; ?>
        </div>

        <!-- Production Stage Actions Column -->
        <div class="print-actions">
          <?php if (!empty($item['design_id'])): ?>
            <a href="download-photo.php?order_item_id=<?= (int) $item['order_item_id'] ?>" class="secondary-btn btn-sm full-btn" style="color: var(--admin-primary, #173F32);">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
              <span>Download Photo</span>
            </a>
          <?php endif; ?>

          <a href="download-order-zip.php?order_id=<?= (int) $item['order_id'] ?>" class="secondary-btn btn-sm full-btn" title="Download all photos for this order">
            <span>Order ZIP</span>
          </a>

          <!-- Stage Advancement Buttons -->
          <?php if ($item['order_status'] === 'pending'): ?>
            <form method="POST" action="print-queue.php">
              <?= admin_csrf_field() ?>
              <input type="hidden" name="action" value="start_printing">
              <input type="hidden" name="order_id" value="<?= (int) $item['order_id'] ?>">
              <button type="submit" class="primary-btn btn-sm full-btn" style="background: var(--admin-primary, #173F32);">
                <span>Start Printing</span>
              </button>
            </form>
          <?php elseif ($item['order_status'] === 'processing'): ?>
            <form method="POST" action="print-queue.php">
              <?= admin_csrf_field() ?>
              <input type="hidden" name="action" value="pass_qc">
              <input type="hidden" name="order_id" value="<?= (int) $item['order_id'] ?>">
              <button type="submit" class="primary-btn btn-sm full-btn" style="background: #16a34a;">
                <span>Pass QC (Printed)</span>
              </button>
            </form>
          <?php elseif ($item['order_status'] === 'printed'): ?>
            <button type="button" class="primary-btn btn-sm full-btn" style="background: #0369a1;" onclick="openDispatchModal(<?= (int) $item['order_id'] ?>, '<?= e($item['order_number']) ?>')">
              <span>Dispatch / Ship</span>
            </button>
          <?php elseif ($item['order_status'] === 'shipped'): ?>
            <form method="POST" action="print-queue.php">
              <?= admin_csrf_field() ?>
              <input type="hidden" name="action" value="mark_delivered">
              <input type="hidden" name="order_id" value="<?= (int) $item['order_id'] ?>">
              <button type="submit" class="primary-btn btn-sm full-btn" style="background: #166534;">
                <span>Mark Delivered</span>
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Modal: Dispatch Order with Courier & Tracking -->
<div id="modal-dispatch" class="admin-modal-overlay">
  <div class="admin-modal">
    <div class="modal-header">
      <h3 class="modal-title" id="dispatch-modal-title">Dispatch Order</h3>
      <button type="button" class="modal-close-btn">&times;</button>
    </div>
    <form method="POST" action="print-queue.php" class="form-grid" novalidate>
      <?= admin_csrf_field() ?>
      <input type="hidden" name="action" value="dispatch_order">
      <input type="hidden" id="dispatch-order-id" name="order_id" value="">

      <div class="form-group">
        <label for="modal_courier_name" class="form-label">Courier Service Name <span class="label-required">*</span></label>
        <input type="text" id="modal_courier_name" name="courier_name" class="form-input" placeholder="e.g. Blue Dart, Delhivery, DTDC, India Post" required autofocus>
      </div>

      <div class="form-group">
        <label for="modal_tracking_number" class="form-label">Tracking Number / AWB <span class="label-required">*</span></label>
        <input type="text" id="modal_tracking_number" name="tracking_number" class="form-input" placeholder="e.g. BD123456789IN" required>
      </div>

      <div class="modal-footer">
        <button type="button" class="secondary-btn" data-modal-close>Cancel</button>
        <button type="submit" class="primary-btn"><span>Confirm Dispatch</span></button>
      </div>
    </form>
  </div>
</div>

<script>
function openDispatchModal(orderId, orderNumber) {
  document.getElementById('dispatch-order-id').value = orderId;
  document.getElementById('dispatch-modal-title').textContent = 'Dispatch Order ' + orderNumber;
  document.getElementById('modal-dispatch').classList.add('active');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

