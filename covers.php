<?php
/**
 * PRINTCASY - Compatible Cover Types Selection Page (Phase 5)
 *
 * Flow: Select Brand -> Select Phone Model -> Select Cover Type -> Select Available Designs
 *
 * Displays ONLY the cover types assigned and compatible with the selected smartphone model.
 * Hides unsupported types completely. If none configured, displays a clear message.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
ensure_storage_directories();
enforce_feature_enabled('feature_cover_selection', 'Cover selection is currently disabled.');

// Flow mode: default to 'custom' (printed preserved for future use)
$flow = trim($_GET['flow'] ?? 'custom');
if ($flow !== 'printed') {
    $flow = 'custom';
}

// Retrieve requested brand and model
$brand = trim($_GET['brand'] ?? '');
$model = trim($_GET['model'] ?? '');

// If not provided in URL, fallback to stored session/cookie selection
if ($brand === '' || $model === '') {
    $storedPhone = get_selected_phone();
    if ($storedPhone) {
        if ($brand === '') $brand = $storedPhone['brand'];
        if ($model === '') $model = $storedPhone['model'];
    }
}

$catalogue = load_phone_catalogue();
$allBrands = $catalogue['brands'];

// Case-insensitive match for brand
$matchedBrand = null;
if ($brand !== '') {
    foreach ($allBrands as $b) {
        if (strcasecmp($b, $brand) === 0) {
            $matchedBrand = $b;
            break;
        }
    }
}

if (!$matchedBrand) {
    header('Location: brands.php?flow=' . urlencode($flow));
    exit;
}

// Case-insensitive match for model
$brandModels = get_phone_models($matchedBrand);
$matchedModel = null;
if ($model !== '') {
    foreach ($brandModels as $m) {
        if (strcasecmp($m, $model) === 0) {
            $matchedModel = $m;
            break;
        }
    }
    // Flexible fallback: match without brand prefix or partial match
    if (!$matchedModel) {
        $cleanModel = strtolower(trim(str_ireplace($matchedBrand, '', $model)));
        foreach ($brandModels as $m) {
            $cleanM = strtolower(trim(str_ireplace($matchedBrand, '', $m)));
            if ($cleanM !== '' && ($cleanM === $cleanModel || str_contains(strtolower($m), strtolower($model)))) {
                $matchedModel = $m;
                break;
            }
        }
    }
}

// Fallback to first model if specified model not found
if (!$matchedModel && !empty($brandModels)) {
    $matchedModel = $brandModels[0];
} elseif (!$matchedModel) {
    header('Location: models.php?brand=' . urlencode($matchedBrand) . '&flow=' . urlencode($flow));
    exit;
}

// Persist confirmed selection in session & cookie for subsequent pages
set_selected_phone($matchedBrand, $matchedModel);

// Clean display device name without duplicate brand prefix
$displayDeviceName = (stripos($matchedModel, $matchedBrand) === 0) ? $matchedModel : ($matchedBrand . ' ' . $matchedModel);

// Retrieve MODEL-WISE compatible cover types from database
$compatibleCoverTypes = get_model_compatible_cover_types_by_name($matchedBrand, $matchedModel);
$totalCovers = count($compatibleCoverTypes);

// Brand logo
$brandLogo = get_brand_logo_url($matchedBrand);

// Page Metadata
$pageTitle = 'Select Cover Type for ' . e($displayDeviceName) . ' | PRINTCASY';
$pageDescription = "Select precision-fit back cover types compatible with your {$displayDeviceName}. Choose between Slim Armor, Metal Back, 9H Glass, and Leather Texture.";

include __DIR__ . '/includes/header.php';
?>

<style>
.badge-cover-type-code {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 0.72rem;
  font-weight: 800;
  padding: 3px 8px;
  border-radius: 4px;
  letter-spacing: 0.03em;
  background: #334155;
  color: #ffffff;
}
.badge-code-c1 { background: #0066CC; color: #ffffff; }
.badge-code-c2 { background: #0284c7; color: #ffffff; }
.badge-code-c3 { background: #7c3aed; color: #ffffff; }
.badge-code-c4 { background: #b45309; color: #ffffff; }

.no-compat-banner {
  background: #ffffff;
  border: 1px solid var(--border-color, #E5E7EB);
  border-radius: 12px;
  padding: 3rem 2rem;
  text-align: center;
  max-width: 640px;
  margin: 2rem auto;
  box-shadow: 0 4px 16px rgba(0, 0, 0, 0.04);
}
.no-compat-icon {
  font-size: 3rem;
  margin-bottom: 1rem;
}
.no-compat-title {
  font-size: 1.35rem;
  font-weight: 800;
  color: var(--primary-color, #0066CC);
  margin-bottom: 0.75rem;
}
.no-compat-desc {
  font-size: 0.9375rem;
  color: var(--text-muted, #6B7280);
  line-height: 1.6;
  margin-bottom: 1.75rem;
}
.no-compat-actions {
  display: flex;
  gap: 0.75rem;
  justify-content: center;
  flex-wrap: wrap;
}
</style>

  <main class="site-main compatible-covers-main">
    <div class="site-container">

      <!-- Active Selected Device Showcase Bar -->
      <section class="device-active-banner" style="padding: 1rem 1.25rem; margin-bottom: 1.25rem;">
        <div class="device-banner-left">
          <div class="device-avatar-wrap" style="width: 44px; height: 44px;">
            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="5" y="2" width="14" height="20" rx="3" ry="3"></rect>
              <line x1="12" y1="18" x2="12.01" y2="18"></line>
            </svg>
          </div>

          <div class="device-banner-text">
            <h1 class="device-banner-title" style="font-size: clamp(1.1rem, 3vw, 1.45rem); margin: 0 0 0.2rem;">
              Select Cover for <span class="highlight-device"><?= e($displayDeviceName) ?></span>
            </h1>
            <p class="device-banner-subtitle" style="margin: 0; font-size: 0.85rem;">
              Showing only compatible cover types for your phone model.
            </p>
          </div>
        </div>

        <div class="device-banner-right">
          <a href="models.php?brand=<?= urlencode($matchedBrand) ?>&flow=<?= urlencode($flow) ?>" class="change-device-btn" aria-label="Change smartphone model">
            <span>Change Model</span>
          </a>
        </div>
      </section>

      <?php if ($totalCovers === 0): ?>
        <!-- Clear message when no compatible cover types are configured -->
        <div class="no-compat-banner">
          <div class="no-compat-icon" aria-hidden="true">📱</div>
          <h2 class="no-compat-title">No Compatible Cover Types Configured</h2>
          <p class="no-compat-desc">
            We currently do not have compatible back-cover types configured for <strong><?= e($matchedBrand) ?> <?= e($matchedModel) ?></strong>. Our engineering team is actively adding precision tooling for more devices.
          </p>
          <div class="no-compat-actions">
            <a href="models.php?brand=<?= urlencode($matchedBrand) ?>&flow=<?= urlencode($flow) ?>" class="primary-btn">
              <span>← Choose Another <?= e($matchedBrand) ?> Model</span>
            </a>
            <a href="brands.php?flow=<?= urlencode($flow) ?>" class="secondary-btn">
              <span>Select Different Brand</span>
            </a>
          </div>
        </div>

      <?php else: ?>

        <!-- Material & Finish Filter Tabs for Compatible Types Only -->
        <section class="covers-filter-section">
          <div class="covers-filter-pills" role="tablist" aria-label="Compatible Cover Types">
            <button type="button" class="filter-pill active" data-filter="all" role="tab" aria-selected="true">
              All Compatible Types (<?= $totalCovers ?>)
            </button>
            <?php foreach ($compatibleCoverTypes as $p): ?>
              <button type="button" class="filter-pill" data-filter="<?= strtolower($p['cover_type_code']) ?>" role="tab" aria-selected="false">
                <?= e($p['product_name']) ?>
              </button>
            <?php endforeach; ?>
          </div>
        </section>

        <?php
          $coverLayout = site_setting('cover_listing_layout', 'horizontal');
          if (!in_array($coverLayout, ['horizontal', 'grid', 'list'], true)) {
              $coverLayout = 'horizontal';
          }
        ?>

        <!-- Products Grid: Compatible Types Only -->
        <section class="covers-catalog-section" id="coversCatalog" aria-label="Available Covers">
          <div class="product-cards-grid covers-device-grid layout-<?= e($coverLayout) ?>" id="productGrid">
            <?php foreach ($compatibleCoverTypes as $p): ?>
              <?php 
                $coverCode = strtoupper($p['cover_type_code']);
                $designsUrl = ($flow === 'custom')
                    ? 'customize.php?brand=' . urlencode($matchedBrand) . '&model=' . urlencode($matchedModel) . '&cover_type=' . urlencode($coverCode)
                    : 'printed-designs.php?brand=' . urlencode($matchedBrand) . '&model=' . urlencode($matchedModel) . '&cover_type=' . urlencode($coverCode);
                $imgSrc = $p['primary_image'] ?: 'assets/images/products/cover-1-front.svg';
                $imgAlt = $p['primary_alt'] ?: $p['product_name'];
                $hasVideo = !empty($p['video_path']) && file_exists(ROOT_PATH . DIRECTORY_SEPARATOR . $p['video_path']);
                $extLower = $hasVideo ? strtolower(pathinfo($p['video_path'], PATHINFO_EXTENSION)) : '';
                $videoMime = match ($extLower) {
                    'webm' => 'video/webm',
                    'mkv' => 'video/x-matroska',
                    'ogg', 'ogv' => 'video/ogg',
                    default => 'video/mp4',
                };
                $matClass = 'all ' . strtolower($coverCode);
                $isOutOfStock = (($p['stock_status'] ?? 'in_stock') === 'out_of_stock') || (isset($p['stock_qty']) && (int) $p['stock_qty'] <= 0);
              ?>
              <article class="store-product-card cover-item-card <?= e($matClass) ?><?= $isOutOfStock ? ' is-out-of-stock' : '' ?>" data-slug="<?= e($p['slug']) ?>" data-cover-type="<?= e($coverCode) ?>" data-href="<?= $isOutOfStock ? '' : e($designsUrl) ?>">
                
                <!-- LEFT SECTION: Tall Portrait Cover Preview -->
                <a href="<?= $isOutOfStock ? '#' : e($designsUrl) ?>" class="card-image-link" tabindex="-1" aria-hidden="true"<?= $isOutOfStock ? ' onclick="return false;"' : '' ?>>
                  <div class="card-image-wrap">
                    <img 
                      src="<?= e($imgSrc) ?>" 
                      alt="<?= e($imgAlt) ?>" 
                      class="product-thumb-img" 
                      loading="lazy"
                    >
                    <?php if ($hasVideo): ?>
                      <video 
                        class="product-preview-video"
                        data-src="<?= e($p['video_path']) ?>"
                        src="<?= e($p['video_path']) ?>"
                        poster="<?= e($imgSrc) ?>"
                        autoplay
                        loop
                        muted
                        playsinline
                        webkit-playsinline
                        preload="metadata"
                        tabindex="-1"
                        aria-hidden="true"
                        disablepictureinpicture
                        controlslist="nodownload nofullscreen noremoteplayback"
                      >
                        <source src="<?= e($p['video_path']) ?>" type="<?= e($videoMime) ?>">
                      </video>
                      <button type="button" class="video-play-fallback-btn" aria-label="Play preview video" tabindex="0">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                        <span>Play Video</span>
                      </button>
                      <span class="video-preview-badge" aria-hidden="true" title="Looping Video Preview">
                        <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                        <span>Preview</span>
                      </span>
                    <?php endif; ?>
                  </div>
                </a>

                <!-- RIGHT SECTION: Cover Details -->
                <div class="card-body">
                  <div class="card-meta-top">
                    <span class="card-device-context">
                      Fit for <strong><?= e($displayDeviceName) ?></strong>
                    </span>
                    <?php if ($isOutOfStock): ?>
                      <span class="badge-out-of-stock">Out of Stock</span>
                    <?php endif; ?>
                  </div>
                  
                  <h2 class="card-title">
                    <?php if ($isOutOfStock): ?>
                      <span class="card-title-link"><?= e($p['product_name']) ?></span>
                    <?php else: ?>
                      <a href="<?= e($designsUrl) ?>" class="card-title-link">
                        <?= e($p['product_name']) ?>
                      </a>
                    <?php endif; ?>
                  </h2>

                  <?php if (!empty($p['description'])): ?>
                    <p class="card-description">
                      <?= e($p['description']) ?>
                    </p>
                  <?php endif; ?>

                  <div class="card-footer">
                    <div class="card-price-wrap">
                      <?php 
                        $reg = (float) ($p['regular_price'] ?? 0);
                        if ($reg <= 0) {
                            $reg = (float) ($p['price'] ?? 0);
                        }
                        $sale = ($p['sale_price'] !== null && $p['sale_price'] !== '') ? (float) $p['sale_price'] : null;
                        $hasSale = ($sale !== null && $sale > 0 && $sale < $reg);
                        $discount = $hasSale ? (int) round((1 - ($sale / $reg)) * 100) : 0;
                      ?>
                      <?php if ($hasSale): ?>
                        <div class="card-sale-price-group">
                          <span class="card-price card-price-sale"><?= format_inr_price($sale) ?></span>
                          <del class="card-price-regular"><?= format_inr_price($reg) ?></del>
                          <span class="card-discount-pill"><?= $discount ?>% OFF</span>
                        </div>
                      <?php else: ?>
                        <span class="card-price"><?= format_inr_price($reg) ?></span>
                      <?php endif; ?>
                    </div>

                    <?php if ($isOutOfStock): ?>
                      <span class="view-details-btn primary-action-btn is-disabled" aria-disabled="true">
                        <span>Out of Stock</span>
                      </span>
                    <?php else: ?>
                      <a href="<?= e($designsUrl) ?>" class="view-details-btn primary-action-btn">
                        <span><?= $flow === 'custom' ? 'Select Cover' : ('Select ' . e($p['product_name']) . ' & View Designs') ?></span>
                        <span class="btn-arrow" aria-hidden="true">→</span>
                      </a>
                    <?php endif; ?>
                  </div>
                </div>

              </article>
            <?php endforeach; ?>
          </div>
        </section>

      <?php endif; ?>

    </div>
  </main>

  <script>
  document.addEventListener('DOMContentLoaded', function() {
    const filterPills = document.querySelectorAll('.filter-pill');
    const cards = document.querySelectorAll('.cover-item-card');

    filterPills.forEach(pill => {
      pill.addEventListener('click', function() {
        filterPills.forEach(p => {
          p.classList.remove('active');
          p.setAttribute('aria-selected', 'false');
        });
        this.classList.add('active');
        this.setAttribute('aria-selected', 'true');

        const filter = this.getAttribute('data-filter') || 'all';
        cards.forEach(card => {
          if (filter === 'all' || card.classList.contains(filter)) {
            card.style.display = '';
          } else {
            card.style.display = 'none';
          }
        });
      });
    });
  });
  </script>

<?php
include __DIR__ . '/includes/footer.php';
?>
