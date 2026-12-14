<?php
/**
 * CoverCraft - Mobile Cover Store
 * Remove From Cart Controller (Phase 3)
 *
 * Deletes a cart item and safely removes its associated custom photo from disk.
 * Enforces session ownership and CSRF protection.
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

// 2. Validate cart item ID
$cartItemId = isset($_POST['cart_item_id']) ? (int) $_POST['cart_item_id'] : 0;
if ($cartItemId <= 0) {
    $_SESSION['flash_error'] = 'Invalid cart item specified.';
    header('Location: cart.php');
    exit;
}

// 3. Remove item (includes disk cleanup and session check)
$removed = remove_cart_item($cartItemId);

if ($removed) {
    $_SESSION['flash_success'] = 'Item successfully removed from your cart.';
} else {
    $_SESSION['flash_error'] = 'Could not remove item. It may have already been removed or does not belong to your session.';
}

header('Location: cart.php');
exit;

