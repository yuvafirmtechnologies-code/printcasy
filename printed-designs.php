<?php
/**
 * PRINTCASY - Browse Printed Designs Page
 *
 * Customer Flow:
 * Homepage -> Printed Back Covers -> Select Brand -> Select Phone Model -> Select Cover Type -> Browse Printed Designs -> Add to Cart -> Checkout
 *
 * Displays only ready-made designer printed back covers available for the selected phone model
 * and compatible cover type. No photo upload required.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
ensure_storage_directories();

// Retrieve requested brand, model, and optional cover_type
$brand = trim($_GET['brand'] ?? '');
$model = trim($_GET['model'] ?? '');
$coverTypeParam = strtoupper(trim($_GET['cover_type'] ?? ''));

// If not provided in URL, fallback to stored session/cookie selection
if ($brand === '' || $model === '') {
    $storedPhone = get_selected_phone();
    if ($storedPhone) {
        if ($brand === '') $brand = $storedPhone['brand'];
        if ($model === '') $model = $storedPhone['model'];
    }
}

$catalogue = load_phone_catalogue();
$allBrands = $catalogue['brands'] ?? [];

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
    header('Location: brands.php?flow=printed');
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
    header('Location: models.php?brand=' . urlencode($matchedBrand) . '&flow=printed');
    exit;
}

// Persist confirmed phone selection
set_selected_phone($matchedBrand, $matchedModel);

// Clean display device name without duplicate brand prefix
$displayDeviceName = (stripos($matchedModel, $matchedBrand) === 0) ? $matchedModel : ($matchedBrand . ' ' . $matchedModel);

// Retrieve MODEL-WISE compatible cover types from database
$compatibleCoverTypes = get_model_compatible_cover_types_by_name($matchedBrand, $matchedModel);
$totalCompatible = count($compatibleCoverTypes);

// Validate cover type parameter against compatible types
$activeCoverType = null;
if ($coverTypeParam !== '' && $coverTypeParam !== 'ALL') {
    foreach ($compatibleCoverTypes as $ct) {
        if (strtoupper($ct['cover_type_code']) === $coverTypeParam) {
            $activeCoverType = $ct;
            break;
        }
    }
}

// If active cover type specified, filter list; otherwise display all compatible cover types
$displayCoverTypes = $activeCoverType ? [$activeCoverType] : $compatibleCoverTypes;

// Load gallery images for each display product
$pdo = getDB();
foreach ($displayCoverTypes as &$item) {
    $pid = (int) $item['product_id'];
    $imgStmt = $pdo->prepare("
        SELECT id, image_path, alt_text, is_primary 
        FROM `product_images` 
        WHERE `product_id` = :pid 
        ORDER BY `is_primary` DESC, `display_order` ASC
    ");
    $imgStmt->execute([':pid' => $pid]);
    $item['gallery_images'] = $imgStmt->fetchAll(PDO::FETCH_ASSOC);
}
unset($item);

// Brand logo
$brandLogo = get_brand_logo_url($matchedBrand);

// Flash messages
$flashError = $_SESSION['flash_error'] ?? null;
$flashSuccess = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_error'], $_SESSION['flash_success']);

// Page Metadata
$pageTitle = 'Printed Back Covers for ' . e($displayDeviceName) . ($activeCoverType ? ' (' . e($activeCoverType['cover_type_code']) . ')' : '') . ' | PRINTCASY';
$pageDescription = "Browse verified printed designer mobile back covers engineered for {$displayDeviceName}. Guaranteed precision cutouts, permanent UV print, fast delivery.";

include __DIR__ . '/includes/header.php';
?>

<style>
/* Scoped styles for Printed Designs Catalog page adhering to Forest Green + Cream theme */
.printed-designs-main {
  padding: 1.5rem 0 3rem 0;
  background-color: var(--color-bg, #F7F3E8);
  min-height: 80vh;
}

.designs-top-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 0.75rem;
  margin-bottom: 1.25rem;
}

