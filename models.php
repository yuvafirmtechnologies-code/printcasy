<?php
/**
 * PRINTCASY - Brand-Specific Model Selection Page
 *
 * Displays all smartphone models for a chosen brand in a clean,
 * responsive compact grid. Clicking a model leads to compatible covers or customizer.
 *
 * Flow:
 * - Printed: brands.php?flow=printed -> models.php?brand=... -> covers.php?brand=...&model=...
 * - Custom: brands.php?flow=custom -> models.php?brand=... -> customize.php?brand=...&model=...
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
ensure_storage_directories();
enforce_feature_enabled('feature_model_selection', 'Phone model selection is currently disabled.');

// Flow mode: default to 'custom' (printed preserved for future use)
$flow = trim($_GET['flow'] ?? 'custom');
if ($flow !== 'printed') {
    $flow = 'custom';
}

// Retrieve requested brand
$brand = trim($_GET['brand'] ?? '');
if ($brand === '') {
    $savedPhone = function_exists('get_selected_phone') ? get_selected_phone() : null;
    if ($savedPhone && !empty($savedPhone['brand'])) {
        $brand = $savedPhone['brand'];
    }
}
$catalogue = load_phone_catalogue();
$allBrands = $catalogue['brands'];

// Case-insensitive match against catalogue brands
$matchedBrand = null;
if ($brand !== '') {
    foreach ($allBrands as $b) {
        if (strcasecmp($b, $brand) === 0) {
            $matchedBrand = $b;
            break;
        }
    }
}

// Fallback to brands page if no valid brand specified
if (!$matchedBrand) {
    header('Location: brands.php?flow=' . urlencode($flow));
    exit;
}

$savedPhone = function_exists('get_selected_phone') ? get_selected_phone() : null;
$models = get_phone_models($matchedBrand);
$totalModels = count($models);
$brandLogo = get_brand_logo_url($matchedBrand);

// Page Metadata
$pageTitle = ($flow === 'custom' ? 'Customize ' : '') . e($matchedBrand) . ' Phone Cases & Back Covers — Choose Your Model | PRINTCASY';
$pageDescription = "Browse compatible {$matchedBrand} phone models. Select your device for custom printed back covers.";

include __DIR__ . '/includes/header.php';
?>

  <main class="site-main model-selection-main">
    <div class="site-container">

      <!-- Top Navigation Row: Simple Back Button -->
      <div class="models-top-bar">
        <a href="brands.php?flow=<?= urlencode($flow) ?>" class="btn-back-brands" id="backToBrandsBtn">
          <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="15 18 9 12 15 6"></polyline>
          </svg>
          <span>Back to Brands</span>
        </a>
      </div>

      <!-- Selected Brand Header: Clean Brand Logo & Brand Name Only -->
      <header class="brand-selection-header">
        <div class="brand-identity-wrap">
          <div class="brand-logo-badge">
            <?php if ($brandLogo): ?>
              <img src="<?= e($brandLogo) ?>" alt="<?= e($matchedBrand) ?> Logo" class="brand-logo-img" loading="eager">
            <?php else: ?>
              <div class="brand-logo-monogram" aria-hidden="true">
                <span><?= e(mb_substr($matchedBrand, 0, 2)) ?></span>
              </div>
            <?php endif; ?>
          </div>

          <div class="brand-name-wrap">
            <h1 class="brand-page-title"><?= e($matchedBrand) ?> Models</h1>
          </div>
        </div>

        <!-- In-page Model Quick Search -->
        <div class="model-filter-input-wrap">
          <span class="filter-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="11" cy="11" r="8"></circle>
              <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
          </span>
          <input 
            type="text" 
            id="modelSearchFilter" 
            class="model-search-filter" 
            placeholder="Search <?= e($matchedBrand) ?> models..." 
            autocomplete="off"
            aria-label="Filter phone models"
          >
          <button type="button" id="clearFilterBtn" class="clear-filter-btn" style="display: none;" title="Clear filter">✕</button>
        </div>
      </header>

      <!-- Phone Models Clean List Section -->
      <section class="models-grid-section" id="modelsGridSection" aria-label="<?= e($matchedBrand) ?> phone models">
        <div class="models-grid pc-models-list" id="modelsGrid">
          <?php foreach ($models as $m): 
            $targetUrl = 'covers.php?brand=' . urlencode($matchedBrand) . '&model=' . urlencode($m) . '&flow=' . urlencode($flow);
            $isSelected = ($savedPhone && strcasecmp($savedPhone['brand'], $matchedBrand) === 0 && strcasecmp($savedPhone['model'], $m) === 0);
          ?>
            <a href="<?= e($targetUrl) ?>" 
               class="pc-model-row <?= $isSelected ? 'is-selected' : '' ?>" 
               data-model="<?= e(strtolower($m)) ?>" 
               data-brand="<?= e($matchedBrand) ?>"
               data-raw-model="<?= e($m) ?>"
               title="<?= $flow === 'custom' ? 'Customize cover for ' : 'View covers for ' ?><?= e($m) ?>"
            >
              <span class="pc-model-row-name"><?= e($m) ?></span>
              <span class="pc-model-row-arrow" aria-hidden="true">›</span>
            </a>
          <?php endforeach; ?>
        </div>

        <!-- Clean Empty State when searching -->
        <div class="models-empty-state" id="modelsEmptyState" style="display: none;">
          <div class="empty-state-icon" aria-hidden="true">🔍</div>
          <h3 class="empty-state-title">No matching <?= e($matchedBrand) ?> models</h3>
          <p class="empty-state-desc" id="emptyStateDesc">
            We couldn't find any <?= e($matchedBrand) ?> models matching "<span id="emptySearchTerm"></span>".
          </p>
          <button type="button" class="btn-reset-filters" id="resetModelSearchBtn">
            <span>Clear Search & Show All <?= e($matchedBrand) ?> Models</span>
          </button>
        </div>
      </section>

    </div>
  </main>

  <script>
  // Fast Client-Side Model Filtering
  document.addEventListener('DOMContentLoaded', function() {
    const filterInput = document.getElementById('modelSearchFilter');
    const clearBtn = document.getElementById('clearFilterBtn');
    const modelsGrid = document.getElementById('modelsGrid');
    const emptyState = document.getElementById('modelsEmptyState');
    const emptySearchTerm = document.getElementById('emptySearchTerm');
    const resetBtn = document.getElementById('resetModelSearchBtn');
    
    if (!filterInput || !modelsGrid) return;
    
    const cards = Array.from(modelsGrid.querySelectorAll('.pc-model-row'));

    function applyFilter() {
      const q = filterInput.value.trim().toLowerCase();
      clearBtn.style.display = q.length > 0 ? 'inline-flex' : 'none';
      let visibleCount = 0;

      cards.forEach(card => {
        const modelName = card.getAttribute('data-model') || '';
        const match = q === '' || modelName.includes(q);
        card.style.display = match ? '' : 'none';
        if (match) visibleCount++;
      });

      if (visibleCount === 0 && q.length > 0) {
        if (emptySearchTerm) emptySearchTerm.textContent = filterInput.value.trim();
        if (emptyState) emptyState.style.display = 'block';
        modelsGrid.style.display = 'none';
      } else {
        if (emptyState) emptyState.style.display = 'none';
        modelsGrid.style.display = 'grid';
      }
    }

    filterInput.addEventListener('input', applyFilter);
    if (clearBtn) {
      clearBtn.addEventListener('click', function() {
        filterInput.value = '';
        applyFilter();
        filterInput.focus();
      });
    }
    if (resetBtn) {
      resetBtn.addEventListener('click', function() {
        filterInput.value = '';
        applyFilter();
        filterInput.focus();
      });
    }
  });
  </script>

<?php
include __DIR__ . '/includes/footer.php';
?>
