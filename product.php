<?php
/**
 * CoverCraft - Mobile Cover Store
 * Product Detail & Customization Page
 *
 * Clean, minimal, shopping-focused layout.
 * Left column: Large product image + thumbnails underneath.
 * Right column: Product name, price, short description, verified specifications,
 * phone brand/model selectors, customer photo upload with direct preview,
 * quantity selector, and Add to Cart action.
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();

// 1. Validate slug parameter
$slug = trim($_GET['slug'] ?? '');
$product = null;

if ($slug !== '') {
    $product = get_product_by_slug($slug);
}

// 2. Handle invalid or missing product slug with HTTP 404
if (!$product) {
    http_response_code(404);
    $pageTitle = 'Product Not Found — CoverCraft';
    $pageDescription = 'The requested phone cover could not be found.';
    include __DIR__ . '/includes/header.php';
    ?>
    <main class="site-main error-page-main">
      <div class="site-container">
        <div class="error-card">
          <div class="error-icon" aria-hidden="true">🔍</div>
          <span class="error-code">404 ERROR</span>
          <h1>Cover Not Found</h1>
          <p>We couldn't locate the cover style you were searching for. It may have been renamed or moved.</p>
          <div class="error-actions">
            <a href="index.php#catalog" class="primary-btn">
              <span>← Back to All Covers</span>
            </a>
          </div>
        </div>
      </div>
    </main>
    <?php
    include __DIR__ . '/includes/footer.php';
    exit;
}

// 3. Edit Customization mode check
$editCartItemId = isset($_GET['edit_cart_item']) ? (int) $_GET['edit_cart_item'] : 0;
$editItem = null;
if ($editCartItemId > 0) {
    $editItem = get_cart_item_by_id($editCartItemId);
}
$isEditMode = ($editItem !== null);

// Load phone brands from catalogue
$catalogue = load_phone_catalogue();
$brands = $catalogue['brands'];

// Initial brand and model values
$oldInput = $_SESSION['flash_old_input'] ?? [];
unset($_SESSION['flash_old_input']);

$selectedBrand = $isEditMode ? $editItem['phone_brand'] : ($oldInput['phone_brand'] ?? '');
$selectedModel = $isEditMode ? $editItem['phone_model'] : ($oldInput['phone_model'] ?? '');

// If not restored from edit or validation error, check URL query parameters
if (empty($selectedBrand) && !empty($_GET['brand'])) {
    $paramBrand = trim($_GET['brand']);
    foreach ($brands as $b) {
        if (strcasecmp($b, $paramBrand) === 0) {
            $selectedBrand = $b;
            break;
        }
    }
}

if (!empty($selectedBrand) && empty($selectedModel) && !empty($_GET['model'])) {
    $paramModel = trim($_GET['model']);
    $bModels = get_phone_models($selectedBrand);
    foreach ($bModels as $m) {
        if (strcasecmp($m, $paramModel) === 0) {
            $selectedModel = $m;
            break;
        }
    }
}

// Fallback to customer's saved phone model from session or cookie
if (empty($selectedBrand)) {
    $storedPhone = function_exists('get_selected_phone') ? get_selected_phone() : null;
    if ($storedPhone && is_valid_brand($storedPhone['brand'])) {
        $selectedBrand = $storedPhone['brand'];
        if (is_valid_model($storedPhone['brand'], $storedPhone['model'])) {
            $selectedModel = $storedPhone['model'];
        }
    }
}

// Flash messages
$flashError = $_SESSION['flash_error'] ?? null;
$flashSuccess = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_error'], $_SESSION['flash_success']);

// 4. Product data for display
$coverTypeMeta = get_cover_type_by_product_id((int) $product['id']);
$coverTypeCode = $coverTypeMeta['code'] ?? 'C1';

// Forward customer to dedicated Printed Designs page if coming via printed covers flow
$flow = trim($_GET['flow'] ?? '');
if ($flow === 'printed') {
    $redirectParams = [];
    if (!empty($selectedBrand)) $redirectParams['brand'] = $selectedBrand;
    if (!empty($selectedModel)) $redirectParams['model'] = $selectedModel;
    if (!empty($coverTypeCode)) $redirectParams['cover_type'] = $coverTypeCode;
    header('Location: printed-designs.php?' . http_build_query($redirectParams));
    exit;
}

$isCompatible = true;
$compatError = null;
if (!empty($selectedBrand) && !empty($selectedModel)) {
    $isCompatible = is_cover_type_compatible($selectedBrand, $selectedModel, (int) $product['id']);
    if (!$isCompatible) {
        $compatError = "Cover type {$coverTypeCode} ({$product['product_name']}) is not supported for {$selectedBrand} {$selectedModel}.";
    }
}

$pageTitle = ($isEditMode ? 'Edit Customization — ' : '') . e($product['product_name']) . (!empty($selectedModel) ? ' for ' . e($selectedBrand . ' ' . $selectedModel) : '') . ' | PRINTCASY';
$pageDescription = e(substr($product['description'] ?? '', 0, 155));

$images = $product['images'];
$primaryImage = $images[0]['image_path'] ?? 'assets/images/products/cover-1-front.svg';
$primaryAlt = $images[0]['alt_text'] ?? $product['product_name'];
$specs = parse_specifications($product['specifications'] ?? '');
$hasVideo = !empty($product['video_path']) && file_exists(ROOT_PATH . DIRECTORY_SEPARATOR . $product['video_path']);
$extLower = $hasVideo ? strtolower(pathinfo($product['video_path'], PATHINFO_EXTENSION)) : '';
$videoMime = match ($extLower) {
    'webm' => 'video/webm',
    'mkv' => 'video/x-matroska',
    'ogg', 'ogv' => 'video/ogg',
    default => 'video/mp4',
};

include __DIR__ . '/includes/header.php';
?>

  <main class="site-main product-detail-main">
    <div class="site-container">

      <!-- Breadcrumbs -->
      <nav class="breadcrumb-nav" aria-label="Breadcrumb">
        <ol class="breadcrumb-list">
          <li class="breadcrumb-item"><a href="index.php">Home</a></li>
          <?php if (!empty($selectedBrand)): ?>
            <li class="breadcrumb-separator">/</li>
            <li class="breadcrumb-item"><a href="models.php?brand=<?= urlencode($selectedBrand) ?>"><?= e($selectedBrand) ?></a></li>
            <?php if (!empty($selectedModel)): ?>
              <li class="breadcrumb-separator">/</li>
              <li class="breadcrumb-item"><a href="covers.php?brand=<?= urlencode($selectedBrand) ?>&model=<?= urlencode($selectedModel) ?>"><?= e($selectedModel) ?></a></li>
            <?php endif; ?>
          <?php else: ?>
            <li class="breadcrumb-separator">/</li>
            <li class="breadcrumb-item"><a href="index.php#catalog">All Covers</a></li>
          <?php endif; ?>
          <li class="breadcrumb-separator">/</li>
          <li class="breadcrumb-item active" aria-current="page"><?= e($product['product_name']) ?></li>
        </ol>
      </nav>

      <!-- Edit Mode Banner -->
      <?php if ($isEditMode): ?>
        <aside class="edit-mode-banner" role="status">
          <div class="edit-banner-content">
            <span class="edit-banner-icon">✏️</span>
            <div>
              <strong>Editing Customization:</strong>
              <span>Updating customized cover for <strong><?= e($editItem['phone_brand'] . ' ' . $editItem['phone_model']) ?></strong>.</span>
            </div>
          </div>
          <a href="cart.php" class="cancel-edit-btn">Cancel & Return to Cart</a>
        </aside>
      <?php endif; ?>

      <!-- Flash Notification Alerts -->
      <?php if ($flashError): ?>
        <div class="flash-alert flash-error" role="alert">
          <span class="flash-icon" aria-hidden="true">⚠️</span>
          <div class="flash-text"><?= e($flashError) ?></div>
        </div>
      <?php endif; ?>

      <?php if ($flashSuccess): ?>
        <div class="flash-alert flash-success" role="alert">
          <span class="flash-icon" aria-hidden="true">✓</span>
          <div class="flash-text"><?= e($flashSuccess) ?></div>
        </div>
      <?php endif; ?>

      <!-- Two-Column Product Showcase Grid -->
      <div class="product-showcase-grid">
        
        <!-- ============================================================= -->
        <!-- LEFT COLUMN: Large Product Image + Thumbnails Underneath      -->
        <!-- ============================================================= -->
        <div class="product-gallery-col">
          <div class="gallery-wrapper">
            
            <!-- Large Main Product Image / Video -->
            <div class="main-image-container" id="mainImageContainer">
              <img 
                src="<?= e($primaryImage) ?>" 
                alt="<?= e($primaryAlt) ?>" 
                id="mainProductImage"
                class="main-product-img"
                loading="eager"
              >
              <?php if ($hasVideo): ?>
                <video 
                  id="mainProductVideo"
                  class="main-product-video"
                  src="<?= e($product['video_path']) ?>"
                  poster="<?= e($primaryImage) ?>"
                  autoplay
                  loop
                  muted
                  playsinline
                  webkit-playsinline
                  controls
                  style="display: none;"
                >
                  <source src="<?= e($product['video_path']) ?>" type="<?= e($videoMime) ?>">
                  Your browser does not support the video tag.
                </video>
              <?php endif; ?>
            </div>

            <!-- Small Thumbnails Underneath -->
            <?php if (count($images) > 1 || $hasVideo): ?>
              <div class="gallery-thumbnails" role="tablist" aria-label="Product media views">
                <?php foreach ($images as $index => $img): ?>
                  <button 
                    type="button" 
                    class="thumbnail-btn <?= $index === 0 ? 'active' : '' ?>" 
                    data-media-type="image"
                    data-full-src="<?= e($img['image_path']) ?>"
                    data-alt="<?= e($img['alt_text'] ?? $product['product_name']) ?>"
                    aria-label="View angle <?= $index + 1 ?>"
                    role="tab"
                    aria-selected="<?= $index === 0 ? 'true' : 'false' ?>"
                  >
                    <img 
                      src="<?= e($img['image_path']) ?>" 
                      alt="<?= e($img['alt_text'] ?? 'Product thumbnail') ?>"
                      loading="lazy"
                    >
                  </button>
                <?php endforeach; ?>

                <?php if ($hasVideo): ?>
                  <button 
                    type="button" 
                    class="thumbnail-btn video-thumb-btn" 
                    data-media-type="video"
                    data-video-src="<?= e($product['video_path']) ?>"
                    aria-label="Play Product Video Preview"
                    role="tab"
                    aria-selected="false"
                  >
                    <div class="thumb-video-badge-wrap">
                      <img 
                        src="<?= e($primaryImage) ?>" 
                        alt="Video Preview Thumbnail" 
                        loading="lazy"
                      >
                      <span class="thumb-play-icon" aria-hidden="true">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                      </span>
                    </div>
                  </button>
                <?php endif; ?>
              </div>
            <?php endif; ?>

          </div>
        </div>

        <!-- ============================================================= -->
        <!-- RIGHT COLUMN: Details, Specifications & Customization         -->
        <!-- ============================================================= -->
        <div class="product-info-col">
          <div class="product-info-card">
            
            <!-- Product Name -->
            <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
              <h1 class="product-title" style="margin: 0;"><?= e($product['product_name']) ?></h1>
              <span class="cover-code-badge" style="background: #173F32; color: #fff; font-size: 0.8rem; padding: 0.25rem 0.6rem; border-radius: 6px; font-weight: 700;"><?= e($coverTypeCode) ?></span>
            </div>

            <!-- Price -->
            <div class="price-box">
              <?php 
                $reg = (float) ($product['regular_price'] ?? $product['price']);
                $sale = ($product['sale_price'] !== null && $product['sale_price'] !== '') ? (float) $product['sale_price'] : null;
                $hasSale = ($sale !== null && $sale > 0 && $sale < $reg);
                $discount = $hasSale ? (int) round((1 - ($sale / $reg)) * 100) : 0;
              ?>
              <div class="product-pricing-headline">
                <?php if ($hasSale): ?>
                  <span class="current-price product-sale-price"><?= format_inr_price($sale) ?></span>
                  <del class="regular-price-struck"><?= format_inr_price($reg) ?></del>
                  <span class="discount-badge-prominent"><?= $discount ?>% OFF</span>
                <?php else: ?>
                  <span class="current-price"><?= format_inr_price($reg) ?></span>
                <?php endif; ?>
              </div>
              <span class="price-tax-tag">Inclusive of all taxes</span>
            </div>

            <!-- Short Description (2-3 lines) -->
            <div class="product-description-wrap">
              <p class="product-description-text">
                <?= nl2br(e($product['description'] ?? '')) ?>
              </p>
            </div>

            <!-- Verified Specifications Only -->
            <?php if (!empty($specs)): ?>
              <div class="product-specs-wrap">
                <table class="specs-table">
                  <tbody>
                    <?php foreach ($specs as $label => $val): ?>
                      <tr>
                        <th scope="row"><?= e($label) ?></th>
                        <td><?= e($val) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>

            <!-- Customization Form -->
            <section class="customization-section" id="customizationSection">
              <h2 class="customization-title">Customize Your Cover</h2>

              <?php if (!empty($compatError)): ?>
                <div class="compat-warning-banner" role="alert" style="background: #fef2f2; border: 1px solid #f87171; color: #991b1b; padding: 1rem 1.25rem; border-radius: 8px; margin-bottom: 1.25rem; font-size: 0.95rem;">
                  <strong style="display: flex; align-items: center; gap: 0.35rem; margin-bottom: 0.35rem;">⚠️ Incompatible Cover Type</strong>
                  <p style="margin: 0 0 0.5rem 0;"><?= e($compatError) ?></p>
                  <a href="covers.php?brand=<?= urlencode($selectedBrand) ?>&model=<?= urlencode($selectedModel) ?>" class="btn-compat-fallback" style="color: #173F32; font-weight: 700; text-decoration: underline;">
                    ← View All Compatible Covers for <?= e($selectedBrand) ?> <?= e($selectedModel) ?>
                  </a>
                </div>
              <?php endif; ?>

              <form 
                action="<?= $isEditMode ? 'update-cart.php' : 'add-to-cart.php' ?>" 
                method="POST" 
                enctype="multipart/form-data" 
                id="customizationForm" 
                class="customization-form"
              >
                <input type="hidden" name="_csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                <input type="hidden" name="product_slug" value="<?= e($product['slug']) ?>">
                <input type="hidden" name="cover_type" value="<?= e($coverTypeCode) ?>">

                <?php if ($isEditMode): ?>
                  <input type="hidden" name="action" value="update_customization">
                  <input type="hidden" name="cart_item_id" value="<?= (int) $editItem['cart_item_id'] ?>">
                  <input type="hidden" name="keep_existing_photo" id="keepExistingPhotoInput" value="1">
                <?php endif; ?>

                <?php if (!empty($selectedBrand) && !empty($selectedModel)): ?>
                  <div class="selected-device-confirmed-badge" role="status">
                    <span class="badge-icon-check" aria-hidden="true">✓</span>
                    <div class="badge-content">
                      <span class="badge-kicker">Customizing For</span>
                      <strong class="badge-device-name"><?= e($selectedBrand) ?> <?= e($selectedModel) ?></strong>
                    </div>
                    <a href="models.php?brand=<?= urlencode($selectedBrand) ?>" class="badge-switch-btn" title="Choose a different phone model">Change Phone</a>
                  </div>
                <?php endif; ?>

                <!-- Phone Brand & Model Selection -->
                <div class="custom-step-group">
                  <div class="form-row-grid">
                    <!-- Brand Dropdown -->
                    <div class="form-group">
                      <label for="brandSelect" class="form-label">Phone Brand <span class="required-star">*</span></label>
                      <select name="phone_brand" id="brandSelect" class="form-select" required>
                        <option value="">— Select Brand —</option>
                        <?php foreach ($brands as $brandName): ?>
                          <option 
                            value="<?= e($brandName) ?>" 
                            <?= $selectedBrand === $brandName ? 'selected' : '' ?>
                          >
                            <?= e($brandName) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>

                    <!-- Model Dropdown -->
                    <div class="form-group">
                      <label for="modelSelect" class="form-label">Phone Model <span class="required-star">*</span></label>
                      <div class="model-select-wrap">
                        <select 
                          name="phone_model" 
                          id="modelSelect" 
                          class="form-select" 
                          required 
                          <?= empty($selectedBrand) ? 'disabled' : '' ?>
                          data-initial-model="<?= e($selectedModel) ?>"
                        >
                          <option value="">— <?= empty($selectedBrand) ? 'Select brand first' : 'Select Model' ?> —</option>
                        </select>
                      </div>
                    </div>
                  </div>

                  <!-- Quick Model Filter Search Box -->
                  <div class="model-filter-wrap" id="modelFilterWrap" style="display: none;">
                    <div class="filter-input-wrap">
                      <span class="filter-icon" aria-hidden="true">🔎</span>
                      <input 
                        type="text" 
                        id="modelSearchFilter" 
                        class="model-search-filter" 
                        placeholder="Type to filter models (e.g. iPhone 14, S23)..."
                        autocomplete="off"
                        aria-label="Filter phone models"
                      >
                      <button type="button" id="clearFilterBtn" class="clear-filter-btn" style="display: none;" title="Clear filter">✕</button>
                    </div>
                  </div>
                </div>

                <!-- Customer Photo Upload & Preview (Optional for printed covers) -->
                <div class="custom-step-group">
                  <label class="form-label">Personalize with Photo <span class="optional-tag">(Optional)</span></label>
                  <p class="form-hint-note">Order this ready-made printed design as shown, or upload your personal photo to customize it.</p>
                  
                  <!-- File Input (Hidden, triggered by dropzone/button) -->
                  <input 
                    type="file" 
                    name="photo" 
                    id="photoInput" 
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" 
                    class="sr-only photo-file-input"
                  >

                  <!-- Drag-and-Drop / Browse Dropzone -->
                  <div class="photo-dropzone" id="photoDropzone" tabindex="0" role="button" aria-label="Upload photo for cover">
                    <div class="dropzone-prompt" id="dropzonePrompt">
                      <span class="dropzone-icon" aria-hidden="true">📷</span>
                      <div class="dropzone-text">
                        <span class="dropzone-headline">Choose a photo or drag & drop here</span>
                        <span class="dropzone-sub">JPG, PNG, or WEBP (up to 10 MB)</span>
                      </div>
                    </div>
                  </div>

                  <!-- Direct Original Photo Preview Card -->
                  <div 
                    class="photo-preview-card" 
                    id="photoPreviewCard" 
                    style="<?= ($isEditMode && !empty($editItem['stored_filename'])) ? 'display: block;' : 'display: none;' ?>"
                  >
                    <div class="preview-header">
                      <span class="preview-badge" id="previewBadge">
                        <?= $isEditMode ? 'Current Uploaded Photo' : 'Selected Photo' ?>
                      </span>
                      <button type="button" class="btn-text-danger" id="removePhotoBtn" title="Remove this photo">
                        ✕ Remove Photo
                      </button>
                    </div>

                    <div class="preview-body">
                      <!-- Original customer photo shown directly -->
                      <div class="preview-image-wrap">
                        <img 
                          id="photoPreviewImg" 
                          src="<?= ($isEditMode && !empty($editItem['photo_preview_url'])) ? e($editItem['photo_preview_url']) : '' ?>" 
                          alt="Uploaded customer photo preview" 
                          class="customer-photo-preview"
                        >
                      </div>

                      <div class="preview-meta">
                        <div class="meta-row">
                          <span class="meta-label">File:</span>
                          <strong class="meta-val" id="photoFileName">
                            <?= $isEditMode ? e($editItem['original_filename']) : '' ?>
                          </strong>
                        </div>
                        <div class="meta-row">
                          <span class="meta-label">Size:</span>
                          <span class="meta-val" id="photoFileSize">
                            <?= $isEditMode ? e($editItem['formatted_file_size']) : '' ?>
                          </span>
                        </div>
                        <?php if ($isEditMode): ?>
                          <div class="edit-photo-toggle-notice" id="editPhotoNotice">
                            <span>Keeping existing photo. Click the box above to replace.</span>
                          </div>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Quantity & Add to Cart Row -->
                <div class="customization-submit-row">
                  <div class="quantity-picker-wrap">
                    <label for="coverQuantityInput" class="qty-picker-label">Quantity</label>
                    <div class="qty-control">
                      <button 
                        type="button" 
                        class="qty-btn" 
                        onclick="const inp = document.getElementById('coverQuantityInput'); if(inp.value > 1) inp.value--;"
                        aria-label="Decrease quantity"
                      >−</button>
                      <input 
                        type="number" 
                        name="quantity" 
                        id="coverQuantityInput" 
                        value="<?= $isEditMode ? (int)$editItem['quantity'] : 1 ?>" 
                        min="1" 
                        max="99" 
                        class="qty-input"
                        aria-label="Quantity"
                      >
                      <button 
                        type="button" 
                        class="qty-btn" 
                        onclick="const inp = document.getElementById('coverQuantityInput'); if(inp.value < 99) inp.value++;"
                        aria-label="Increase quantity"
                      >+</button>
                    </div>
                  </div>

                  <button 
                    type="submit" 
                    class="primary-btn submit-cart-btn" 
                    id="submitCustomizationBtn"
                    <?= !empty($compatError) ? 'disabled style="opacity: 0.55; cursor: not-allowed; background: #64748b;"' : '' ?>
                  >
                    <span id="submitBtnText">
                      <?= !empty($compatError) ? 'Unsupported for Selected Phone' : ($isEditMode ? 'Update Customization' : ('Add to Cart — ' . format_inr_price($product['price']))) ?>
                    </span>
                  </button>
                </div>

              </form>
            </section>

            <!-- Back Link -->
            <div class="back-link-wrap">
              <a href="index.php#catalog" class="back-to-shop-link">
                <span>← Back to All Covers</span>
              </a>
            </div>

          </div>
        </div>

      </div>

    </div>
  </main>

<?php
include __DIR__ . '/includes/footer.php';
?>
