<?php
/**
 * PRINTCASY - Mobile Cover Store
 * Homepage - Editorial Lifestyle E-Commerce Experience
 *
 * Visual & Functional Hierarchy:
 * 1. Editorial Hero Header (Headline, Subhead, Quality Metrics)
 * 2. Interactive Dual Experience Cards (Printed Designs vs Customize Your Case)
 * 3. Shop by Phone Brand Showcase (Popular brands with verified model count)
 * 4. Signature Cover Types & Materials (C1-C4 live pricing & specifications)
 * 5. Editorial Craftsmanship & Trust Section
 * 6. Smart Device Detection Modal Popup
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
ensure_storage_directories();

// Retrieve optional search query parameter (used by header search form submission)
$searchQuery = trim($_GET['q'] ?? '');

// Load phone catalogue data dynamically from system
$catalogue = load_phone_catalogue();
$allBrands = $catalogue['brands'] ?? [];

// If user performed a search via the header search bar, filter brands and models
$searchResults = null;
if ($searchQuery !== '') {
    $searchResults = [
        'brands' => [],
        'models' => [],
    ];
    
    // Check brands
    foreach ($allBrands as $b) {
        if (mb_stripos($b, $searchQuery) !== false) {
            $searchResults['brands'][] = [
                'name' => $b,
                'logo' => get_brand_logo_url($b),
                'model_count' => count(get_phone_models($b)),
            ];
        }
    }
    
    // Check models across all brands
    foreach ($allBrands as $b) {
        $brandModels = get_phone_models($b);
        foreach ($brandModels as $m) {
            if (mb_stripos($m, $searchQuery) !== false) {
                $searchResults['models'][] = [
                    'brand' => $b,
                    'model' => $m,
                    'url'   => 'covers.php?brand=' . urlencode($b) . '&model=' . urlencode($m) . '&flow=custom',
                ];
                if (count($searchResults['models']) >= 30) {
                    break 2;
                }
            }
        }
    }
}

$pageTitle = 'PRINTCASY — Your Style. Your Case. | Custom Mobile Back Covers';
$pageDescription = 'Create personalized custom mobile back covers with your own photos for 30+ smartphone brands.';

include __DIR__ . '/includes/header.php';
?>

  <main class="site-main homepage-editorial-main">

    <?php if ($searchQuery !== '' && $searchResults !== null): ?>
      <!-- ================================================================= -->
      <!-- SEARCH RESULTS VIEW (When query submitted via header search)      -->
      <!-- ================================================================= -->
      <section class="search-results-section">
        <div class="site-container">
          <div class="search-results-header">
            <span class="catalog-kicker">Search Results</span>
            <h1 class="search-results-title">
              Results for "<em><?= e($searchQuery) ?></em>"
            </h1>
            <p class="search-results-subtitle">
              Found <?= count($searchResults['brands']) ?> <?= count($searchResults['brands']) === 1 ? 'brand' : 'brands' ?> and <?= count($searchResults['models']) ?> <?= count($searchResults['models']) === 1 ? 'model' : 'models' ?>.
            </p>
            <div class="search-reset-row">
              <a href="index.php" class="secondary-btn clear-search-action-btn">✕ Back to Home</a>
            </div>
          </div>

          <?php if (!empty($searchResults['brands'])): ?>
            <div class="search-group">
              <h2 class="search-group-title">Matching Phone Brands</h2>
              <div class="brands-catalogue-grid">
                <?php foreach ($searchResults['brands'] as $b): ?>
                  <a href="models.php?brand=<?= urlencode($b['name']) ?>&flow=custom" class="brand-card" title="Customize <?= e($b['name']) ?> phone covers">
                    <div class="brand-card-logo-wrap">
                      <?php if (!empty($b['logo'])): ?>
                        <img src="<?= e($b['logo']) ?>" alt="<?= e($b['name']) ?> Logo" class="brand-card-logo" loading="lazy">
                      <?php else: ?>
                        <div class="brand-avatar-fallback"><?= e(substr($b['name'], 0, 2)) ?></div>
                      <?php endif; ?>
                    </div>
                    <div class="brand-card-info">
                      <h3 class="brand-card-name"><?= e($b['name']) ?></h3>
                      <span class="brand-models-count"><?= $b['model_count'] ?> models</span>
                    </div>
                  </a>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>

          <?php if (!empty($searchResults['models'])): ?>
            <div class="search-group">
              <h2 class="search-group-title">Matching Phone Models</h2>
              <div class="search-models-grid">
                <?php foreach ($searchResults['models'] as $m): ?>
                  <a href="<?= e($m['url']) ?>" class="search-model-card">
                    <div class="model-badge-icon">
                      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect>
                        <line x1="12" y1="18" x2="12.01" y2="18"></line>
                      </svg>
                    </div>
                    <div class="search-model-details">
                      <span class="search-model-brand"><?= e($m['brand']) ?></span>
                      <strong class="search-model-name"><?= e($m['model']) ?></strong>
                    </div>
                    <span class="model-action-chip">Customize →</span>
                  </a>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>

          <?php if (empty($searchResults['brands']) && empty($searchResults['models'])): ?>
            <div class="empty-search-state">
              <div class="empty-icon" aria-hidden="true">🔍</div>
              <h2>No phones found for "<?= e($searchQuery) ?>"</h2>
              <p>We couldn't find any brands or models matching your search. Please check the spelling or browse our collections below.</p>
              <div class="empty-actions">
                <a href="brands.php?flow=custom" class="primary-btn"><span>Browse All Phone Brands</span></a>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </section>

    <?php else: ?>

      <?php if (is_feature_enabled('feature_promo_banner', true)): ?>
      <!-- ================================================================= -->
      <!-- 1. CUSTOMIZE PROMOTIONAL BANNER (Clean Blue & White)              -->
      <!-- ================================================================= -->
      <section class="pc-home-hero-section" aria-label="Customize Your Phone Cover">
        <div class="site-container">
          <a href="<?= e(site_setting('hero_cta_link', 'brands.php?flow=custom')) ?>" class="pc-hero-banner" id="bannerCustom" aria-label="Customize Now - Turn your favourite photo into a personalised phone case">
            <div class="pc-hero-banner-content">
              <span class="pc-hero-kicker"><?= e(site_setting('hero_kicker', 'PRINTCASY • YOUR STYLE YOUR CASE')) ?></span>
              <div class="pc-hero-banner-media">
                <img 
                  src="assets/images/Customise%20Your%20Phone%20Case.png" 
                  alt="PRINTCASY Custom Phone Case" 
                  class="pc-hero-img"
                  loading="eager"
                >
              </div>
              <span class="pc-hero-cta">
                <span><?= e(site_setting('hero_cta_text', 'CUSTOMIZE NOW')) ?></span>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <line x1="5" y1="12" x2="19" y2="12"></line>
                  <polyline points="12 5 19 12 12 19"></polyline>
                </svg>
              </span>
            </div>
          </a>
        </div>
      </section>
      <?php endif; ?>

    <?php endif; ?>

  </main>

<?php
include __DIR__ . '/includes/footer.php';
?>
