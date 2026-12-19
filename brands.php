<?php
/**
 * PRINTCASY - Phone Brand Selection Page
 *
 * Flow Step:
 * 1. Printed Workflow: Homepage -> Printed Covers -> Select Brand (this page) -> Select Model -> Browse Designs
 * 2. Custom Workflow: Homepage -> Customize Cover -> Select Brand (this page) -> Select Model -> Upload Photo
 *
 * Displays all supported smartphone brands in a clean, high-performance responsive grid.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
ensure_storage_directories();
enforce_feature_enabled('feature_brand_selection', 'Phone brand selection is currently disabled.');

// Retrieve flow mode: default to 'custom' (printed preserved for future use)
$flow = trim($_GET['flow'] ?? 'custom');
if ($flow !== 'printed') {
    $flow = 'custom';
}

// Retrieve optional search query parameter
$searchQuery = trim($_GET['q'] ?? '');

// Load phone catalogue data
$catalogue = load_phone_catalogue();
$allBrands = $catalogue['brands'] ?? [];

// If user performed search, filter brands
$displayBrands = $allBrands;
if ($searchQuery !== '') {
    $displayBrands = array_filter($allBrands, function($b) use ($searchQuery) {
        return mb_stripos($b, $searchQuery) !== false;
    });
} else {
    // Sort brands so popular brands appear first, followed by remaining alphabetically
    $popular = get_popular_brands();
    $popularMap = array_flip(array_map('strtolower', $popular));

    usort($displayBrands, function($a, $b) use ($popularMap) {
        $aLower = strtolower($a);
        $bLower = strtolower($b);
        $aPop = $popularMap[$aLower] ?? 999;
        $bPop = $popularMap[$bLower] ?? 999;
        if ($aPop !== $bPop) {
            return $aPop <=> $bPop;
        }
        return strcasecmp($a, $b);
    });
}

$pageTitle = ($flow === 'custom' ? 'Customize Phone Cover — Select Your Brand' : 'Printed Back Covers — Select Your Brand') . ' | PRINTCASY';
$pageDescription = 'Choose your smartphone brand to browse precision-fit back covers and custom phone cases for 30+ brands.';

include __DIR__ . '/includes/header.php';
?>

  <main class="site-main brands-page-main">
    <div class="site-container">

      <!-- Clean Header & Instant Brand Search -->
      <header class="brands-flow-header" style="margin-bottom: 1.25rem;">
        <h1 class="brands-flow-title" style="margin-bottom: 0.75rem;">Select Your Phone Brand</h1>
        <div class="model-filter-input-wrap" style="max-width: 440px; margin: 0 auto;">
          <span class="filter-icon" aria-hidden="true">🔎</span>
          <input
            type="search"
            id="brandSearchFilter"
            class="model-search-filter"
            placeholder="Search brand (e.g. Apple, Samsung, OnePlus)..."
            autocomplete="off"
            aria-label="Search phone brands"
          >
        </div>
      </header>

      <!-- Brands Catalogue Grid -->
      <section class="brands-grid-section" aria-label="Smartphone Brands">
        <?php if (!empty($displayBrands)): ?>
          <div class="brands-catalogue-grid pc-brands-grid" id="brandsCatalogueGrid">
            <?php foreach ($displayBrands as $brandName): ?>
              <?php 
                $logoUrl = get_brand_logo_url($brandName);
                $brandLink = 'models.php?brand=' . urlencode($brandName) . '&flow=' . urlencode($flow);
              ?>
              <a href="<?= e($brandLink) ?>" class="brand-card pc-brand-card" data-brand-name="<?= e(strtolower($brandName)) ?>" title="Select <?= e($brandName) ?>">
                <div class="brand-card-logo-wrap">
                  <?php if ($logoUrl): ?>
                    <img src="<?= e($logoUrl) ?>" alt="<?= e($brandName) ?>" class="brand-card-logo" loading="lazy">
                  <?php else: ?>
                    <div class="brand-avatar-fallback"><?= e(substr($brandName, 0, 2)) ?></div>
                  <?php endif; ?>
                </div>
                <div class="brand-card-info">
                  <h2 class="brand-card-name"><?= e($brandName) ?></h2>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
          <script>
          (function(){
            const input = document.getElementById('brandSearchFilter');
            const cards = document.querySelectorAll('#brandsCatalogueGrid .pc-brand-card');
            if (!input || !cards.length) return;
            input.addEventListener('input', function() {
              const q = this.value.trim().toLowerCase();
              cards.forEach(c => {
                const name = c.getAttribute('data-brand-name') || '';
                c.style.display = (q === '' || name.includes(q)) ? '' : 'none';
              });
            });
          })();
          </script>
        <?php else: ?>
          <div class="no-brands-found-card">
            <div class="no-brands-icon" aria-hidden="true">📱</div>
            <h2>No brands found matching "<?= e($searchQuery) ?>"</h2>
            <p>Please check the spelling or view all 30+ supported brands.</p>
            <a href="brands.php?flow=<?= urlencode($flow) ?>" class="primary-btn">
              <span>View All Brands</span>
            </a>
          </div>
        <?php endif; ?>
      </section>

    </div>
  </main>

<?php
include __DIR__ . '/includes/footer.php';
?>
