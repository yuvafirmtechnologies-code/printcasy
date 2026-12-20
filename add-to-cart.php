<?php
/**
 * CoverCraft - Mobile Cover Store
 * Add to Cart Controller (Phase 3)
 *
 * Validates CSRF token, product status, phone brand/model catalogue verification,
 * and secure photo upload validation (MIME, size, image content).
 * Creates a unique cart item and custom design record, then redirects to cart.php.
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();
enforce_feature_enabled('feature_cart', 'Shopping cart is currently disabled.');

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$productSlug = trim($_POST['product_slug'] ?? '');
$isCustomReq = (isset($_POST['is_custom']) && (string)$_POST['is_custom'] === '1');
if ($isCustomReq) {
    $qBrand = trim($_POST['phone_brand'] ?? '');
    $qModel = trim($_POST['phone_model'] ?? '');
    $qCoverType = strtoupper(trim($_POST['cover_type'] ?? ''));
    if ($qCoverType === '' && !empty($_POST['product_id'])) {
        $ctMeta = get_cover_type_by_product_id((int) $_POST['product_id']);
        $qCoverType = $ctMeta['code'] ?? '';
    }
    $qs = [];
    if ($qBrand !== '') $qs['brand'] = $qBrand;
    if ($qModel !== '') $qs['model'] = $qModel;
    if ($qCoverType !== '') $qs['cover_type'] = $qCoverType;
    $redirectUrl = 'customize.php' . (!empty($qs) ? '?' . http_build_query($qs) : '');
} else {
    $redirectUrl = $productSlug !== '' ? "product.php?slug=" . urlencode($productSlug) : 'index.php';
}

// 1. Verify CSRF Token
$csrfToken = $_POST['_csrf_token'] ?? '';
if (!verify_csrf_token($csrfToken)) {
    $_SESSION['flash_error'] = 'Your session has expired or the security token was invalid. Please try again.';
    header("Location: $redirectUrl");
    exit;
}

// 2. Validate Product
$productId = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
if ($productId <= 0) {
    $_SESSION['flash_error'] = 'Invalid product selected.';
    header("Location: $redirectUrl");
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare("SELECT id, product_name, slug, price, status FROM `products` WHERE `id` = :id LIMIT 1");
$stmt->execute([':id' => $productId]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product || $product['status'] !== 'active') {
    $_SESSION['flash_error'] = 'The selected cover style is currently unavailable.';
    header("Location: index.php");
    exit;
}

// 3. Validate Phone Brand & Model
$brand = trim($_POST['phone_brand'] ?? '');
$model = trim($_POST['phone_model'] ?? '');

if ($brand === '' || $model === '') {
    $_SESSION['flash_error'] = 'Please select both your phone brand and phone model.';
    $_SESSION['flash_old_input'] = ['phone_brand' => $brand, 'phone_model' => $model];
    header("Location: $redirectUrl");
    exit;
}

if (!is_valid_brand($brand)) {
    $_SESSION['flash_error'] = "The selected phone brand '{$brand}' is not supported.";
    $_SESSION['flash_old_input'] = ['phone_brand' => $brand, 'phone_model' => $model];
    header("Location: $redirectUrl");
    exit;
}

if (!is_valid_model($brand, $model)) {
    $_SESSION['flash_error'] = "The selected model '{$model}' is not valid for brand '{$brand}'.";
    $_SESSION['flash_old_input'] = ['phone_brand' => $brand, 'phone_model' => $model];
    header("Location: $redirectUrl");
    exit;
}

// 4. Validate Uploaded Customer Photo (Required for Custom Cover, Optional for Printed Covers)
$isCustom = (isset($_POST['is_custom']) && (string)$_POST['is_custom'] === '1') || 
            (isset($_FILES['photo']) && is_array($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE);

$photoMeta = null;

if ($isCustom) {
    if (!isset($_FILES['photo']) || !is_array($_FILES['photo']) || $_FILES['photo']['error'] === UPLOAD_ERR_NO_FILE) {
        $_SESSION['flash_error'] = 'Please upload a photo for your customized cover.';
        $_SESSION['flash_old_input'] = ['phone_brand' => $brand, 'phone_model' => $model];
        header("Location: $redirectUrl");
        exit;
    }

    $valResult = validate_uploaded_photo($_FILES['photo']);
    if (!$valResult['valid']) {
        $_SESSION['flash_error'] = $valResult['error'];
        $_SESSION['flash_old_input'] = ['phone_brand' => $brand, 'phone_model' => $model];
        header("Location: $redirectUrl");
        exit;
    }

    $photoMeta = store_uploaded_photo($_FILES['photo'], $valResult);
}

// 5. Quantity validation
$quantity = isset($_POST['quantity']) ? (int) $_POST['quantity'] : 1;
if ($quantity < 1) $quantity = 1;
if ($quantity > 99) $quantity = 99;

// 6. Securely Add to Cart Transactionally
try {
    $cartItemId = add_item_to_cart($productId, $brand, $model, $photoMeta, $quantity);

    unset($_SESSION['flash_old_input']);
    $itemDesc = $isCustom ? 'Customized cover' : 'Printed designer cover';
    $_SESSION['flash_success'] = "{$itemDesc} for " . htmlspecialchars($brand . ' ' . $model) . ' successfully added to your cart!';
    header('Location: cart.php');
    exit;
} catch (Throwable $e) {
    error_log("Add to cart failure: " . $e->getMessage());
    $_SESSION['flash_error'] = 'Could not add cover to cart: ' . $e->getMessage();
    header("Location: $redirectUrl");
    exit;
}

