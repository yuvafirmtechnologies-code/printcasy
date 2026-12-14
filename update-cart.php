<?php
/**
 * CoverCraft - Mobile Cover Store
 * Update Cart Controller (Phase 3)
 *
 * Handles:
 * 1. Quantity adjustments (increment, decrement, or input change) on cart.php
 * 2. Editing existing item customization (brand, model, replacement photo)
 * Validates session ownership and CSRF protection on all updates.
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: cart.php');
    exit;
}

// 1. Verify CSRF token
$csrfToken = $_POST['_csrf_token'] ?? '';
if (!verify_csrf_token($csrfToken)) {
    $_SESSION['flash_error'] = 'Security validation failed or session expired. Please try again.';
    header('Location: cart.php');
    exit;
}

$cartItemId = isset($_POST['cart_item_id']) ? (int) $_POST['cart_item_id'] : 0;
if ($cartItemId <= 0) {
    $_SESSION['flash_error'] = 'Invalid cart item specified.';
    header('Location: cart.php');
    exit;
}

// Verify item exists and belongs to current session
$cartItem = get_cart_item_by_id($cartItemId);
if (!$cartItem) {
    $_SESSION['flash_error'] = 'The requested cart item does not exist in your current cart.';
    header('Location: cart.php');
    exit;
}

$action = trim($_POST['action'] ?? '');

// -------------------------------------------------------------------------
// Case A: Quantity Update from cart.php
// -------------------------------------------------------------------------
if ($action === 'update_qty' || isset($_POST['quantity']) && $action !== 'update_customization') {
    $quantity = (int) ($_POST['quantity'] ?? 1);
    
    if ($quantity <= 0) {
        $removed = remove_cart_item($cartItemId);
        if ($removed) {
            $_SESSION['flash_success'] = 'Item removed from your cart.';
        } else {
            $_SESSION['flash_error'] = 'Failed to remove item from cart.';
        }
    } else {
        $quantity = min(99, $quantity);
        $updated = update_cart_quantity($cartItemId, $quantity);
        if ($updated) {
            $_SESSION['flash_success'] = 'Cart quantity updated.';
        } else {
            $_SESSION['flash_error'] = 'Could not update quantity.';
        }
    }

    header('Location: cart.php');
    exit;
}

// -------------------------------------------------------------------------
// Case B: Edit Customization (Brand, Model, and Optional Replacement Photo)
// -------------------------------------------------------------------------
if ($action === 'update_customization') {
    $brand = trim($_POST['phone_brand'] ?? '');
    $model = trim($_POST['phone_model'] ?? '');
    $keepExisting = isset($_POST['keep_existing_photo']) && $_POST['keep_existing_photo'] === '1';
    $productSlug = trim($_POST['product_slug'] ?? $cartItem['product_slug']);
    $editRedirect = "product.php?slug=" . urlencode($productSlug) . "&edit_cart_item=" . $cartItemId;

    // Validate brand and model against JSON catalogue
    if ($brand === '' || $model === '') {
        $_SESSION['flash_error'] = 'Please select both your phone brand and model.';
        header("Location: $editRedirect");
        exit;
    }

    if (!is_valid_brand($brand)) {
        $_SESSION['flash_error'] = "The selected phone brand '{$brand}' is not supported.";
        header("Location: $editRedirect");
        exit;
    }

    if (!is_valid_model($brand, $model)) {
        $_SESSION['flash_error'] = "The selected model '{$model}' is not valid for brand '{$brand}'.";
        header("Location: $editRedirect");
        exit;
    }

    $newPhotoMeta = null;

    // Check if customer uploaded a replacement photo
    if (isset($_FILES['photo']) && is_array($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $valResult = validate_uploaded_photo($_FILES['photo']);
        if (!$valResult['valid']) {
            $_SESSION['flash_error'] = $valResult['error'];
            header("Location: $editRedirect");
            exit;
        }

        try {
            $newPhotoMeta = store_uploaded_photo($_FILES['photo'], $valResult);
        } catch (Throwable $e) {
            $_SESSION['flash_error'] = 'Failed to store replacement photo: ' . $e->getMessage();
            header("Location: $editRedirect");
            exit;
        }
    } elseif (!$keepExisting) {
        $_SESSION['flash_error'] = 'Please either upload a new photo or keep the existing photo.';
        header("Location: $editRedirect");
        exit;
    }

    // Apply the customization update
    $success = update_cart_item_customization($cartItemId, $brand, $model, $newPhotoMeta);
    if ($success) {
        $_SESSION['flash_success'] = 'Cover customization updated for ' . htmlspecialchars($brand . ' ' . $model) . '!';
        header('Location: cart.php');
        exit;
    } else {
        $_SESSION['flash_error'] = 'Failed to update cover customization. Please try again.';
        header("Location: $editRedirect");
        exit;
    }
}

// Fallback
header('Location: cart.php');
exit;

