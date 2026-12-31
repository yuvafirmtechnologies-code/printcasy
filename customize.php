<?php
/**
 * PRINTCASY - Dedicated Custom Phone Cover Creator
 *
 * Workflow:
 * Homepage -> Customize Back Cover -> Select Brand -> Select Model -> Upload Image -> Side-by-Side Realistic Preview -> Add to Cart
 *
 * Requirements:
 * - Exactly ONE image per customized cover
 * - Strict client & server-side format & size validation
 * - Side-by-side display of Original Photo and Realistic Phone Case Preview
 * - Ability to replace or change the uploaded image instantly
 * - Associate uploaded image with selected phone model
 * - Seamless integration with common cart
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
ensure_storage_directories();
enforce_feature_enabled('feature_photo_upload', 'Custom photo upload is currently disabled.');

// Retrieve requested brand, model & cover_type from URL or session
$selectedBrand = trim($_GET['brand'] ?? '');
$selectedModel = trim($_GET['model'] ?? '');
$requestedCoverType = strtoupper(trim($_GET['cover_type'] ?? ''));

if (empty($selectedBrand) || empty($selectedModel)) {
    $storedPhone = get_selected_phone();
    if ($storedPhone) {
        if (empty($selectedBrand) && is_valid_brand($storedPhone['brand'])) {
            $selectedBrand = $storedPhone['brand'];
        }
        if (empty($selectedModel) && !empty($selectedBrand) && is_valid_model($selectedBrand, $storedPhone['model'])) {
            $selectedModel = $storedPhone['model'];
        }
    }
}

// Validate brand and model server-side; redirect to brand selection if missing
if ($selectedBrand === '' || $selectedModel === '' || !is_valid_brand($selectedBrand) || !is_valid_model($selectedBrand, $selectedModel)) {
    header('Location: brands.php?flow=custom');
    exit;
}

// Persist confirmed phone selection
set_selected_phone($selectedBrand, $selectedModel);

// Fetch compatible active covers from DB and verify selected cover_type
$compatibleCovers = get_customize_compatible_covers($selectedBrand, $selectedModel);
$activeCover = null;
if ($requestedCoverType !== '' && !empty($compatibleCovers)) {
    foreach ($compatibleCovers as $cov) {
        if (strtoupper($cov['cover_type']) === $requestedCoverType) {
            if (is_cover_type_compatible($selectedBrand, $selectedModel, (int) $cov['product_id'])) {
                $activeCover = $cov;
            }
            break;
        }
    }
}

// If no valid/compatible cover type was selected, route to compatible cover selection step
if (!$activeCover) {
    header('Location: covers.php?brand=' . urlencode($selectedBrand) . '&model=' . urlencode($selectedModel) . '&flow=custom');
    exit;
}

$displayDeviceName = (stripos($selectedModel, $selectedBrand) === 0) ? $selectedModel : ($selectedBrand . ' ' . $selectedModel);
$defaultProductId = (int)$activeCover['product_id'];
$defaultProductSlug = (string)$activeCover['slug'];
$defaultCoverType = (string)$activeCover['cover_type'];
$salePrice = (float)$activeCover['price'];
$regPrice = (float)$activeCover['regular_price'];
$hasSale = ($regPrice > $salePrice);
$discountPercent = $hasSale ? (int)round((1 - ($salePrice / $regPrice)) * 100) : 0;
$coverImage = !empty($activeCover['image']) ? (string)$activeCover['image'] : 'assets/images/products/cover-1-front.svg';
$coverDesc = trim((string)($activeCover['description'] ?? ''));
$isOutOfStock = (($activeCover['stock_status'] ?? 'in_stock') === 'out_of_stock') || ((int)($activeCover['stock_qty'] ?? 1) <= 0);

// Flash messages
$flashError = $_SESSION['flash_error'] ?? null;
$flashSuccess = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_error'], $_SESSION['flash_success']);

$pageTitle = 'Upload Your Photo — Customize Phone Case | PRINTCASY';
$pageDescription = 'Upload your favourite photo for your selected phone model and cover type, preview your uploaded image, and add to cart.';

include __DIR__ . '/includes/header.php';
?>

  <main class="site-main customizer-page-main">
    <div class="site-container">

      <!-- Page Header -->
      <header class="customizer-header" style="margin-bottom: 1.25rem;">
        <h1 class="customizer-main-title">Upload Your Photo</h1>
        <p class="customizer-main-subtitle">
          Confirm your phone model &amp; cover type, upload your photo, and add to cart.
        </p>
      </header>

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

      <!-- Main Customizer Form -->
      <form 
        action="add-to-cart.php" 
        method="POST" 
        enctype="multipart/form-data" 
        id="customCoverForm" 
        class="custom-cover-form"
      >
        <input type="hidden" name="_csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="is_custom" value="1">
        <input type="hidden" name="phone_brand" value="<?= e($selectedBrand) ?>">
        <input type="hidden" name="phone_model" value="<?= e($selectedModel) ?>">
        <input type="hidden" name="product_id" id="customProductIdInput" value="<?= $defaultProductId ?>">
        <input type="hidden" name="product_slug" id="customProductSlugInput" value="<?= e($defaultProductSlug) ?>">
        <input type="hidden" name="cover_type" id="customCoverTypeInput" value="<?= e($defaultCoverType) ?>">

        <div class="customizer-layout-grid" style="grid-template-columns: minmax(0, 620px); justify-content: center;">

          <div class="customizer-controls-col">

            <!-- Selected Cover & Phone Summary Card -->
            <section class="custom-card-panel pc-selected-cover-card" aria-label="Selected Phone and Cover">
              <div class="pc-selected-cover-media">
                <img src="<?= e($coverImage) ?>" alt="<?= e($activeCover['title']) ?>" class="pc-selected-cover-img">
              </div>

              <div class="pc-selected-cover-info">
                <div class="pc-selected-cover-meta">
                  <span class="pc-selected-device-pill"><?= e($displayDeviceName) ?></span>
                  <?php if ($isOutOfStock): ?>
                    <span class="pc-stock-badge is-out">Out of Stock</span>
                  <?php else: ?>
                    <span class="pc-stock-badge is-in">In Stock</span>
                  <?php endif; ?>
                </div>

                <h2 class="pc-selected-cover-title"><?= e($activeCover['title']) ?></h2>

                <?php if ($coverDesc !== ''): ?>
                  <p class="pc-selected-cover-desc"><?= e($coverDesc) ?></p>
                <?php endif; ?>

                <div class="pc-selected-cover-price-row">
                  <span class="pc-selected-price-sell"><?= format_inr_price($salePrice) ?></span>
                  <?php if ($hasSale): ?>
                    <del class="pc-selected-price-reg"><?= format_inr_price($regPrice) ?></del>
                    <span class="pc-selected-discount-pill"><?= $discountPercent ?>% OFF</span>
                  <?php endif; ?>
                </div>

                <div class="pc-selected-cover-actions">
                  <a href="covers.php?brand=<?= urlencode($selectedBrand) ?>&amp;model=<?= urlencode($selectedModel) ?>&amp;flow=custom" class="secondary-btn pc-summary-btn">Change Cover</a>
                  <a href="models.php?brand=<?= urlencode($selectedBrand) ?>&amp;flow=custom" class="secondary-btn pc-summary-btn">Change Model</a>
                </div>
              </div>
            </section>

            <?php if ($isOutOfStock): ?>
              <div class="flash-alert flash-error" role="alert">
                <span class="flash-icon" aria-hidden="true">⚠️</span>
                <div class="flash-text">This cover style is currently out of stock. Please click <strong>Change Cover</strong> to select another available style.</div>
              </div>
            <?php endif; ?>

            <!-- Primary Section: Upload Your Photo -->
            <section class="custom-card-panel" aria-labelledby="step2Title">
              <div class="card-panel-header">
                <div>
                  <h2 class="panel-heading" id="step2Title">Upload Your Photo</h2>
                  <p class="panel-sub">JPG, JPEG, PNG, or WEBP (max 10 MB).</p>
                </div>
              </div>

              <!-- Hidden File Input (Enforces exactly ONE file) -->
              <input 
                type="file" 
                name="photo" 
                id="customPhotoFileInput" 
                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" 
                class="sr-only"
                required
              >

              <!-- Upload Drag-and-Drop Area -->
              <div 
                class="custom-upload-dropzone" 
                id="customDropzone" 
                tabindex="0" 
                role="button" 
                aria-label="Upload photo for custom phone cover"
              >
                <div class="dropzone-center-content">
                  <div class="dropzone-cloud-icon">
                    <svg viewBox="0 0 24 24" width="36" height="36" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                      <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                      <polyline points="17 8 12 3 7 8"></polyline>
                      <line x1="12" y1="3" x2="12" y2="15"></line>
                    </svg>
                  </div>
                  <h3 class="dropzone-callout">Click to browse or drag & drop photo here</h3>
                  <p class="dropzone-formats">Supports high-res JPG, PNG, or WEBP • Max file size: 10 MB</p>
                  <span class="browse-files-pill">Choose Photo</span>
                </div>
              </div>

              <!-- Upload Error Notice Box -->
              <div class="upload-error-box" id="uploadClientError" style="display: none;" role="alert">
                <span class="err-ico">⚠️</span>
                <span id="uploadErrorText"></span>
              </div>

              <!-- Upload Success Action Bar (Shown when photo chosen) -->
              <div class="uploaded-photo-actions" id="uploadedPhotoActions" style="display: none;">
                <div class="photo-info-snippet">
                  <span class="check-icon">✓</span>
                  <div>
                    <strong class="snippet-filename" id="snippetFilename">photo.jpg</strong>
                    <span class="snippet-filesize" id="snippetFilesize">2.4 MB</span>
                    <span class="snippet-filesize" id="statDim" style="margin-left: 0.35rem;"></span>
                  </div>
                </div>

                <div class="photo-action-buttons">
                  <?php if (is_feature_enabled('feature_photo_preview', true)): ?>
                    <button type="button" class="btn-preview-photo" id="btnPreviewUploadedPhoto" disabled>
                      👁 Preview Uploaded Photo
                    </button>
                  <?php endif; ?>
                  <button type="button" class="btn-replace-photo" id="btnReplacePhoto">
                    🔄 Replace
                  </button>
                  <button type="button" class="btn-remove-photo" id="btnRemovePhoto">
                    ✕ Remove
                  </button>
                </div>
              </div>

              <p class="upload-policy-notice">
                Please upload only photos or artwork that you own or have permission to use. By uploading, you confirm that your submitted content does not violate third-party rights.
                <a href="custom-photo-artwork-policy.php" target="_blank" rel="noopener">Custom Photo &amp; Artwork Policy</a>
              </p>
            </section>

            <!-- Pricing & Quantity -->
            <section class="custom-card-panel purchase-panel" aria-labelledby="step3Title">
              <div class="pricing-summary-row">
                <div class="price-display-group">
                  <span class="price-label" id="step3Title"><?= e($activeCover['title']) ?> Price</span>
                  <div class="price-amounts">
                    <span class="price-current" id="customPriceCurrent"><?= format_inr_price($salePrice) ?></span>
                    <?php if ($hasSale): ?>
                      <del class="price-struck"><?= format_inr_price($regPrice) ?></del>
                    <?php endif; ?>
                  </div>
                </div>

                <div class="quantity-control-group">
                  <label for="customQuantityInput" class="qty-label">Quantity</label>
                  <div class="qty-counter">
                    <button type="button" class="qty-btn" id="customQtyMinus" aria-label="Decrease quantity">−</button>
                    <input 
                      type="number" 
                      name="quantity" 
                      id="customQuantityInput" 
                      value="1" 
                      min="1" 
                      max="99" 
                      class="qty-val-input"
                      aria-label="Quantity"
                    >
                    <button type="button" class="qty-btn" id="customQtyPlus" aria-label="Increase quantity">+</button>
                  </div>
                </div>
              </div>

              <!-- Submit Button -->
              <div class="submit-action-row">
                <button 
                  type="submit" 
                  class="primary-btn submit-custom-btn" 
                  id="submitCustomCoverBtn"
                  <?= $isOutOfStock ? 'disabled aria-disabled="true"' : '' ?>
                >
                  <span class="btn-text"><?= $isOutOfStock ? 'Out of Stock — Unavailable' : 'Add to Cart' ?></span>
                  <?php if (!$isOutOfStock): ?>
                    <span class="btn-price-sub" id="btnTotalSub">— <?= format_inr_price($salePrice) ?></span>
                  <?php endif; ?>
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                    <polyline points="12 5 19 12 12 19"></polyline>
                  </svg>
                </button>
              </div>
            </section>

          </div>

        </div>
      </form>

      <!-- Compact Uploaded Photo Preview Modal (Shows ONLY the uploaded image) -->
      <div class="pc-photo-modal" id="photoPreviewModal" hidden aria-modal="true" role="dialog" aria-labelledby="photoModalTitle">
        <div class="pc-photo-modal-backdrop" id="photoModalBackdrop"></div>
        <div class="pc-photo-modal-dialog">
          <div class="pc-photo-modal-header">
            <h2 id="photoModalTitle" class="pc-photo-modal-title">Uploaded Photo Preview</h2>
            <button type="button" class="pc-photo-modal-close" id="btnClosePhotoModal" aria-label="Close preview">✕</button>
          </div>
          <div class="pc-photo-modal-body">
            <img src="" alt="Uploaded photo preview" id="modalPreviewImg" class="pc-photo-modal-img">
            <p class="pc-photo-modal-meta" id="modalPreviewMeta"></p>
          </div>
          <div class="pc-photo-modal-footer">
            <button type="button" class="secondary-btn" id="btnClosePhotoModalFooter">Close Preview</button>
          </div>
        </div>
      </div>

    </div>
  </main>

  <!-- Client-side Interactive Preview & Validation Script -->
  <script>
  (function() {
    "use strict";

    // DOM Elements
    const fileInput = document.getElementById('customPhotoFileInput');
    const dropzone = document.getElementById('customDropzone');
    const uploadActions = document.getElementById('uploadedPhotoActions');
    const snippetFilename = document.getElementById('snippetFilename');
    const snippetFilesize = document.getElementById('snippetFilesize');
    const statDim = document.getElementById('statDim');
    const btnPreviewPhoto = document.getElementById('btnPreviewUploadedPhoto');
    const btnReplacePhoto = document.getElementById('btnReplacePhoto');
    const btnRemovePhoto = document.getElementById('btnRemovePhoto');
    const uploadErrorBox = document.getElementById('uploadClientError');
    const uploadErrorText = document.getElementById('uploadErrorText');

    const photoPreviewModal = document.getElementById('photoPreviewModal');
    const photoModalBackdrop = document.getElementById('photoModalBackdrop');
    const modalPreviewImg = document.getElementById('modalPreviewImg');
    const modalPreviewMeta = document.getElementById('modalPreviewMeta');
    const btnClosePhotoModal = document.getElementById('btnClosePhotoModal');
    const btnClosePhotoModalFooter = document.getElementById('btnClosePhotoModalFooter');

    const qtyInput = document.getElementById('customQuantityInput');
    const qtyMinus = document.getElementById('customQtyMinus');
    const qtyPlus = document.getElementById('customQtyPlus');
    const btnTotalSub = document.getElementById('btnTotalSub');
    const basePrice = <?= (float)$salePrice ?>;
    const customForm = document.getElementById('customCoverForm');

    let uploadedDataUrl = '';
    let uploadedMetaText = '';
    let bufferedPhotoBlob = null;
    let bufferedPhotoName = '';
    let isSubmittingCustom = false;

    // 2. Photo Upload & Live Side-by-Side Preview
    function formatBytes(bytes) {
      if (!bytes) return '0 B';
      const k = 1024;
      const sizes = ['B', 'KB', 'MB', 'GB'];
      const i = Math.floor(Math.log(bytes) / Math.log(k));
      return (bytes / Math.pow(k, i)).toFixed(1) + ' ' + sizes[i];
    }

    function handleFile(file) {
      if (uploadErrorBox) uploadErrorBox.style.display = 'none';

      if (!file) return;

      // Validate exactly ONE image & format
      const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
      const ext = file.name.split('.').pop().toLowerCase();
      const validExts = ['jpg', 'jpeg', 'png', 'webp'];

      if (!validTypes.includes(file.type) && !validExts.includes(ext)) {
        showError('Invalid file format. Please upload a JPG, PNG, or WEBP image.');
        resetUpload();
        return;
      }

      // Validate file size (10 MB max)
      const maxBytes = 10 * 1024 * 1024;
      if (file.size > maxBytes) {
        showError('File is too large (' + formatBytes(file.size) + '). Maximum allowed size is 10 MB.');
        resetUpload();
        return;
      }

      // Eagerly buffer file bytes into memory so Mobile Chrome content:// URI changes cannot trigger ERR_UPLOAD_FILE_CHANGED
      bufferedPhotoBlob = null;
      bufferedPhotoName = file.name || 'custom-photo.jpg';
      if (typeof file.arrayBuffer === 'function') {
        file.arrayBuffer().then(function(buf) {
          bufferedPhotoBlob = new Blob([buf], { type: file.type || 'image/jpeg' });
        }).catch(function() {
          bufferedPhotoBlob = null;
        });
      }

      // Read file and store preview URL for modal
      const reader = new FileReader();
      reader.onload = function(e) {
        uploadedDataUrl = e.target.result || '';
        uploadedMetaText = `${file.name} • ${formatBytes(file.size)}`;

        if (snippetFilename) snippetFilename.textContent = file.name;
        if (snippetFilesize) snippetFilesize.textContent = formatBytes(file.size);
        if (btnPreviewPhoto) btnPreviewPhoto.disabled = false;
        if (uploadActions) uploadActions.style.display = 'flex';
        if (dropzone) dropzone.style.display = 'none';

        const img = new Image();
        img.onload = function() {
          const dimText = `${this.naturalWidth} × ${this.naturalHeight} px`;
          if (statDim) statDim.textContent = `(${dimText})`;
          uploadedMetaText = `${file.name} • ${dimText} • ${formatBytes(file.size)}`;
        };
        img.src = uploadedDataUrl;
      };

      reader.readAsDataURL(file);
    }

    function showError(msg) {
      if (uploadErrorText) uploadErrorText.textContent = msg;
      if (uploadErrorBox) uploadErrorBox.style.display = 'flex';
    }

    function openPhotoPreviewModal() {
      if (!uploadedDataUrl || !photoPreviewModal || !modalPreviewImg) return;
      modalPreviewImg.src = uploadedDataUrl;
      if (modalPreviewMeta) modalPreviewMeta.textContent = uploadedMetaText;
      photoPreviewModal.hidden = false;
      document.body.style.overflow = 'hidden';
    }

    function closePhotoPreviewModal() {
      if (!photoPreviewModal) return;
      photoPreviewModal.hidden = true;
      document.body.style.overflow = '';
    }

    function resetUpload() {
      if (fileInput) fileInput.value = '';
      uploadedDataUrl = '';
      uploadedMetaText = '';
      bufferedPhotoBlob = null;
      bufferedPhotoName = '';
      if (statDim) statDim.textContent = '';
      if (btnPreviewPhoto) btnPreviewPhoto.disabled = true;
      if (modalPreviewImg) modalPreviewImg.src = '';
      closePhotoPreviewModal();

      if (uploadActions) uploadActions.style.display = 'none';
      if (dropzone) dropzone.style.display = 'block';
    }

    if (btnPreviewPhoto) {
      btnPreviewPhoto.addEventListener('click', openPhotoPreviewModal);
    }
    if (btnClosePhotoModal) {
      btnClosePhotoModal.addEventListener('click', closePhotoPreviewModal);
    }
    if (btnClosePhotoModalFooter) {
      btnClosePhotoModalFooter.addEventListener('click', closePhotoPreviewModal);
    }
    if (photoModalBackdrop) {
      photoModalBackdrop.addEventListener('click', closePhotoPreviewModal);
    }
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && photoPreviewModal && !photoPreviewModal.hidden) {
        closePhotoPreviewModal();
      }
    });

    if (customForm) {
      customForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        if (isSubmittingCustom) return;

        const liveFile = (fileInput && fileInput.files && fileInput.files.length > 0) ? fileInput.files[0] : null;
        if (!bufferedPhotoBlob && !liveFile) {
          showError('Please upload a photo for your custom cover.');
          return;
        }

        isSubmittingCustom = true;
        const submitBtn = document.getElementById('submitCustomCoverBtn');
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.setAttribute('aria-busy', 'true');
        }
        if (window.PrintcasyLoader) {
          window.PrintcasyLoader.show({
            text: 'Personalizing your cover & uploading photo...',
            timeout: 30000
          });
        }

        try {
          let uploadBlob = bufferedPhotoBlob;
          let uploadName = bufferedPhotoName || (liveFile ? liveFile.name : 'custom-photo.jpg');
          if (!uploadBlob && liveFile) {
            if (typeof liveFile.arrayBuffer === 'function') {
              const buf = await liveFile.arrayBuffer();
              uploadBlob = new Blob([buf], { type: liveFile.type || 'image/jpeg' });
            } else {
              uploadBlob = liveFile;
            }
          }

          const fd = new FormData(customForm);
          fd.set('photo', uploadBlob, uploadName);

          const resp = await fetch(customForm.getAttribute('action') || 'add-to-cart.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: {
              'Accept': 'application/json',
              'X-Requested-With': 'XMLHttpRequest'
            }
          });

          const rawText = await resp.text();
          let data = null;
          try {
            data = rawText ? JSON.parse(rawText) : null;
          } catch (parseErr) {
            data = null;
          }

          if (!resp.ok || !data || data.ok !== true) {
            const serverErr = (data && typeof data.error === 'string' && data.error.trim())
              ? data.error.trim()
              : ('Server returned HTTP ' + resp.status);
            throw new Error(serverErr);
          }

          const redirectTarget = (typeof data.redirect === 'string') ? data.redirect.trim() : '';
          const isSafeLocalRedirect = redirectTarget !== ''
            && !/^[a-zA-Z][a-zA-Z0-9+.-]*:/.test(redirectTarget)
            && !redirectTarget.startsWith('//');
          if (!isSafeLocalRedirect) {
            throw new Error('Unexpected server response. Please refresh and check your cart.');
          }

          window.location.href = redirectTarget;
          return;
        } catch (err) {
          isSubmittingCustom = false;
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.removeAttribute('aria-busy');
          }
          if (window.PrintcasyLoader) {
            window.PrintcasyLoader.hide();
          }
          showError(err && err.message ? err.message : 'Upload failed due to a network error. Please try again.');
        }
      });
    }

    // Dropzone Click
    if (dropzone) {
      dropzone.addEventListener('click', () => {
        if (fileInput) fileInput.click();
      });

      // Drag and Drop
      ['dragenter', 'dragover'].forEach(eventName => {
        dropzone.addEventListener(eventName, (e) => {
          e.preventDefault();
          e.stopPropagation();
          dropzone.classList.add('drag-active');
        }, false);
      });

      ['dragleave', 'drop'].forEach(eventName => {
        dropzone.addEventListener(eventName, (e) => {
          e.preventDefault();
          e.stopPropagation();
          dropzone.classList.remove('drag-active');
        }, false);
      });

      dropzone.addEventListener('drop', (e) => {
        const dt = e.dataTransfer;
        if (dt && dt.files && dt.files.length > 0) {
          // If multiple files dropped, only take the first one
          const file = dt.files[0];
          if (fileInput) {
            // Assign to file input using DataTransfer
            const transfer = new DataTransfer();
            transfer.items.add(file);
            fileInput.files = transfer.files;
          }
          handleFile(file);
        }
      });
    }

    // File Input change
    if (fileInput) {
      fileInput.addEventListener('change', function() {
        if (this.files && this.files.length > 0) {
          handleFile(this.files[0]);
        }
      });
    }

    // Replace Photo Button
    if (btnReplacePhoto) {
      btnReplacePhoto.addEventListener('click', () => {
        if (fileInput) fileInput.click();
      });
    }

    // Remove Photo Button
    if (btnRemovePhoto) {
      btnRemovePhoto.addEventListener('click', resetUpload);
    }

    // 3. Quantity Controls & Total Calculation
    function updateQuantity(val) {
      let q = parseInt(val, 10);
      if (isNaN(q) || q < 1) q = 1;
      if (q > 99) q = 99;
      if (qtyInput) qtyInput.value = q;
      
      const total = basePrice * q;
      if (btnTotalSub) {
        btnTotalSub.textContent = `— ₹${Math.round(total).toLocaleString('en-IN')}`;
      }
    }

    if (qtyMinus) {
      qtyMinus.addEventListener('click', () => {
        const current = parseInt(qtyInput.value, 10) || 1;
        updateQuantity(current - 1);
      });
    }

    if (qtyPlus) {
      qtyPlus.addEventListener('click', () => {
        const current = parseInt(qtyInput.value, 10) || 1;
        updateQuantity(current + 1);
      });
    }

    if (qtyInput) {
      qtyInput.addEventListener('change', function() {
        updateQuantity(this.value);
      });
    }

    // Initial run
    updateQuantity(1);

  })();
  </script>

<?php
include __DIR__ . '/includes/footer.php';
?>