.btn-back-covers {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  padding: 0.5rem 0.95rem;
  background: var(--color-card, #FFFFFF);
  border: 1px solid var(--color-border, #D9CDB5);
  border-radius: 999px;
  color: var(--color-primary, #173F32);
  font-size: 0.88rem;
  font-weight: 600;
  text-decoration: none;
  transition: all 0.2s ease;
  box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}

.btn-back-covers:hover {
  background: var(--color-primary, #173F32);
  color: #ffffff;
  border-color: var(--color-primary, #173F32);
}

/* Device confirmed hero banner */
.device-confirmed-banner {
  background: var(--color-card, #FFFFFF);
  border: 1px solid var(--color-border, #D9CDB5);
  border-radius: 14px;
  padding: 1.25rem 1.5rem;
  margin-bottom: 1.5rem;
  box-shadow: 0 4px 12px rgba(23, 63, 50, 0.05);
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 1rem;
}

.device-info-left {
  display: flex;
  align-items: center;
  gap: 1rem;
}

.device-brand-avatar {
  width: 52px;
  height: 52px;
  border-radius: 12px;
  background: #f1f5f9;
  border: 1px solid var(--color-border, #D9CDB5);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 6px;
  flex-shrink: 0;
}

.device-brand-avatar img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}

.device-details-text {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}

.device-step-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: var(--color-primary, #173F32);
}

.device-name-heading {
  font-size: 1.35rem;
  font-weight: 800;
  color: var(--color-primary, #173F32);
  margin: 0;
  line-height: 1.2;
}

.device-sub-note {
  font-size: 0.85rem;
  color: #4b5563;
  margin: 0;
}

.device-actions-right {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  flex-wrap: wrap;
}

.device-action-pill {
  font-size: 0.82rem;
  font-weight: 600;
  color: var(--color-primary, #173F32);
  background: #f0fdf4;
  border: 1px solid var(--color-border, #D9CDB5);
  padding: 0.45rem 0.9rem;
  border-radius: 8px;
  text-decoration: none;
  transition: all 0.2s ease;
}

.device-action-pill:hover {
  background: var(--color-primary, #173F32);
  color: #ffffff;
}

/* Cover Type Filter Navigation */
.filter-tabs-wrapper {
  margin-bottom: 1.5rem;
}

.filter-tabs-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 0.65rem;
}

.filter-tabs-title {
  font-size: 0.9rem;
  font-weight: 700;
  color: var(--color-text, #263B30);
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.filter-pills-row {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  overflow-x: auto;
  padding-bottom: 0.4rem;
  scrollbar-width: thin;
}

.cover-filter-link {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  padding: 0.55rem 1rem;
  border-radius: 8px;
  background: var(--color-card, #FFFFFF);
  border: 1.5px solid var(--color-border, #D9CDB5);
  color: var(--color-text, #263B30);
  font-size: 0.86rem;
  font-weight: 600;
  text-decoration: none;
  white-space: nowrap;
  transition: all 0.2s ease;
}

.cover-filter-link:hover {
  border-color: var(--color-primary, #173F32);
  color: var(--color-primary, #173F32);
}

.cover-filter-link.active {
  background: var(--color-primary, #173F32);
  border-color: var(--color-primary, #173F32);
  color: #ffffff;
  box-shadow: 0 2px 6px rgba(23, 63, 50, 0.25);
}

.cover-filter-link .badge-code {
  font-size: 0.72rem;
  padding: 0.15rem 0.4rem;
  border-radius: 4px;
  background: rgba(0,0,0,0.08);
}

.cover-filter-link.active .badge-code {
  background: rgba(255,255,255,0.22);
  color: #ffffff;
}

/* Printed Designs Cards Grid */
.designs-cards-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
  gap: 1.5rem;
}

.design-product-card {
  background: var(--color-card, #FFFFFF);
  border: 1px solid var(--color-border, #D9CDB5);
  border-radius: 16px;
  overflow: hidden;
  box-shadow: 0 4px 14px rgba(23, 63, 50, 0.06);
  transition: transform 0.25s ease, box-shadow 0.25s ease;
  display: flex;
  flex-direction: column;
}

.design-product-card:hover {
  transform: translateY(-4px);
  box-shadow: 0 10px 24px rgba(23, 63, 50, 0.12);
  border-color: var(--color-primary, #173F32);
}

.design-media-wrapper {
  position: relative;
  background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
  padding: 1.5rem 1rem;
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 280px;
  overflow: hidden;
}

.design-main-img {
  max-width: 220px;
  max-height: 250px;
  width: auto;
  height: auto;
  object-fit: contain;
  transition: transform 0.3s ease;
  filter: drop-shadow(0 12px 18px rgba(0,0,0,0.18));
}

.design-product-card:hover .design-main-img {
  transform: scale(1.04);
}

.design-badge-overlay {
  position: absolute;
  top: 12px;
  left: 12px;
  display: flex;
  flex-direction: column;
  gap: 6px;
  z-index: 2;
}

.code-pill {
  background: var(--color-primary, #173F32);
  color: #ffffff;
  font-size: 0.75rem;
  font-weight: 800;
  padding: 0.25rem 0.6rem;
  border-radius: 6px;
  box-shadow: 0 2px 4px rgba(0,0,0,0.12);
}

.fit-guarantee-pill {
  background: #ffffff;
  color: #15803d;
  font-size: 0.7rem;
  font-weight: 700;
  padding: 0.2rem 0.55rem;
  border-radius: 6px;
  border: 1px solid #bbf7d0;
  box-shadow: 0 2px 4px rgba(0,0,0,0.06);
  display: inline-flex;
  align-items: center;
  gap: 3px;
}

.discount-ribbon {
  position: absolute;
  top: 12px;
  right: 12px;
  background: #dc2626;
  color: #ffffff;
  font-size: 0.72rem;
  font-weight: 800;
  padding: 0.25rem 0.6rem;
  border-radius: 6px;
  box-shadow: 0 2px 4px rgba(0,0,0,0.15);
}

/* Card Body Content */
.design-card-body {
  padding: 1.25rem 1.4rem;
  display: flex;
  flex-direction: column;
  flex-grow: 1;
}

.design-title {
  font-size: 1.15rem;
  font-weight: 800;
  color: var(--color-primary, #173F32);
  margin: 0 0 0.4rem 0;
  line-height: 1.3;
}

.design-subtitle {
  font-size: 0.84rem;
  color: #4b5563;
  margin: 0 0 0.85rem 0;
  line-height: 1.4;
}

/* Feature bullets */
.design-features-list {
  list-style: none;
  padding: 0;
  margin: 0 0 1rem 0;
  font-size: 0.8rem;
  color: var(--color-text, #263B30);
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.design-features-list li {
  display: flex;
  align-items: center;
  gap: 0.4rem;
}

.design-features-list li::before {
  content: "✓";
  color: #15803d;
  font-weight: 800;
}

/* Price Row */
.design-pricing-row {
  display: flex;
  align-items: baseline;
  gap: 0.6rem;
  margin-top: auto;
  padding-top: 0.85rem;
  border-top: 1px solid #f1f5f9;
  margin-bottom: 1rem;
}

.design-current-price {
  font-size: 1.4rem;
  font-weight: 800;
  color: var(--color-primary, #173F32);
}

.design-regular-price {
  font-size: 0.92rem;
  color: #94a3b8;
  text-decoration: line-through;
}

.design-tax-tag {
  font-size: 0.72rem;
  color: #64748b;
  margin-left: auto;
}

/* Add to cart action */
.design-action-form {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.design-qty-wrap {
  display: flex;
  align-items: center;
  border: 1px solid var(--color-border, #D9CDB5);
  border-radius: 8px;
  background: #f8fafc;
  overflow: hidden;
  height: 42px;
}

.design-qty-btn {
  background: none;
  border: none;
  padding: 0 0.6rem;
  font-size: 1rem;
  font-weight: 700;
  color: var(--color-text, #263B30);
  cursor: pointer;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
}

.design-qty-btn:hover {
  background: #e2e8f0;
}

.design-qty-input {
  width: 36px;
  text-align: center;
  border: none;
  background: transparent;
  font-size: 0.92rem;
  font-weight: 700;
  color: var(--color-text, #263B30);
  outline: none;
}

.btn-add-printed-cart {
  flex-grow: 1;
  background: var(--color-primary, #173F32);
  color: #ffffff;
  border: none;
  border-radius: 8px;
  height: 42px;
  font-size: 0.92rem;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.45rem;
  cursor: pointer;
  transition: all 0.2s ease;
  text-decoration: none;
}

.btn-add-printed-cart:hover {
  background: var(--color-primary-dark, #102D24);
  box-shadow: 0 4px 10px rgba(23, 63, 50, 0.28);
}

/* Empty state */
.no-compat-banner {
  background: var(--color-card, #FFFFFF);
  border: 1px solid var(--color-border, #D9CDB5);
  border-radius: 16px;
  padding: 3rem 2rem;
  text-align: center;
  box-shadow: 0 4px 16px rgba(0,0,0,0.04);
}

.no-compat-icon {
  font-size: 3rem;
  margin-bottom: 0.75rem;
}

.no-compat-title {
  font-size: 1.4rem;
  font-weight: 800;
  color: var(--color-primary, #173F32);
  margin: 0 0 0.5rem 0;
}

.no-compat-desc {
  max-width: 540px;
  margin: 0 auto 1.5rem auto;
  font-size: 0.95rem;
  color: #4b5563;
  line-height: 1.5;
}

@media (max-width: 768px) {
  .designs-cards-grid {
    grid-template-columns: 1fr;
  }
  .device-confirmed-banner {
    flex-direction: column;
    align-items: flex-start;
  }
  .device-actions-right {
    width: 100%;
  }
  .device-action-pill {
    flex-grow: 1;
    text-align: center;
  }
}
</style>

<main class="site-main printed-designs-main">
  <div class="site-container">

    <!-- Top Navigation Row: Back Button & Breadcrumbs -->
    <div class="designs-top-bar">
      <a href="covers.php?brand=<?= urlencode($matchedBrand) ?>&model=<?= urlencode($matchedModel) ?>&flow=printed" class="btn-back-covers">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <polyline points="15 18 9 12 15 6"></polyline>
        </svg>
        <span>Change Cover Type</span>
      </a>

      <nav class="breadcrumb-nav" aria-label="Breadcrumb">
        <ol class="breadcrumb-list">
          <li class="breadcrumb-item"><a href="index.php">Home</a></li>
          <li class="breadcrumb-separator">/</li>
          <li class="breadcrumb-item"><a href="brands.php?flow=printed">Printed Covers</a></li>
          <li class="breadcrumb-separator">/</li>
          <li class="breadcrumb-item"><a href="models.php?brand=<?= urlencode($matchedBrand) ?>&flow=printed"><?= e($matchedBrand) ?></a></li>
          <li class="breadcrumb-separator">/</li>
          <li class="breadcrumb-item active" aria-current="page"><?= e($matchedModel) ?></li>
        </ol>
      </nav>
    </div>

    <!-- Confirmed Device Header Banner -->
    <section class="device-confirmed-banner" aria-label="Selected Device Information">
      <div class="device-info-left">
        <div class="device-brand-avatar">
          <?php if ($brandLogo): ?>
            <img src="<?= e($brandLogo) ?>" alt="<?= e($matchedBrand) ?> Logo" loading="eager">
          <?php else: ?>
            <strong style="color: #173F32; font-size: 1.1rem;"><?= e(substr($matchedBrand, 0, 2)) ?></strong>
          <?php endif; ?>
        </div>

        <div class="device-details-text">
          <span class="device-step-chip">
            Step 4 of 4 • Select Printed Design
          </span>
          <h1 class="device-name-heading">
            <?= e($displayDeviceName) ?>
          </h1>
          <p class="device-sub-note">
            Showing verified printed back covers precision-engineered for your camera cutouts, tactile buttons, and ports.
          </p>
        </div>
      </div>

      <div class="device-actions-right">
        <a href="covers.php?brand=<?= urlencode($matchedBrand) ?>&model=<?= urlencode($matchedModel) ?>&flow=printed" class="device-action-pill" title="Choose another cover material">
          ⇄ Cover Types (<?= $totalCompatible ?>)
        </a>
        <a href="models.php?brand=<?= urlencode($matchedBrand) ?>&flow=printed" class="device-action-pill" title="Select a different phone model">
          📱 Switch Phone
        </a>
      </div>
    </section>

    <!-- Flash Notifications -->
    <?php if ($flashSuccess): ?>
      <div class="flash-alert flash-success" role="alert" style="margin-bottom: 1.25rem;">
        <span class="flash-icon">✓</span>
        <div class="flash-text"><?= e($flashSuccess) ?></div>
      </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
      <div class="flash-alert flash-error" role="alert" style="margin-bottom: 1.25rem;">
        <span class="flash-icon">⚠️</span>
        <div class="flash-text"><?= e($flashError) ?></div>
      </div>
    <?php endif; ?>

    <?php if ($totalCompatible === 0): ?>
      <!-- Clear message when no compatible cover types are configured -->
      <div class="no-compat-banner">
        <div class="no-compat-icon" aria-hidden="true">📱</div>
        <h2 class="no-compat-title">No Compatible Cover Types Configured</h2>
        <p class="no-compat-desc">
          We currently do not have compatible back-cover types configured for <strong><?= e($matchedBrand) ?> <?= e($matchedModel) ?></strong>. Our engineering team is actively adding precision tooling for more devices.
        </p>
        <div class="no-compat-actions">
          <a href="models.php?brand=<?= urlencode($matchedBrand) ?>&flow=printed" class="primary-btn">
            <span>← Choose Another <?= e($matchedBrand) ?> Model</span>
          </a>
        </div>
      </div>

    <?php else: ?>

      <!-- Compatible Cover Types Filter Navigation Tabs -->
      <section class="filter-tabs-wrapper" aria-label="Cover Type Selection">
        <div class="filter-tabs-header">
          <span class="filter-tabs-title">Compatible Cover Types for <?= e($matchedModel) ?>:</span>
        </div>
        <div class="filter-pills-row" role="tablist">
          <a 
            href="printed-designs.php?brand=<?= urlencode($matchedBrand) ?>&model=<?= urlencode($matchedModel) ?>&cover_type=ALL" 
            class="cover-filter-link <?= (empty($coverTypeParam) || $coverTypeParam === 'ALL') ? 'active' : '' ?>"
            role="tab"
          >
            <span>All Compatible Designs</span>
            <span class="badge-code"><?= $totalCompatible ?></span>
          </a>

          <?php foreach ($compatibleCoverTypes as $ct): ?>
            <?php 
              $cCode = strtoupper($ct['cover_type_code']);
              $isActiveTab = ($coverTypeParam === $cCode);
            ?>
            <a 
              href="printed-designs.php?brand=<?= urlencode($matchedBrand) ?>&model=<?= urlencode($matchedModel) ?>&cover_type=<?= urlencode($cCode) ?>" 
              class="cover-filter-link <?= $isActiveTab ? 'active' : '' ?>"
              role="tab"
            >
              <span class="badge-code"><?= e($cCode) ?></span>
              <span><?= e($ct['product_name']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </section>

      <!-- Printed Designs Product Cards Grid -->
      <section class="designs-catalog-section" aria-label="Available Printed Designs">
        <div class="designs-cards-grid">
          <?php foreach ($displayCoverTypes as $item): ?>
            <?php 
              $coverCode = strtoupper($item['cover_type_code']);
              $regPrice = (float) ($item['regular_price'] ?? $item['price']);
              $salePrice = ($item['sale_price'] !== null && $item['sale_price'] !== '') ? (float) $item['sale_price'] : (float) $item['price'];
              $hasSale = ($regPrice > $salePrice && $salePrice > 0);
              $discount = $hasSale ? (int) round((1 - ($salePrice / $regPrice)) * 100) : 0;
              
              $imgSrc = !empty($item['primary_image']) ? $item['primary_image'] : 'assets/images/products/cover-1-front.svg';
              $imgAlt = !empty($item['primary_alt']) ? $item['primary_alt'] : ($item['product_name'] . ' for ' . $matchedBrand . ' ' . $matchedModel);
            ?>
            <article class="design-product-card" data-cover-type="<?= e($coverCode) ?>" data-product-id="<?= (int)$item['product_id'] ?>">
              
              <!-- Card Media / Preview -->
              <div class="design-media-wrapper">
                <div class="design-badge-overlay">
                  <span class="code-pill"><?= e($coverCode) ?></span>
                  <span class="fit-guarantee-pill">
                    <svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                    100% Fit
                  </span>
                </div>

                <?php if ($hasSale): ?>
                  <span class="discount-ribbon"><?= $discount ?>% OFF</span>
                <?php endif; ?>

                <img 
                  src="<?= e($imgSrc) ?>" 
                  alt="<?= e($imgAlt) ?>" 
                  class="design-main-img" 
                  loading="lazy"
                >
              </div>

              <!-- Card Body Content -->
              <div class="design-card-body">
                <h2 class="design-title"><?= e($item['product_name']) ?></h2>
                <p class="design-subtitle">
                  <?= e($item['description'] ?: 'High-durability back cover with guaranteed precision cutouts and fade-proof permanent finish.') ?>
                </p>

                <!-- Key Specifications Bullets -->
                <ul class="design-features-list">
                  <li>Custom-molded for <strong><?= e($displayDeviceName) ?></strong></li>
                  <li>Fade-proof permanent vibrant Japanese UV print</li>
                  <li>Tactile button covers & raised camera rim protection</li>
                </ul>

                <!-- Pricing Headline -->
                <div class="design-pricing-row">
                  <span class="design-current-price"><?= format_inr_price($salePrice) ?></span>
                  <?php if ($hasSale): ?>
                    <del class="design-regular-price"><?= format_inr_price($regPrice) ?></del>
                  <?php endif; ?>
                  <span class="design-tax-tag">Incl. all taxes</span>
                </div>

                <!-- Add to Cart Form (Ready-made printed cover - no photo upload required) -->
                <form action="add-to-cart.php" method="POST" class="design-action-form">
                  <input type="hidden" name="_csrf_token" value="<?= csrf_token() ?>">
                  <input type="hidden" name="product_id" value="<?= (int) $item['product_id'] ?>">
                  <input type="hidden" name="product_slug" value="<?= e($item['slug']) ?>">
                  <input type="hidden" name="phone_brand" value="<?= e($matchedBrand) ?>">
                  <input type="hidden" name="phone_model" value="<?= e($matchedModel) ?>">
                  <input type="hidden" name="cover_type" value="<?= e($coverCode) ?>">
                  <input type="hidden" name="is_custom" value="0">

                  <!-- Quantity picker -->
                  <div class="design-qty-wrap">
                    <button type="button" class="design-qty-btn" onclick="const q = this.nextElementSibling; if(q.value > 1) q.value--;" aria-label="Decrease quantity">−</button>
                    <input type="number" name="quantity" value="1" min="1" max="99" class="design-qty-input" aria-label="Quantity">
                    <button type="button" class="design-qty-btn" onclick="const q = this.previousElementSibling; if(q.value < 99) q.value++;" aria-label="Increase quantity">+</button>
                  </div>

                  <!-- Direct Add to Cart Button -->
                  <button type="submit" class="btn-add-printed-cart">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                      <circle cx="9" cy="21" r="1"></circle>
                      <circle cx="20" cy="21" r="1"></circle>
                      <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                    </svg>
                    <span>Add to Cart</span>
                  </button>
                </form>

              </div>

            </article>
          <?php endforeach; ?>
        </div>
      </section>

    <?php endif; ?>

  </div>
</main>

<?php
include __DIR__ . '/includes/footer.php';
?>
