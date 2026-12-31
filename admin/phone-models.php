<?php
/**
 * CoverCraft / PRINTCASY - Admin Phone Models Management (Phase 5)
 * With Model-Wise Back-Cover Type Compatibility (C1, C2, C3, C4)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin', 'product_manager']);
require_once __DIR__ . '/includes/catalogue_manager.php';

$error = '';
$pdo = getDB();

$catalogue = load_phone_catalogue(false);
$allBrands = $catalogue['brands'];
$selectedBrand = trim($_GET['brand'] ?? 'Apple');
if (!in_array($selectedBrand, $allBrands, true) && !empty($allBrands)) {
    $selectedBrand = $allBrands[0];
}
$activeCoverTypes = get_all_cover_types(true);
$allCoverTypes = get_all_cover_types(false);

// Handle Model Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        set_admin_flash('error', 'CSRF validation failed.');
        header("Location: phone-models.php?brand=" . urlencode($selectedBrand));
        exit;
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_model') {
            $brand = trim($_POST['brand'] ?? '');
            $modelName = trim($_POST['model_name'] ?? '');
            add_catalogue_model($brand, $modelName);

            // Sync to relational phone_models table and save compatibility
            $mRec = get_phone_model_record($brand, $modelName);
            if ($mRec) {
                $coverTypes = $_POST['cover_types'] ?? [];
                set_model_cover_compatibility((int) $mRec['id'], (array) $coverTypes);
            }

            set_admin_flash('success', "Model '{$modelName}' added to {$brand} with configured cover compatibility.");
            header("Location: phone-models.php?brand=" . urlencode($brand));
            exit;

        } elseif ($action === 'update_compatibility') {
            $modelId = (int) ($_POST['model_id'] ?? 0);
            $brand = trim($_POST['brand'] ?? $selectedBrand);
            $modelName = trim($_POST['model_name'] ?? '');

            if ($modelId <= 0 && $modelName !== '') {
                $mRec = get_phone_model_record($brand, $modelName);
                if ($mRec) {
                    $modelId = (int) $mRec['id'];
                }
            }

            if ($modelId > 0) {
                $coverTypes = $_POST['cover_types'] ?? [];
                set_model_cover_compatibility($modelId, (array) $coverTypes);
                set_admin_flash('success', "Cover type compatibility for '{$modelName}' updated successfully.");
            } else {
                set_admin_flash('error', "Could not find model record to update compatibility.");
            }
            header("Location: phone-models.php?brand=" . urlencode($brand));
            exit;

        } elseif ($action === 'bulk_compatibility') {
            $brand = trim($_POST['brand'] ?? $selectedBrand);
            $selectedModels = $_POST['selected_models'] ?? [];
            $coverTypes = $_POST['cover_types'] ?? [];
            if (!is_array($selectedModels) || empty($selectedModels)) {
                set_admin_flash('error', 'Please select at least one phone model for bulk compatibility update.');
            } else {
                $updatedCount = 0;
                foreach ($selectedModels as $mName) {
                    $mName = trim((string) $mName);
                    if ($mName === '') continue;
                    $mRec = get_phone_model_record($brand, $mName);
                    if ($mRec && set_model_cover_compatibility((int) $mRec['id'], (array) $coverTypes)) {
                        $updatedCount++;
                    }
                }
                set_admin_flash('success', "Updated cover compatibility for {$updatedCount} model(s) in {$brand}.");
            }
            header("Location: phone-models.php?brand=" . urlencode($brand));
            exit;

        } elseif ($action === 'rename_model') {
            $brand = trim($_POST['brand'] ?? '');
            $oldName = trim($_POST['old_model_name'] ?? '');
            $newName = trim($_POST['new_model_name'] ?? '');
            rename_catalogue_model($brand, $oldName, $newName);

            // Update database table
            $pdo->prepare("UPDATE `phone_models` SET `model_name` = :new WHERE `brand_name` = :b AND `model_name` = :old")
                ->execute([':new' => $newName, ':b' => $brand, ':old' => $oldName]);

            set_admin_flash('success', "Model renamed to '{$newName}'.");
            header("Location: phone-models.php?brand=" . urlencode($brand));
            exit;

        } elseif ($action === 'delete_model') {
            $brand = trim($_POST['brand'] ?? '');
            $modelName = trim($_POST['model_name'] ?? '');
            delete_catalogue_model($brand, $modelName);

            // Cascade delete from DB
            $pdo->prepare("DELETE FROM `phone_models` WHERE `brand_name` = :b AND `model_name` = :m")
                ->execute([':b' => $brand, ':m' => $modelName]);

            set_admin_flash('success', "Model '{$modelName}' removed from {$brand}.");
            header("Location: phone-models.php?brand=" . urlencode($brand));
            exit;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Reload catalogue models for selected brand
$models = get_phone_models($selectedBrand);

// Pre-fetch compatibility mappings from database in a single query
$stmtCompat = $pdo->prepare("
    SELECT pm.id, pm.model_name, pm.compatibility_configured, GROUP_CONCAT(mcc.cover_type_code ORDER BY mcc.product_id ASC, mcc.cover_type_code ASC SEPARATOR ',') AS codes
    FROM `phone_models` pm
    LEFT JOIN `model_cover_compatibility` mcc ON pm.id = mcc.model_id
    WHERE pm.brand_name = :b
    GROUP BY pm.id, pm.model_name, pm.compatibility_configured
");
$stmtCompat->execute([':b' => $selectedBrand]);
$compatMap = [];
$modelIdMap = [];
$configuredMap = [];
while ($row = $stmtCompat->fetch(PDO::FETCH_ASSOC)) {
    $codes = !empty($row['codes']) ? explode(',', $row['codes']) : [];
    $compatMap[$row['model_name']] = $codes;
    $modelIdMap[$row['model_name']] = (int) $row['id'];
    $configuredMap[$row['model_name']] = ((int) ($row['compatibility_configured'] ?? 0) === 1) || !empty($codes);
}

$configuredCount = 0;
$unconfiguredCount = 0;
foreach ($models as $m) {
    if (!empty($configuredMap[$m])) {
        $configuredCount++;
    } else {
        $unconfiguredCount++;
    }
}

// Search & configuration status filter
$searchQuery = trim($_GET['q'] ?? '');
$configFilter = trim($_GET['config_status'] ?? 'all');
if (!in_array($configFilter, ['all', 'unconfigured', 'configured'], true)) {
    $configFilter = 'all';
}

$filteredModels = array_filter($models, function($m) use ($searchQuery, $configFilter, $configuredMap) {
    if ($searchQuery !== '' && stripos($m, $searchQuery) === false) {
        return false;
    }
    $isConf = !empty($configuredMap[$m]);
    if ($configFilter === 'unconfigured' && $isConf) {
        return false;
    }
    if ($configFilter === 'configured' && !$isConf) {
        return false;
    }
    return true;
});

// Pagination (50 models per page)
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;
$totalCount = count($filteredModels);
$totalPages = max(1, (int) ceil($totalCount / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$paginatedModels = array_slice($filteredModels, $offset, $perPage);

$pageTitle = 'Phone Models — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<style>
.badge-cover-type-code {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 0.6875rem;
  font-weight: 800;
  padding: 2px 7px;
  border-radius: 4px;
  letter-spacing: 0.02em;
  background: #334155;
  color: #ffffff;
}
.badge-code-c1 { background: var(--admin-primary); color: #ffffff; }
.badge-code-c2 { background: #0284c7; color: #ffffff; }
.badge-code-c3 { background: #7c3aed; color: #ffffff; }
.badge-code-c4 { background: #b45309; color: #ffffff; }

.compat-checkbox-group {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  background: var(--admin-surface-subtle);
  border: 1px solid var(--admin-border);
  border-radius: 6px;
  padding: 0.75rem 1rem;
}
.compat-checkbox-item {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  font-size: 0.875rem;
  color: var(--admin-text-main);
  cursor: pointer;
}
.compat-checkbox-item input[type="checkbox"] {
  width: 16px;
  height: 16px;
  accent-color: var(--admin-primary);
  cursor: pointer;
}
.compat-code-tag {
  font-weight: 800;
  font-size: 0.75rem;
  padding: 1px 5px;
  border-radius: 3px;
}
</style>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Phone Models: <?= e($selectedBrand) ?></h1>
    <p>Manage smartphone models and configure dynamic back-cover compatibility (<?= $configuredCount ?> configured, <?= $unconfiguredCount ?> awaiting setup).</p>
  </div>
  <div class="page-header-actions">
    <button type="button" class="admin-btn admin-btn-secondary" onclick="openBulkCompatModal()">
      <span>Bulk Assign Compatibility</span>
    </button>
    <button type="button" class="admin-btn admin-btn-primary" data-modal-target="modal-add-model">
      <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
      <span>Add Model to <?= e($selectedBrand) ?></span>
    </button>
  </div>
</div>

<?php if (!empty($error)): ?>
  <div class="alert-box alert-error" role="alert" style="margin-bottom: 1.5rem;">
    <span class="alert-message"><?= e($error) ?></span>
  </div>
<?php endif; ?>

<!-- Filter & Brand Switcher Bar -->
<div class="filter-bar">
  <form method="GET" action="phone-models.php" style="display: flex; gap: 0.75rem; align-items: center; flex-wrap: wrap; width: 100%;">
    <div class="filter-group">
      <label for="brand-selector" class="admin-label">Brand:</label>
      <select id="brand-selector" name="brand" class="filter-select" onchange="this.form.submit()">
        <?php foreach ($allBrands as $b): ?>
          <option value="<?= e($b) ?>" <?= ($b === $selectedBrand) ? 'selected' : '' ?>><?= e($b) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="filter-group">
      <select name="config_status" class="filter-select" onchange="this.form.submit()" aria-label="Filter by compatibility status">
        <option value="all" <?= $configFilter === 'all' ? 'selected' : '' ?>>All Models (<?= count($models) ?>)</option>
        <option value="unconfigured" <?= $configFilter === 'unconfigured' ? 'selected' : '' ?>>Needs Setup (<?= $unconfiguredCount ?>)</option>
        <option value="configured" <?= $configFilter === 'configured' ? 'selected' : '' ?>>Configured (<?= $configuredCount ?>)</option>
      </select>
    </div>

    <input type="text" name="q" class="admin-input" placeholder="Search models (e.g. iPhone 15, Galaxy S24)..." value="<?= e($searchQuery) ?>" style="flex: 1 1 200px; min-width: 0; max-width: 280px;">
    <button type="submit" class="admin-btn admin-btn-secondary admin-btn-sm">Search</button>
    <?php if ($searchQuery !== '' || $configFilter !== 'all'): ?>
      <a href="phone-models.php?brand=<?= urlencode($selectedBrand) ?>" class="admin-btn admin-btn-secondary admin-btn-sm">Clear</a>
    <?php endif; ?>
  </form>
</div>

<!-- Models Table -->
<div class="admin-card">
  <div class="admin-card-header">
    <h2 class="admin-card-title"><?= e($selectedBrand) ?> Models (<?= $totalCount ?>)</h2>
    <span style="font-size: 0.75rem; color: var(--admin-text-muted);">
      Showing <?= $totalCount > 0 ? ($offset + 1) : 0 ?>–<?= min($offset + $perPage, $totalCount) ?> of <?= $totalCount ?>
    </span>
  </div>

  <div class="admin-table-responsive">
    <table class="admin-table" aria-label="Phone Models">
      <thead>
        <tr>
          <th style="width: 34px;"><input type="checkbox" id="selectAllModels" aria-label="Select all models on page" onclick="document.querySelectorAll('.model-row-check').forEach(c => c.checked = this.checked)"></th>
          <th>#</th>
          <th>Model Name</th>
          <th>Brand</th>
          <th>Supported Cover Types</th>
          <th style="text-align: right;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($paginatedModels)): ?>
          <tr>
            <td colspan="6" style="text-align: center; padding: 2rem; color: var(--admin-text-muted);">
              No models found under brand "<?= e($selectedBrand) ?>" <?= $searchQuery ? "matching '{$searchQuery}'" : '' ?>.
            </td>
          </tr>
        <?php else: ?>
          <?php 
          $idx = $offset + 1; 
          foreach ($paginatedModels as $model): 
            $codes = $compatMap[$model] ?? [];
            $isConf = !empty($configuredMap[$model]);
            $mId = $modelIdMap[$model] ?? 0;
            if ($mId <= 0) {
                $rec = get_phone_model_record($selectedBrand, $model);
                $mId = $rec ? (int) $rec['id'] : 0;
            }
          ?>
            <tr>
              <td><input type="checkbox" class="model-row-check" value="<?= e($model) ?>" aria-label="Select <?= e($model) ?>"></td>
              <td style="color: var(--admin-text-muted); font-size: 0.8125rem;"><?= $idx++ ?></td>
              <td>
                <strong style="font-size: 0.9375rem; color: var(--admin-text-main);"><?= e($model) ?></strong>
              </td>
              <td>
                <span class="badge-status status-active"><?= e($selectedBrand) ?></span>
              </td>
              <td>
                <?php if (empty($codes)): ?>
                  <?php if ($isConf): ?>
                    <span class="badge-status" style="background: #fef3c7; color: #92400e; font-size: 0.72rem; padding: 2px 7px;">
                      Configured: None
                    </span>
                  <?php else: ?>
                    <span class="badge-status" style="background: #f1f5f9; color: #64748b; font-size: 0.72rem; padding: 2px 7px;">
                      Needs Setup
                    </span>
                  <?php endif; ?>
                <?php else: ?>
                  <div style="display: flex; gap: 0.35rem; align-items: center; flex-wrap: wrap;">
                    <?php foreach ($codes as $code): ?>
                      <?php 
                        $cMeta = $allCoverTypes[$code] ?? null;
                        $cTitle = $cMeta ? ($code . ' – ' . $cMeta['name'] . ($cMeta['status'] !== 'active' ? ' (Inactive)' : '')) : $code;
                        $badgeClass = 'badge-code-' . strtolower($code);
                      ?>
                      <span class="badge-cover-type-code <?= e($badgeClass) ?>" title="<?= e($cTitle) ?>"><?= e($code) ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </td>
              <td style="text-align: right;">
                <div style="display: inline-flex; align-items: center; gap: 0.4rem;">
                  <!-- Configure Compatibility Action -->
                  <button type="button" class="primary-btn btn-sm" style="padding: 0.25rem 0.55rem; font-size: 0.75rem;" onclick="openCompatibilityModal(<?= (int)$mId ?>, '<?= addslashes(e($selectedBrand)) ?>', '<?= addslashes(e($model)) ?>', '<?= addslashes(implode(',', $codes)) ?>')">
                    <span>Compatibility</span>
                  </button>

                  <button type="button" class="secondary-btn btn-sm" style="padding: 0.25rem 0.55rem; font-size: 0.75rem;" onclick="promptRenameModel('<?= addslashes(e($selectedBrand)) ?>', '<?= addslashes(e($model)) ?>')">
                    <span>Rename</span>
                  </button>

                  <form method="POST" action="phone-models.php?brand=<?= urlencode($selectedBrand) ?>" style="display: inline;">
                    <?= admin_csrf_field() ?>
                    <input type="hidden" name="action" value="delete_model">
                    <input type="hidden" name="brand" value="<?= e($selectedBrand) ?>">
                    <input type="hidden" name="model_name" value="<?= e($model) ?>">
                    <button type="submit" class="secondary-btn btn-sm btn-confirm-delete" style="color: #dc2626; padding: 0.25rem 0.55rem; font-size: 0.75rem;" data-confirm-message="Delete model '<?= e($model) ?>' from <?= e($selectedBrand) ?>?">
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

  <!-- Pagination Controls -->
  <?php if ($totalPages > 1): ?>
    <div style="display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.5rem; border-top: 1px solid var(--admin-border);">
      <span style="font-size: 0.8125rem; color: var(--admin-text-muted);">
        Page <?= $page ?> of <?= $totalPages ?>
      </span>
      <div style="display: flex; gap: 0.5rem;">
        <?php if ($page > 1): ?>
          <a href="phone-models.php?brand=<?= urlencode($selectedBrand) ?>&page=<?= $page - 1 ?><?= $configFilter !== 'all' ? '&config_status=' . urlencode($configFilter) : '' ?><?= $searchQuery ? '&q=' . urlencode($searchQuery) : '' ?>" class="secondary-btn btn-sm">&laquo; Previous</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a href="phone-models.php?brand=<?= urlencode($selectedBrand) ?>&page=<?= $page + 1 ?><?= $configFilter !== 'all' ? '&config_status=' . urlencode($configFilter) : '' ?><?= $searchQuery ? '&q=' . urlencode($searchQuery) : '' ?>" class="secondary-btn btn-sm">Next &raquo;</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<!-- Modal: Add Model with Compatibility Selection -->
<div id="modal-add-model" class="admin-modal-overlay">
  <div class="admin-modal">
    <div class="modal-header">
      <h3 class="modal-title">Add Model to <?= e($selectedBrand) ?></h3>
      <button type="button" class="modal-close-btn">&times;</button>
    </div>
    <form method="POST" action="phone-models.php?brand=<?= urlencode($selectedBrand) ?>" class="form-grid" novalidate>
      <?= admin_csrf_field() ?>
      <input type="hidden" name="action" value="add_model">
      <input type="hidden" name="brand" value="<?= e($selectedBrand) ?>">

      <div class="form-group">
        <label for="model_name" class="form-label">Phone Model Name <span class="label-required">*</span></label>
        <input type="text" id="model_name" name="model_name" class="form-input" placeholder="e.g. iPhone 16 Pro Max, Pixel 9 Pro" required autofocus>
      </div>

      <div class="form-group">
        <label class="form-label">Supported Back-Cover Types</label>
        <div class="compat-checkbox-group">
          <?php if (empty($activeCoverTypes)): ?>
            <p style="font-size: 0.8rem; color: var(--admin-text-muted); margin: 0;">No active cover products found.</p>
          <?php else: ?>
            <?php foreach ($activeCoverTypes as $ct): ?>
              <label class="compat-checkbox-item">
                <input type="checkbox" name="cover_types[]" value="<?= e($ct['code']) ?>">
                <span class="compat-code-tag badge-code-<?= strtolower(e($ct['code'])) ?>"><?= e($ct['code']) ?></span>
                <span><?= e($ct['name']) ?></span>
              </label>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
        <p style="font-size: 0.72rem; color: var(--admin-text-muted); margin: 0.35rem 0 0 0;">
          Select which cover styles are engineered and physically available for this smartphone model.
        </p>
      </div>

      <div class="modal-footer">
        <button type="button" class="secondary-btn" data-modal-close>Cancel</button>
        <button type="submit" class="primary-btn"><span>Add Model</span></button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Configure Compatibility for Existing Model -->
<div id="modal-edit-compatibility" class="admin-modal-overlay">
  <div class="admin-modal">
    <div class="modal-header">
      <h3 class="modal-title">Configure Cover Types: <span id="compat_model_title_span" style="color: var(--admin-primary, #173F32);"></span></h3>
      <button type="button" class="modal-close-btn" onclick="closeCompatibilityModal()">&times;</button>
    </div>
    <form method="POST" action="phone-models.php?brand=<?= urlencode($selectedBrand) ?>" class="form-grid" novalidate>
      <?= admin_csrf_field() ?>
      <input type="hidden" name="action" value="update_compatibility">
      <input type="hidden" id="compat_model_id" name="model_id" value="">
      <input type="hidden" id="compat_brand" name="brand" value="<?= e($selectedBrand) ?>">
      <input type="hidden" id="compat_model_name" name="model_name" value="">

      <div class="form-group">
        <label class="form-label">Supported Cover Types for this Model</label>
        <div class="compat-checkbox-group">
          <?php if (empty($activeCoverTypes)): ?>
            <p style="font-size: 0.8rem; color: var(--admin-text-muted); margin: 0;">No active cover products found.</p>
          <?php else: ?>
            <?php foreach ($activeCoverTypes as $ct): ?>
              <label class="compat-checkbox-item">
                <input type="checkbox" class="compat-modal-checkbox" name="cover_types[]" value="<?= e($ct['code']) ?>">
                <span class="compat-code-tag badge-code-<?= strtolower(e($ct['code'])) ?>"><?= e($ct['code']) ?></span>
                <span><?= e($ct['name']) ?></span>
              </label>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
        <p style="font-size: 0.72rem; color: var(--admin-text-muted); margin: 0.35rem 0 0 0;">
          Only checked cover types will be shown to customers when this phone model is selected.
        </p>
      </div>

      <div class="modal-footer">
        <button type="button" class="secondary-btn" onclick="closeCompatibilityModal()">Cancel</button>
        <button type="submit" class="primary-btn"><span>Save Compatibility</span></button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Bulk Assign Compatibility -->
<div id="modal-bulk-compatibility" class="admin-modal-overlay">
  <div class="admin-modal">
    <div class="modal-header">
      <h3 class="modal-title">Bulk Assign Compatibility (<span id="bulk_selected_count">0</span> models)</h3>
      <button type="button" class="modal-close-btn" onclick="closeBulkCompatModal()">&times;</button>
    </div>
    <form method="POST" action="phone-models.php?brand=<?= urlencode($selectedBrand) ?>" id="bulk-compat-form" class="form-grid" novalidate>
      <?= admin_csrf_field() ?>
      <input type="hidden" name="action" value="bulk_compatibility">
      <input type="hidden" name="brand" value="<?= e($selectedBrand) ?>">
      <div id="bulk_selected_models_inputs"></div>

      <div class="form-group">
        <label class="form-label">Assign Cover Types to Selected Models</label>
        <div class="compat-checkbox-group">
          <?php foreach ($activeCoverTypes as $ct): ?>
            <label class="compat-checkbox-item">
              <input type="checkbox" name="cover_types[]" value="<?= e($ct['code']) ?>">
              <span class="compat-code-tag badge-code-<?= strtolower(e($ct['code'])) ?>"><?= e($ct['code']) ?></span>
              <span><?= e($ct['name']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <p style="font-size: 0.72rem; color: var(--admin-text-muted); margin: 0.35rem 0 0 0;">
          This will set the selected cover types for all checked models on this page.
        </p>
      </div>

      <div class="modal-footer">
        <button type="button" class="secondary-btn" onclick="closeBulkCompatModal()">Cancel</button>
        <button type="submit" class="primary-btn"><span>Apply to Selected</span></button>
      </div>
    </form>
  </div>
</div>

<!-- Hidden Rename Form for JS prompt -->
<form id="rename-model-form" method="POST" action="phone-models.php?brand=<?= urlencode($selectedBrand) ?>" style="display: none;">
  <?= admin_csrf_field() ?>
  <input type="hidden" name="action" value="rename_model">
  <input type="hidden" id="rename_brand_input" name="brand" value="">
  <input type="hidden" id="rename_old_model_input" name="old_model_name" value="">
  <input type="hidden" id="rename_new_model_input" name="new_model_name" value="">
</form>

<script>
function promptRenameModel(brand, oldModelName) {
  const newName = prompt("Rename model '" + oldModelName + "' to:", oldModelName);
  if (newName && newName.trim() !== "" && newName.trim() !== oldModelName) {
    document.getElementById('rename_brand_input').value = brand;
    document.getElementById('rename_old_model_input').value = oldModelName;
    document.getElementById('rename_new_model_input').value = newName.trim();
    document.getElementById('rename-model-form').submit();
  }
}

function openCompatibilityModal(modelId, brand, modelName, currentCodesStr) {
  document.getElementById('compat_model_id').value = modelId;
  document.getElementById('compat_brand').value = brand;
  document.getElementById('compat_model_name').value = modelName;
  document.getElementById('compat_model_title_span').textContent = modelName;

  const currentCodes = currentCodesStr ? currentCodesStr.split(',').map(c => c.trim().toUpperCase()) : [];
  document.querySelectorAll('.compat-modal-checkbox').forEach(cb => {
    cb.checked = currentCodes.includes(cb.value.toUpperCase());
  });

  const modal = document.getElementById('modal-edit-compatibility');
  if (modal) {
    modal.classList.add('active');
  }
}

function closeCompatibilityModal() {
  const modal = document.getElementById('modal-edit-compatibility');
  if (modal) {
    modal.classList.remove('active');
  }
}

function openBulkCompatModal() {
  const checked = Array.from(document.querySelectorAll('.model-row-check:checked'));
  if (!checked.length) {
    alert('Please select at least one phone model using the checkboxes in the table.');
    return;
  }
  const container = document.getElementById('bulk_selected_models_inputs');
  container.innerHTML = '';
  checked.forEach(cb => {
    const inp = document.createElement('input');
    inp.type = 'hidden';
    inp.name = 'selected_models[]';
    inp.value = cb.value;
    container.appendChild(inp);
  });
  document.getElementById('bulk_selected_count').textContent = checked.length;
  const modal = document.getElementById('modal-bulk-compatibility');
  if (modal) modal.classList.add('active');
}

function closeBulkCompatModal() {
  const modal = document.getElementById('modal-bulk-compatibility');
  if (modal) modal.classList.remove('active');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
