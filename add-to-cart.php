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

$isAjax = (
    strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
    || str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
);

$respondError = static function (string $message, string $targetUrl, int $statusCode = 400, array $oldInput = []) use ($isAjax): void {
    if ($isAjax) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'    => false,
            'error' => $message,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $_SESSION['flash_error'] = $message;
    if (!empty($oldInput)) {
        $_SESSION['flash_old_input'] = $oldInput;
    }
    header("Location: $targetUrl");
    exit;
};

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($isAjax) {
        $respondError('Invalid request method.', 'index.php', 405);
    }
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
    $respondError('Your session has expired or the security token was invalid. Please try again.', $redirectUrl, 403);
}

// 2. Validate Product
$productId = isset($_POST['product_id']) ? (int) $_POST['product_id'] : 0;
if ($productId <= 0) {
    $respondError('Invalid product selected.', $redirectUrl, 400);
}

$pdo = getDB();
$stmt = $pdo->prepare("SELECT id, product_name, slug, price, status FROM `products` WHERE `id` = :id LIMIT 1");
$stmt->execute([':id' => $productId]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product || $product['status'] !== 'active') {
    $respondError('The selected cover style is currently unavailable.', 'index.php', 404);
}

// 3. Validate Phone Brand & Model
$brand = trim($_POST['phone_brand'] ?? '');
$model = trim($_POST['phone_model'] ?? '');

if ($brand === '' || $model === '') {
    $respondError('Please select both your phone brand and phone model.', $redirectUrl, 400, ['phone_brand' => $brand, 'phone_model' => $model]);
}

if (!is_valid_brand($brand)) {
    $respondError("The selected phone brand '{$brand}' is not supported.", $redirectUrl, 400, ['phone_brand' => $brand, 'phone_model' => $model]);
}

if (!is_valid_model($brand, $model)) {
    $respondError("The selected model '{$model}' is not valid for brand '{$brand}'.", $redirectUrl, 400, ['phone_brand' => $brand, 'phone_model' => $model]);
}

// 4. Validate Uploaded Customer Photo (Required for Custom Cover, Optional for Printed Covers)
$isCustom = (isset($_POST['is_custom']) && (string)$_POST['is_custom'] === '1') || 
            (isset($_FILES['photo']) && is_array($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE);

$photoMeta = null;

if ($isCustom) {
    if (!isset($_FILES['photo']) || !is_array($_FILES['photo']) || $_FILES['photo']['error'] === UPLOAD_ERR_NO_FILE) {
        $respondError('Please upload a photo for your customized cover.', $redirectUrl, 400, ['phone_brand' => $brand, 'phone_model' => $model]);
    }

    $valResult = validate_uploaded_photo($_FILES['photo']);
    if (!$valResult['valid']) {
        $respondError((string) $valResult['error'], $redirectUrl, 400, ['phone_brand' => $brand, 'phone_model' => $model]);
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

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'       => true,
            'redirect' => 'cart.php',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    header('Location: cart.php');
    exit;
} catch (Throwable $e) {
    error_log("Add to cart failure: " . $e->getMessage());
    if ($isAjax) {
        $respondError('Could not add cover to cart. Please try again.', $redirectUrl, 500);
    }
    $_SESSION['flash_error'] = 'Could not add cover to cart: ' . $e->getMessage();
    header("Location: $redirectUrl");
    exit;
}

