<?php
/**
 * CoverCraft - Admin Add Product (Phase 5)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin', 'product_manager']);

$pdo = getDB();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['_admin_csrf_token'] ?? null;
    if (!verify_admin_csrf_token($token)) {
        $error = 'CSRF validation failed. Please refresh and try again.';
    } else {
        $name = sanitize_text($_POST['product_name'] ?? '');
        $slug = trim(strtolower($_POST['slug'] ?? ''));
        $regPriceRaw = trim($_POST['regular_price'] ?? ($_POST['price'] ?? ''));
        $salePriceRaw = trim($_POST['sale_price'] ?? '');
        $status = $_POST['status'] ?? 'active';
        $desc = trim($_POST['description'] ?? '');
        $specs = trim($_POST['specifications'] ?? '');

        // Generate slug if empty
        if (empty($slug)) {
            $slug = preg_replace('/[^\w\s-]/', '', $name);
            $slug = preg_replace('/[\s_-]+/', '-', $slug);
            $slug = trim($slug, '-');
        }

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
            // Check slug uniqueness
            $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM `products` WHERE `slug` = :slug");
            $checkStmt->execute([':slug' => $slug]);
            if ((int) $checkStmt->fetchColumn() > 0) {
                $error = "The slug '{$slug}' is already in use by another product.";
            } else {
                // Insert product
                $pdo->beginTransaction();
                try {
                    $uploadedFilesToCleanup = [];
                    // Handle preview video upload if provided
                    $videoRelPath = null;
                    if (!empty($_FILES['preview_video']['name']) && $_FILES['preview_video']['error'] === UPLOAD_ERR_OK) {
                        $vFile = $_FILES['preview_video'];
                        $vExt = strtolower(pathinfo($vFile['name'], PATHINFO_EXTENSION));
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $vMime = $finfo->file($vFile['tmp_name']);

                        // Validate against unsupported formats (MKV etc.)
                        if ($vExt === 'mkv' || $vMime === 'video/x-matroska') {
                            throw new RuntimeException("MKV and other unsupported formats cannot be played directly in web browsers. Please upload an MP4 (H.264) or WebM video file, or convert your MKV video to MP4 first.");
                        }

                        if (!in_array($vExt, ALLOWED_VIDEO_EXTENSIONS, true) || !in_array($vMime, ALLOWED_VIDEO_MIMES, true)) {
                            throw new RuntimeException("Preview video must be a valid MP4 (H.264) or WebM file.");
                        }

                        if ($vFile['size'] > MAX_VIDEO_BYTES) {
                            $maxMb = round(MAX_VIDEO_BYTES / (1024 * 1024));
                            throw new RuntimeException("Preview video exceeds maximum allowed size of {$maxMb}MB.");
                        }

                        $videoDestDir = defined('PRODUCT_VIDEOS_PATH') ? PRODUCT_VIDEOS_PATH : (ROOT_PATH . '/assets/videos/products');
                        if (!is_dir($videoDestDir)) {
                            @mkdir($videoDestDir, 0755, true);
                        }

                        $videoFilename = "preview-{$slug}-" . bin2hex(random_bytes(6)) . "-" . time() . ".{$vExt}";
                        $videoDestPath = $videoDestDir . DIRECTORY_SEPARATOR . $videoFilename;
                        if (!move_uploaded_file($vFile['tmp_name'], $videoDestPath)) {
                            throw new RuntimeException("Failed to save uploaded preview video.");
                        }

                        $uploadedFilesToCleanup[] = $videoDestPath;
                        $videoRelPath = "assets/videos/products/{$videoFilename}";
                    }

                    $insertStmt = $pdo->prepare("
                        INSERT INTO `products` (`product_name`, `slug`, `regular_price`, `sale_price`, `price`, `status`, `description`, `specifications`, `video_path`)
                        VALUES (:name, :slug, :reg_price, :sale_price, :price, :status, :desc, :specs, :video_path)
                    ");
                    $insertStmt->execute([
                        ':name'       => $name,
                        ':slug'       => $slug,
                        ':reg_price'  => $regularPrice,
                        ':sale_price' => $salePrice,
                        ':price'      => $effectivePrice,
                        ':status'     => $status,
                        ':desc'       => $desc,
                        ':specs'      => $specs,
                        ':video_path' => $videoRelPath
                    ]);
                    $newId = (int) $pdo->lastInsertId();

                    // Handle primary image upload if provided
                    if (!empty($_FILES['product_image']['name']) && $_FILES['product_image']['error'] === UPLOAD_ERR_OK) {
                        $file = $_FILES['product_image'];
                        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                        $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime = $finfo->file($file['tmp_name']);

                        if ($file['size'] <= 0 || $file['size'] > MAX_UPLOAD_BYTES) {
                            throw new RuntimeException("Uploaded image exceeds the maximum allowed size (" . round(MAX_UPLOAD_BYTES / (1024 * 1024)) . " MB).");
                        }
                        if (!in_array($ext, $allowedExts, true) || !in_array($mime, ALLOWED_IMAGE_MIMES, true) || @getimagesize($file['tmp_name']) === false) {
                            throw new RuntimeException("Uploaded image must be a valid JPG, PNG, or WebP file.");
                        }

                        $destDir = ROOT_PATH . '/assets/images/products';
                        if (!is_dir($destDir)) {
                            @mkdir($destDir, 0755, true);
                        }
                        $imageFilename = "custom-{$slug}-" . bin2hex(random_bytes(8)) . ".{$ext}";
                        $destPath = $destDir . DIRECTORY_SEPARATOR . $imageFilename;
                        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                            throw new RuntimeException("Failed to save uploaded product image.");
                        }
                        $uploadedFilesToCleanup[] = $destPath;

                        $relPath = "assets/images/products/{$imageFilename}";
                        $imgStmt = $pdo->prepare("
                            INSERT INTO `product_images` (`product_id`, `image_path`, `alt_text`, `is_primary`, `display_order`)
                            VALUES (:pid, :path, :alt, 1, 0)
                        ");
                        $imgStmt->execute([
                            ':pid'  => $newId,
                            ':path' => $relPath,
                            ':alt'  => $name
                        ]);
                    } else {
                        // Default fallback primary image
                        $pdo->prepare("
                            INSERT INTO `product_images` (`product_id`, `image_path`, `alt_text`, `is_primary`, `display_order`)
                            VALUES (:pid, 'assets/images/products/cover-1-front.svg', :alt, 1, 0)
                        ")->execute([':pid' => $newId, ':alt' => $name]);
                    }

                    $pdo->commit();
                    set_admin_flash('success', "Product '{$name}' created successfully.");
                    header('Location: products.php');
                    exit;

                } catch (Throwable $e) {
                    $pdo->rollBack();
                    foreach ($uploadedFilesToCleanup as $tmpFile) {
                        if (is_file($tmpFile)) {
                            @unlink($tmpFile);
                        }
                    }
                    $error = "Failed to create product: " . $e->getMessage();
                }
            }
        }
        }
    }
}

$pageTitle = 'Add New Cover Product — PRINTCASY Admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header-row">
  <div class="page-title-group">
    <h1>Add New Cover Product</h1>
    <p>Create a new customizable mobile back cover item for the storefront.</p>
  </div>
  <div class="page-header-actions">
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

<div class="admin-card" style="max-width: 800px;">
  <div class="admin-card-header">
    <h2 class="admin-card-title">Product Details</h2>
  </div>
  <div class="admin-card-body">
    <form method="POST" action="product-add.php" enctype="multipart/form-data" class="form-grid" novalidate>
      <?= admin_csrf_field() ?>

      <div class="form-row-2col">
        <div class="form-group">
          <label for="product_name" class="form-label">Product Name <span class="label-required">*</span></label>
          <input type="text" id="product_name" name="product_name" class="form-input" value="<?= e($_POST['product_name'] ?? '') ?>" placeholder="e.g. Slim Armor Tough Case" required>
        </div>

        <div class="form-group">
          <label for="slug" class="form-label">URL Slug <span class="label-required">*</span></label>
          <input type="text" id="slug" name="slug" class="form-input" value="<?= e($_POST['slug'] ?? '') ?>" placeholder="e.g. slim-armor-tough-case" required>
          <small style="color: var(--admin-text-muted); font-size: 0.75rem;">Used in URL: product.php?slug=...</small>
        </div>
      </div>

      <div class="form-row-2col">
        <div class="form-group">
          <label for="regular_price" class="form-label">Regular Price (INR ₹) <span class="label-required">*</span></label>
          <input type="number" id="regular_price" name="regular_price" step="0.01" min="0.01" class="form-input" value="<?= e($_POST['regular_price'] ?? '499.00') ?>" placeholder="e.g. 499.00" required>
          <small style="color: var(--admin-text-muted); font-size: 0.75rem;">Standard catalog MRP price shown to customers.</small>
        </div>

        <div class="form-group">
          <label for="sale_price" class="form-label">Sale Price (INR ₹) <span class="label-optional">(Optional)</span></label>
          <input type="number" id="sale_price" name="sale_price" step="0.01" min="0" class="form-input" value="<?= e($_POST['sale_price'] ?? '') ?>" placeholder="e.g. 349.00 (Leave blank if no sale)">
          <small style="color: var(--admin-text-muted); font-size: 0.75rem;">Discounted price offered to customers. Leave blank to sell at Regular Price.</small>
        </div>
      </div>

      <div class="form-row-2col">
        <div class="form-group">
          <label for="status" class="form-label">Storefront Status <span class="label-required">*</span></label>
          <select id="status" name="status" class="form-select" required>
            <option value="active" <?= (($_POST['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active (Visible to customers)</option>
            <option value="inactive" <?= (($_POST['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>Inactive (Hidden)</option>
            <option value="draft" <?= (($_POST['status'] ?? '') === 'draft') ? 'selected' : '' ?>>Draft</option>
          </select>
        </div>

        <div class="form-group">
          <label for="product_image" class="form-label">Primary Product Cover Image <span class="label-optional">(JPG, PNG, WebP)</span></label>
          <input type="file" id="product_image" name="product_image" class="form-input" accept="image/jpeg,image/png,image/webp">
        </div>
      </div>

      <div class="form-group">
        <label for="preview_video" class="form-label">Preview Video <span class="label-optional">(Optional: MP4, WebM - Max 20MB)</span></label>
        <input type="file" id="preview_video" name="preview_video" class="form-input" accept="video/mp4,video/webm">
        <small style="color: var(--admin-text-muted); font-size: 0.75rem;">Short 5–10s looping preview. Autoplays muted on homepage & gallery.</small>
      </div>

      <div class="form-group">
        <label for="description" class="form-label">Product Description</label>
        <textarea id="description" name="description" class="form-input" rows="4" placeholder="Brief 2-3 line summary of material, grip, and finish..."><?= e($_POST['description'] ?? '') ?></textarea>
      </div>

      <div class="form-group">
        <label for="specifications" class="form-label">Technical Specifications <span class="label-optional">(One specification per line)</span></label>
        <textarea id="specifications" name="specifications" class="form-input" rows="4" placeholder="Material: Impact-resistant Polycarbonate&#10;Finish: Matte Smooth Texture&#10;Cutouts: Precision engineered per device"><?= e($_POST['specifications'] ?? '') ?></textarea>
      </div>

      <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1rem;">
        <a href="products.php" class="secondary-btn">Cancel</a>
        <button type="submit" class="primary-btn">
          <span>Create Product</span>
        </button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

