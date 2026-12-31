<?php
/**
 * PRINTCASY - Admin Phone Brands Management (Phase 4)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin', 'product_manager']);
require_once __DIR__ . '/includes/catalogue_manager.php';

$error = '';

// Handle Brand Actions before any headers or HTML are sent
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header('Location: phone-brands.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_brand') {
            $brandName = trim($_POST['brand_name'] ?? '');
            add_catalogue_brand($brandName);
            set_admin_flash('success', "Brand '{$brandName}' added successfully.");
            header('Location: phone-brands.php');
            exit;
        } elseif ($action === 'rename_brand') {
            $oldName = trim($_POST['old_name'] ?? '');
            $newName = trim($_POST['new_name'] ?? '');
            rename_catalogue_brand($oldName, $newName);
            set_admin_flash('success', "Brand '{$oldName}' renamed to '{$newName}'.");
            header('Location: phone-brands.php');
            exit;
        } elseif ($action === 'delete_brand') {
            $brandName = trim($_POST['brand_name'] ?? '');
            delete_catalogue_brand($brandName);
            set_admin_flash('success', "Brand '{$brandName}' and its models deleted.");
            header('Location: phone-brands.php');
            exit;
        } elseif ($action === 'toggle_brand_visibility') {
            $brandName = trim((string) ($_POST['brand_name'] ?? ''));
            $nextActive = ((string) ($_POST['is_active'] ?? '0') === '1');
            if ($brandName === '') {
                set_admin_flash('error', 'Invalid brand specified.');
            } else {
                set_brand_visibility($brandName, $nextActive);
                $stateLabel = $nextActive ? 'Active (visible on storefront)' : 'Inactive (hidden from storefront)';
                log_admin_audit('brand_visibility_toggled', 'phone_brand', $brandName, $stateLabel);
                set_admin_flash('success', "Brand '{$brandName}' is now {$stateLabel}.");
            }
            $qs = [];
            if (!empty($_POST['return_q'])) $qs['q'] = trim((string) $_POST['return_q']);
            if (!empty($_POST['return_status']) && $_POST['return_status'] !== 'all') $qs['status'] = trim((string) $_POST['return_status']);
            header('Location: phone-brands.php' . (!empty($qs) ? '?' . http_build_query($qs) : ''));
            exit;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Load all catalogue brands (including inactive) and visibility map
$catalogue = load_phone_catalogue(false);
$allBrands = $catalogue['brands'];
$modelsData = $catalogue['models'];
$brandVisMap = get_brand_visibility_map();

// Search & Status filter
$searchQuery = trim($_GET['q'] ?? '');
$statusFilter = in_array($_GET['status'] ?? 'all', ['all', 'active', 'inactive'], true) ? ($_GET['status'] ?? 'all') : 'all';
$filteredBrands = array_filter($allBrands, function($b) use ($searchQuery, $statusFilter, $brandVisMap) {
    if ($searchQuery !== '' && stripos($b, $searchQuery) === false) {
        return false;
    }
    $isActive = $brandVisMap[strtolower(trim($b))] ?? true;
    if ($statusFilter === 'active' && !$isActive) return false;
    if ($statusFilter === 'inactive' && $isActive) return false;
    return true;
});

$pageTitle = 'Phone Brands — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Phone Brands Catalogue</h1>
    <p>Manage smartphone manufacturers and supported phone device brands.</p>
  </div>
  <div class="page-header-actions">
    <button type="button" class="admin-btn admin-btn-primary" data-modal-target="modal-add-brand">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
      <span>Add New Brand</span>
    </button>
  </div>
</div>

<?php if (!empty($error)): ?>
  <div class="alert-box alert-error" role="alert" style="margin-bottom: 1.5rem;">
    <span class="alert-message"><?= e($error) ?></span>
  </div>
<?php endif; ?>

<!-- Search & Status Filter Bar -->
<div class="filter-bar">
  <form method="GET" action="phone-brands.php" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: center; width: 100%;">
    <input type="text" name="q" class="admin-input" placeholder="Search brands (e.g. Apple, Samsung, OnePlus)..." value="<?= e($searchQuery) ?>" style="flex: 1 1 200px; min-width: 0; max-width: 360px;">
    <select name="status" class="filter-select" onchange="this.form.submit()" aria-label="Filter by visibility">
      <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Brands</option>
      <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active Only</option>
      <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive Only</option>
    </select>
    <button type="submit" class="admin-btn admin-btn-secondary admin-btn-sm">Search</button>
    <?php if ($searchQuery !== '' || $statusFilter !== 'all'): ?>
      <a href="phone-brands.php" class="admin-btn admin-btn-secondary admin-btn-sm">Clear</a>
    <?php endif; ?>
  </form>
</div>

<!-- Brands Table -->
<div class="admin-card">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Phone Brands (<?= count($filteredBrands) ?> of <?= count($allBrands) ?>)</h2>
    <span style="font-size: 0.75rem; color: var(--admin-text-muted);">Atomic file backup created on every update</span>
  </div>

  <div class="admin-table-responsive">
    <table class="admin-table" aria-label="Phone Brands">
      <thead>
        <tr>
          <th>#</th>
          <th>Brand Name</th>
          <th>Available Models</th>
          <th>Visibility</th>
          <th style="text-align: right;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($filteredBrands)): ?>
          <tr>
            <td colspan="5" style="text-align: center; padding: 2rem; color: var(--admin-text-muted);">
              No brands match your current filter.
            </td>
          </tr>
        <?php else: ?>
          <?php $idx = 1; foreach ($filteredBrands as $brand): ?>
            <?php
              $modelCount = count($modelsData[$brand] ?? []);
              $isBrandActive = $brandVisMap[strtolower(trim($brand))] ?? true;
            ?>
            <tr>
              <td style="color: var(--admin-text-muted); font-size: 0.8125rem;"><?= $idx++ ?></td>
              <td>
                <strong style="font-size: 0.9375rem;"><?= e($brand) ?></strong>
              </td>
              <td>
                <span class="badge-status status-active">
                  <?= $modelCount ?> model<?= $modelCount !== 1 ? 's' : '' ?>
                </span>
              </td>
              <td>
                <form method="POST" action="phone-brands.php" style="display: inline-flex; align-items: center; gap: 0.5rem;">
                  <?= admin_csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_brand_visibility">
                  <input type="hidden" name="brand_name" value="<?= e($brand) ?>">
                  <input type="hidden" name="return_q" value="<?= e($searchQuery) ?>">
                  <input type="hidden" name="return_status" value="<?= e($statusFilter) ?>">
                  <input type="hidden" name="is_active" value="<?= $isBrandActive ? '0' : '1' ?>">
                  <label class="admin-toggle" title="<?= $isBrandActive ? 'Click to hide brand from storefront' : 'Click to show brand on storefront' ?>">
                    <input type="checkbox" <?= $isBrandActive ? 'checked' : '' ?> onchange="this.form.submit()" aria-label="Toggle visibility for <?= e($brand) ?>">
                    <span class="admin-toggle-track"></span>
                  </label>
                  <span class="badge-status <?= $isBrandActive ? 'status-active' : 'status-inactive' ?>">
                    <?= $isBrandActive ? 'Active' : 'Inactive' ?>
                  </span>
                </form>
              </td>
              <td style="text-align: right;">
                <div style="display: inline-flex; align-items: center; gap: 0.5rem;">
                  <a href="phone-models.php?brand=<?= urlencode($brand) ?>" class="admin-btn admin-btn-secondary admin-btn-sm" style="color: var(--admin-primary);">
                    <span>Manage Models</span>
                  </a>

                  <!-- Rename Form Trigger -->
                  <button type="button" class="admin-btn admin-btn-secondary admin-btn-sm" onclick="promptRename('<?= addslashes(e($brand)) ?>')">
                    <span>Rename</span>
                  </button>

                  <form method="POST" action="phone-brands.php" style="display: inline;">
                    <?= admin_csrf_field() ?>
                    <input type="hidden" name="action" value="delete_brand">
                    <input type="hidden" name="brand_name" value="<?= e($brand) ?>">
                    <button type="submit" class="admin-btn admin-btn-danger admin-btn-sm btn-confirm-delete" data-confirm-message="Delete brand '<?= e($brand) ?>' and all its <?= $modelCount ?> models?">
                      <span>Delete</span>
                    </button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal: Add Brand -->
<div id="modal-add-brand" class="admin-modal-overlay">
  <div class="admin-modal">
    <div class="modal-header">
      <h3 class="modal-title">Add New Phone Brand</h3>
      <button type="button" class="modal-close-btn">&times;</button>
    </div>
    <form method="POST" action="phone-brands.php" class="form-grid" novalidate>
      <?= admin_csrf_field() ?>
      <input type="hidden" name="action" value="add_brand">

      <div class="form-group">
        <label for="brand_name" class="form-label">Brand Name <span class="label-required">*</span></label>
        <input type="text" id="brand_name" name="brand_name" class="form-input" placeholder="e.g. Google, Nothing, Motorola" required autofocus>
      </div>

      <div class="modal-footer">
        <button type="button" class="admin-btn admin-btn-secondary" data-modal-close>Cancel</button>
        <button type="submit" class="admin-btn admin-btn-primary"><span>Add Brand</span></button>
      </div>
    </form>
  </div>
</div>

<!-- Hidden Rename Form for JS prompt -->
<form id="rename-form" method="POST" action="phone-brands.php" style="display: none;">
  <?= admin_csrf_field() ?>
  <input type="hidden" name="action" value="rename_brand">
  <input type="hidden" id="rename_old_name" name="old_name" value="">
  <input type="hidden" id="rename_new_name" name="new_name" value="">
</form>

<script>
function promptRename(oldName) {
  const newName = prompt("Rename brand '" + oldName + "' to:", oldName);
  if (newName && newName.trim() !== "" && newName.trim() !== oldName) {
    document.getElementById('rename_old_name').value = oldName;
    document.getElementById('rename_new_name').value = newName.trim();
    document.getElementById('rename-form').submit();
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

