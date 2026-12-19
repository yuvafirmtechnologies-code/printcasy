<?php
/**
 * CoverCraft - Admin Edit Product & Gallery Manager (Phase 5)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin', 'product_manager']);

$pdo = getDB();
$productId = (int) ($_GET['id'] ?? ($_POST['product_id'] ?? 0));

if ($productId <= 0) {
    header('Location: products.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM `products` WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $productId]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    set_admin_flash('error', "Product #{$productId} not found.");
    header('Location: products.php');
    exit;
}

$error = '';

// Handle Image Management Actions (Set Primary, Delete Image, Add Image)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        $error = 'CSRF validation failed. Action aborted.';
    } else {
        $action = $_POST['action'] ?? 'update_product';

        if ($action === 'set_primary_image') {
            $imageId = (int) ($_POST['image_id'] ?? 0);
            if ($imageId > 0) {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE `product_images` SET `is_primary` = 0 WHERE `product_id` = :pid")->execute([':pid' => $productId]);
                $pdo->prepare("UPDATE `product_images` SET `is_primary` = 1 WHERE `id` = :id AND `product_id` = :pid")->execute([':id' => $imageId, ':pid' => $productId]);
                $pdo->commit();
                set_admin_flash('success', 'Primary product image updated.');
                header("Location: product-edit.php?id={$productId}");
                exit;
            }
        } elseif ($action === 'delete_image') {
            $imageId = (int) ($_POST['image_id'] ?? 0);
            if ($imageId > 0) {
                // Ensure there is at least 1 image remaining
                $count = (int) $pdo->query("SELECT COUNT(*) FROM `product_images` WHERE `product_id` = {$productId}")->fetchColumn();
                if ($count <= 1) {
                    $error = 'Cannot delete the only remaining product image.';
                } else {
                    $pdo->prepare("DELETE FROM `product_images` WHERE `id` = :id AND `product_id` = :pid")->execute([':id' => $imageId, ':pid' => $productId]);
                    // If deleted image was primary, set another as primary
                    $hasPrimary = (int) $pdo->query("SELECT COUNT(*) FROM `product_images` WHERE `product_id` = {$productId} AND `is_primary` = 1")->fetchColumn();
                    if ($hasPrimary === 0) {
                        $pdo->prepare("UPDATE `product_images` SET `is_primary` = 1 WHERE `product_id` = :pid ORDER BY id ASC LIMIT 1")->execute([':pid' => $productId]);
                    }
                    set_admin_flash('success', 'Product image removed.');
                    header("Location: product-edit.php?id={$productId}");
                    exit;
                }
            }
        } elseif ($action === 'upload_image') {
            if (!empty($_FILES['new_image']['name']) && $_FILES['new_image']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['new_image'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);

                if ($file['size'] <= 0 || $file['size'] > MAX_UPLOAD_BYTES) {
                    $error = 'Image exceeds the maximum allowed size (' . round(MAX_UPLOAD_BYTES / (1024 * 1024)) . ' MB).';
                } elseif (!in_array($ext, $allowedExts, true) || !in_array($mime, ALLOWED_IMAGE_MIMES, true) || @getimagesize($file['tmp_name']) === false) {
                    $error = 'Image must be a valid JPG, PNG, or WebP file.';
                } else {
                    $destDir = ROOT_PATH . '/assets/images/products';
                    if (!is_dir($destDir)) {
                        @mkdir($destDir, 0755, true);
                    }
                    $imageFilename = "custom-{$product['slug']}-" . bin2hex(random_bytes(8)) . ".{$ext}";
                    $destPath = $destDir . DIRECTORY_SEPARATOR . $imageFilename;
                    if (move_uploaded_file($file['tmp_name'], $destPath)) {
                        $relPath = "assets/images/products/{$imageFilename}";
                        $isPrimary = (!empty($_POST['make_primary'])) ? 1 : 0;
                        if ($isPrimary) {
                            $pdo->prepare("UPDATE `product_images` SET `is_primary` = 0 WHERE `product_id` = :pid")->execute([':pid' => $productId]);
                        }
                        $pdo->prepare("
                            INSERT INTO `product_images` (`product_id`, `image_path`, `alt_text`, `is_primary`, `display_order`)
                            VALUES (:pid, :path, :alt, :pri, 0)
                        ")->execute([
                            ':pid'  => $productId,
                            ':path' => $relPath,
                            ':alt'  => $product['product_name'],
                            ':pri'  => $isPrimary
                        ]);
                        set_admin_flash('success', 'New product image added to gallery.');
                        header("Location: product-edit.php?id={$productId}");
                        exit;
                    } else {
                        $error = 'Failed to save uploaded image.';
                    }
                }
            } else {
                $error = 'Please select a valid image file to upload.';
            }
        } elseif ($action === 'upload_video') {
            $hasVideoCol = (bool) $pdo->query("SHOW COLUMNS FROM `products` LIKE 'video_path'")->fetch();
            if (!$hasVideoCol) {
                $error = 'Product preview video storage is not enabled in the current database schema.';
            } elseif (!empty($_FILES['preview_video']['name']) && $_FILES['preview_video']['error'] === UPLOAD_ERR_OK) {
                $vFile = $_FILES['preview_video'];
                $vExt = strtolower(pathinfo($vFile['name'], PATHINFO_EXTENSION));
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $vMime = $finfo->file($vFile['tmp_name']);

                // Strict format verification: Reject MKV and non-browser formats with clear message
                if ($vExt === 'mkv' || $vMime === 'video/x-matroska') {
                    $error = "MKV and other unsupported formats cannot be played directly in web browsers. Please upload an MP4 (H.264) or WebM video file, or convert your MKV video to MP4 first.";
                } elseif (!in_array($vExt, ALLOWED_VIDEO_EXTENSIONS, true) || !in_array($vMime, ALLOWED_VIDEO_MIMES, true)) {
                    $error = "Preview video must be a valid MP4 (H.264) or WebM file.";
                } elseif ($vFile['size'] > MAX_VIDEO_BYTES) {
                    $maxMb = round(MAX_VIDEO_BYTES / (1024 * 1024));
                    $error = "Preview video exceeds maximum allowed size of {$maxMb}MB.";
                } else {
                    // Safe replacement: remove old video file if present
                    if (!empty($product['video_path'])) {
                        $oldPath = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $product['video_path']);
                        if (file_exists($oldPath) && is_file($oldPath)) {
                            @unlink($oldPath);
                        }
                    }

                    $videoDestDir = defined('PRODUCT_VIDEOS_PATH') ? PRODUCT_VIDEOS_PATH : (ROOT_PATH . '/assets/videos/products');
                    if (!is_dir($videoDestDir)) {
                        @mkdir($videoDestDir, 0755, true);
                    }

                    $videoFilename = "preview-{$product['slug']}-" . bin2hex(random_bytes(6)) . "-" . time() . ".{$vExt}";
                    $videoDestPath = $videoDestDir . DIRECTORY_SEPARATOR . $videoFilename;

                    if (move_uploaded_file($vFile['tmp_name'], $videoDestPath)) {
                        $relPath = "assets/videos/products/{$videoFilename}";
                        $upStmt = $pdo->prepare("UPDATE `products` SET `video_path` = :vpath, `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id");
                        $upStmt->execute([':vpath' => $relPath, ':id' => $productId]);

                        set_admin_flash('success', 'Product preview video saved successfully.');
                        header("Location: product-edit.php?id={$productId}");
                        exit;
                    } else {
                        $error = 'Failed to save uploaded video file.';
                    }
                }
            } else {
                $error = 'Please select a valid video file (MP4 or WebM) to upload.';
            }
        } elseif ($action === 'remove_video') {
            $hasVideoCol = (bool) $pdo->query("SHOW COLUMNS FROM `products` LIKE 'video_path'")->fetch();
            if (!$hasVideoCol) {
                $error = 'Product preview video storage is not enabled in the current database schema.';
            } elseif (!empty($product['video_path'])) {
                $oldPath = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $product['video_path']);
                if (file_exists($oldPath) && is_file($oldPath)) {
                    @unlink($oldPath);
                }
                $upStmt = $pdo->prepare("UPDATE `products` SET `video_path` = NULL, `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id");
                $upStmt->execute([':id' => $productId]);

                set_admin_flash('success', 'Preview video removed from product.');
                header("Location: product-edit.php?id={$productId}");
                exit;
            } else {
                $error = 'No preview video assigned to this product.';
            }
        } elseif ($action === 'update_product') {
            $name = sanitize_text($_POST['product_name'] ?? '');
            $slug = trim(strtolower($_POST['slug'] ?? ''));
            $regPriceRaw = trim($_POST['regular_price'] ?? ($_POST['price'] ?? ''));
            $salePriceRaw = trim($_POST['sale_price'] ?? '');
            $status = $_POST['status'] ?? 'active';
            $desc = trim($_POST['description'] ?? '');
            $specs = trim($_POST['specifications'] ?? '');

            // Validate Regular Price
            $regularPrice = 0.0;
            if ($regPriceRaw === '' || !is_numeric($regPriceRaw)) {
                $error = 'Regular Price is required and must be a valid number.';
            } else {
                $regularPrice = round((float) $regPriceRaw, 2);
                if ($regularPrice <= 0) {
                    $error = 'Regular Price must be greater than zero.';
                }
            }

            // Validate Sale Price (Optional)
            $salePrice = null;
            if (empty($error) && $salePriceRaw !== '') {
                if (!is_numeric($salePriceRaw)) {
                    $error = 'Sale Price must be a valid number.';
                } else {
                    $saleVal = round((float) $salePriceRaw, 2);
                    if ($saleVal < 0) {
                        $error = 'Sale Price cannot be negative.';
                    } elseif ($saleVal >= $regularPrice) {
                        $error = 'Sale Price (₹' . number_format($saleVal, 2) . ') must be strictly lower than Regular Price (₹' . number_format($regularPrice, 2) . ').';
                    } else {
                        $salePrice = $saleVal;
                    }
                }
            }

            // Effective selling price: Sale Price if present and lower, else Regular Price
            $effectivePrice = ($salePrice !== null && $salePrice > 0) ? $salePrice : $regularPrice;

            if (empty($error)) {
                if (strlen($name) < 3) {
                    $error = 'Product name must be at least 3 characters.';
                } elseif (strlen($slug) < 3 || !preg_match('/^[a-z0-9-]+$/', $slug)) {
                    $error = 'Slug must contain only lowercase alphanumeric characters and hyphens.';
                } elseif (!in_array($status, ['active', 'inactive', 'draft'], true)) {
                    $error = 'Invalid status selected.';
                } else {
                    // Check slug uniqueness excluding self
                    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM `products` WHERE `slug` = :slug AND `id` != :id");
                    $checkStmt->execute([':slug' => $slug, ':id' => $productId]);
                    if ((int) $checkStmt->fetchColumn() > 0) {
                        $error = "The slug '{$slug}' is already in use by another product.";
                    } else {
                        $upStmt = $pdo->prepare("
                            UPDATE `products`
                            SET `product_name`   = :name,
                                `slug`           = :slug,
                                `regular_price`  = :reg_price,
                                `sale_price`     = :sale_price,
                                `price`          = :price,
                                `status`         = :status,
                                `description`    = :desc,
                                `specifications` = :specs,
                                `updated_at`     = CURRENT_TIMESTAMP
                            WHERE `id` = :id
                        ");
                        $upStmt->execute([
                            ':name'       => $name,
                            ':slug'       => $slug,
                            ':reg_price'  => $regularPrice,
                            ':sale_price' => $salePrice,
                            ':price'      => $effectivePrice,
                            ':status'     => $status,
                            ':desc'       => $desc,
                            ':specs'      => $specs,
                            ':id'         => $productId
                        ]);

                        set_admin_flash('success', "Product #{$productId} updated successfully.");
                        header("Location: product-edit.php?id={$productId}");
                        exit;
                    }
                }
            }
        }
    }
}

// Fetch images for gallery
$imagesStmt = $pdo->prepare("SELECT * FROM `product_images` WHERE `product_id` = :pid ORDER BY `is_primary` DESC, `id` ASC");
$imagesStmt->execute([':pid' => $productId]);
$images = $imagesStmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Edit Product: ' . ($product['product_name'] ?? '') . ' — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Edit Product: <?= e($product['product_name']) ?></h1>
    <p>Update product specifications, pricing, and gallery images.</p>
  </div>
  <div class="page-header-actions">
    <a href="../product.php?slug=<?= urlencode($product['slug']) ?>" target="_blank" class="secondary-btn">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
      <span>View Live</span>
    </a>
    <a href="products.php" class="secondary-btn">
      <span>Back to Products</span>
    </a>
  </div>
</div>

<?php if (!empty($error)): ?>
  <div class="alert-box alert-error" role="alert" style="margin-bottom: 1.5rem;">
    <span class="alert-message"><?= e($error) ?></span>
  </div>
<?php endif; ?>

<div class="admin-grid-aside">
  <!-- Left Column: Core Product Details -->
  <div class="admin-card">
    <div class="admin-card-header">
      <h2 class="admin-card-title">General Specifications</h2>
    </div>
    <div class="admin-card-body">
      <form method="POST" action="product-edit.php?id=<?= $productId ?>" class="form-grid" novalidate>
        <?= admin_csrf_field() ?>
        <input type="hidden" name="action" value="update_product">
        <input type="hidden" name="product_id" value="<?= $productId ?>">

        <div class="form-row-2col">
          <div class="form-group">
            <label for="product_name" class="form-label">Product Name <span class="label-required">*</span></label>
            <input type="text" id="product_name" name="product_name" class="form-input" value="<?= e($product['product_name']) ?>" required>
          </div>

          <div class="form-group">
            <label for="slug" class="form-label">URL Slug <span class="label-required">*</span></label>
            <input type="text" id="slug" name="slug" class="form-input" value="<?= e($product['slug']) ?>" required>
          </div>
        </div>

        <div class="form-row-2col">
          <div class="form-group">
            <label for="regular_price" class="form-label">Regular Price (INR ₹) <span class="label-required">*</span></label>
            <input type="number" id="regular_price" name="regular_price" step="0.01" min="0.01" class="form-input" value="<?= e($_POST['regular_price'] ?? (string)($product['regular_price'] ?? $product['price'])) ?>" placeholder="e.g. 499.00" required>
            <small style="color: var(--admin-text-muted); font-size: 0.75rem;">Standard catalog MRP price shown to customers.</small>
          </div>

          <div class="form-group">
            <label for="sale_price" class="form-label">Sale Price (INR ₹) <span class="label-optional">(Optional)</span></label>
            <input type="number" id="sale_price" name="sale_price" step="0.01" min="0" class="form-input" value="<?= e($_POST['sale_price'] ?? ($product['sale_price'] !== null ? (string)$product['sale_price'] : '')) ?>" placeholder="e.g. 349.00 (Leave blank if no sale)">
            <small style="color: var(--admin-text-muted); font-size: 0.75rem;">Discounted price offered to customers. Leave blank to sell at Regular Price.</small>
          </div>
        </div>

        <div class="form-group">
          <label for="status" class="form-label">Storefront Status <span class="label-required">*</span></label>
          <select id="status" name="status" class="form-select" required>
            <option value="active" <?= ($product['status'] === 'active') ? 'selected' : '' ?>>Active (Visible)</option>
            <option value="inactive" <?= ($product['status'] === 'inactive') ? 'selected' : '' ?>>Inactive (Hidden)</option>
            <option value="draft" <?= ($product['status'] === 'draft') ? 'selected' : '' ?>>Draft</option>
          </select>
        </div>

        <div class="form-group">
          <label for="description" class="form-label">Product Description</label>
          <textarea id="description" name="description" class="form-input" rows="4"><?= e($product['description'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
          <label for="specifications" class="form-label">Technical Specifications <span class="label-optional">(One specification per line)</span></label>
          <textarea id="specifications" name="specifications" class="form-input" rows="5"><?= e($product['specifications'] ?? '') ?></textarea>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1rem;">
          <a href="products.php" class="secondary-btn">Cancel</a>
          <button type="submit" class="primary-btn">
            <span>Save Product Changes</span>
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Right Column: Image Gallery Manager -->
  <div style="display: flex; flex-direction: column; gap: 1.5rem;">
    <div class="admin-card">
      <div class="admin-card-header">
        <h2 class="admin-card-title">Gallery Images (<?= count($images) ?>)</h2>
      </div>
      <div class="admin-card-body">
        <div style="display: flex; flex-direction: column; gap: 1rem;">
          <?php foreach ($images as $img): ?>
            <div style="display: flex; align-items: center; justify-content: space-between; padding: 0.75rem; border: 1px solid var(--admin-border); border-radius: 6px; background: #f8fafc;">
              <div style="display: flex; align-items: center; gap: 0.75rem;">
                <img src="../<?= e($img['image_path']) ?>" alt="Thumbnail" style="width: 48px; height: 48px; object-fit: contain; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 4px; padding: 2px;">
                <div>
                  <?php if ($img['is_primary']): ?>
                    <span class="badge-status status-paid" style="font-size: 0.625rem;">PRIMARY COVER</span>
                  <?php else: ?>
                    <span style="font-size: 0.6875rem; color: var(--admin-text-muted);">Gallery View</span>
                  <?php endif; ?>
                </div>
              </div>

              <div style="display: flex; align-items: center; gap: 0.35rem;">
                <?php if (!$img['is_primary']): ?>
                  <form method="POST" action="product-edit.php?id=<?= $productId ?>" style="display: inline;">
                    <?= admin_csrf_field() ?>
                    <input type="hidden" name="action" value="set_primary_image">
                    <input type="hidden" name="image_id" value="<?= (int) $img['id'] ?>">
                    <button type="submit" class="secondary-btn btn-sm" title="Make this image primary">
                      <span>Set Primary</span>
                    </button>
                  </form>

                  <form method="POST" action="product-edit.php?id=<?= $productId ?>" style="display: inline;">
                    <?= admin_csrf_field() ?>
                    <input type="hidden" name="action" value="delete_image">
                    <input type="hidden" name="image_id" value="<?= (int) $img['id'] ?>">
                    <button type="submit" class="secondary-btn btn-sm btn-confirm-delete" style="color: #dc2626;" data-confirm-message="Remove this image from gallery?">
                      <span>Remove</span>
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <!-- Add Image Sub-form -->
        <hr style="border: none; border-top: 1px dashed var(--admin-border); margin: 1.5rem 0;">
        <h3 style="font-size: 0.9375rem; font-weight: 700; margin: 0 0 0.75rem 0;">Upload Additional Image</h3>
        <form method="POST" action="product-edit.php?id=<?= $productId ?>" enctype="multipart/form-data" class="form-grid" novalidate>
          <?= admin_csrf_field() ?>
          <input type="hidden" name="action" value="upload_image">
          <input type="hidden" name="product_id" value="<?= $productId ?>">

          <div class="form-group">
            <input type="file" name="new_image" class="form-input" accept="image/jpeg,image/png,image/webp" required>
          </div>

          <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.8125rem; cursor: pointer;">
            <input type="checkbox" name="make_primary" value="1">
            <span>Set as primary image immediately</span>
          </label>

          <button type="submit" class="secondary-btn full-btn" style="margin-top: 0.5rem;">
            <span>Upload Image</span>
          </button>
        </form>
      </div>
    </div>

    <!-- Preview Video Manager Card -->
    <div class="admin-card">
      <div class="admin-card-header">
        <h2 class="admin-card-title">Preview Video</h2>
      </div>
      <div class="admin-card-body">
        <?php 
          $hasVideo = !empty($product['video_path']) && file_exists(ROOT_PATH . DIRECTORY_SEPARATOR . $product['video_path']);
        ?>
        <?php if ($hasVideo): ?>
          <?php 
            $vFull = ROOT_PATH . DIRECTORY_SEPARATOR . $product['video_path'];
            $vSize = file_exists($vFull) ? filesize($vFull) : 0;
            $vSizeMb = $vSize >= 1048576 ? number_format($vSize / 1048576, 2) . ' MB' : round($vSize / 1024) . ' KB';
            $vExt = strtoupper(pathinfo($product['video_path'], PATHINFO_EXTENSION));
          ?>
          <div style="background: #0f172a; border-radius: 6px; overflow: hidden; margin-bottom: 0.75rem;">
            <video 
              src="../<?= e($product['video_path']) ?>" 
              controls 
              muted 
              autoplay 
              loop 
              playsinline
              style="width: 100%; max-height: 180px; display: block; object-fit: contain;"
            >
              Your browser does not support video preview.
            </video>
          </div>

          <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem; font-size: 0.8125rem;">
            <div>
              <span class="badge-status status-active" style="font-size: 0.65rem;"><?= e($vExt) ?></span>
              <span style="color: var(--admin-text-muted); margin-left: 0.35rem;"><?= e($vSizeMb) ?></span>
            </div>
            
            <form method="POST" action="product-edit.php?id=<?= $productId ?>" style="display: inline;">
              <?= admin_csrf_field() ?>
              <input type="hidden" name="action" value="remove_video">
              <input type="hidden" name="product_id" value="<?= $productId ?>">
              <button type="submit" class="secondary-btn btn-sm btn-confirm-delete" style="color: #dc2626;" data-confirm-message="Are you sure you want to remove this preview video?">
                <span>Remove Video</span>
              </button>
            </form>
          </div>

          <hr style="border: none; border-top: 1px dashed var(--admin-border); margin: 1rem 0;">
          <h3 style="font-size: 0.875rem; font-weight: 700; margin: 0 0 0.5rem 0;">Replace Preview Video</h3>
          <form method="POST" action="product-edit.php?id=<?= $productId ?>" enctype="multipart/form-data" class="form-grid" novalidate>
            <?= admin_csrf_field() ?>
            <input type="hidden" name="action" value="upload_video">
            <input type="hidden" name="product_id" value="<?= $productId ?>">
            <div class="form-group">
              <input type="file" name="preview_video" class="form-input" accept="video/mp4,video/webm" required>
              <small style="color: var(--admin-text-muted); font-size: 0.75rem;">MP4 (H.264) or WebM (max 20MB). Replaces current video.</small>
            </div>
            <button type="submit" class="secondary-btn full-btn" style="margin-top: 0.25rem;">
              <span>Replace Video</span>
            </button>
          </form>

        <?php else: ?>
          <div style="text-align: center; padding: 1.25rem 0.5rem; background: #f8fafc; border: 1px dashed var(--admin-border); border-radius: 6px; margin-bottom: 1rem;">
            <div style="font-size: 1.5rem; margin-bottom: 0.25rem;" aria-hidden="true">🎬</div>
            <p style="font-size: 0.8125rem; color: var(--admin-text-muted); margin: 0;">No preview video assigned.<br>Storefront currently displays primary image.</p>
          </div>

          <h3 style="font-size: 0.875rem; font-weight: 700; margin: 0 0 0.5rem 0;">Upload Preview Video</h3>
          <form method="POST" action="product-edit.php?id=<?= $productId ?>" enctype="multipart/form-data" class="form-grid" novalidate>
            <?= admin_csrf_field() ?>
            <input type="hidden" name="action" value="upload_video">
            <input type="hidden" name="product_id" value="<?= $productId ?>">
            <div class="form-group">
              <input type="file" name="preview_video" class="form-input" accept="video/mp4,video/webm" required>
              <small style="color: var(--admin-text-muted); font-size: 0.75rem;">Short 5–10s looping video (MP4 or WebM, max 20MB).</small>
            </div>
            <button type="submit" class="primary-btn full-btn" style="margin-top: 0.25rem;">
              <span>Upload Video</span>
            </button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

