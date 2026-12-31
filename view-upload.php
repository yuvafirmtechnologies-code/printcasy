<?php
/**
 * CoverCraft - Mobile Cover Store
 * Secure Customer Upload Viewer Endpoint (Phases 3 & 5)
 *
 * Serves customer-uploaded custom cover photos strictly to authorized owners:
 * 1. Store Administrators with a valid, active admin session (is_admin_logged_in).
 * 2. Active session owners for in-progress cart items (session_id match).
 * 3. Verified customers for order items belonging to their placed/active orders.
 *
 * Defenses:
 * - Strict Insecure Direct Object Reference (IDOR) prevention.
 * - Path traversal defense using basename() and realpath() boundary checks.
 * - Secure MIME detection via finfo against ALLOWED_IMAGE_MIMES whitelist.
 * - Anti-sniffing headers (X-Content-Type-Options: nosniff, private cache control).
 * - Generic error messages without leaking internal server paths or filenames.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/admin/includes/admin_auth.php';

start_secure_session();

/**
 * Deny access with a clean HTTP 403 response.
 */
function deny_upload_access(string $msg = '403 Forbidden: Access denied.'): void {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo $msg . "\n";
    exit;
}

/**
 * Return a clean HTTP 404 response.
 */
function upload_not_found(): void {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo "404 Not Found: The requested image could not be found.\n";
    exit;
}

$cartItemId = isset($_GET['cart_item_id']) ? (int) $_GET['cart_item_id'] : 0;
$orderItemId = isset($_GET['order_item_id']) ? (int) $_GET['order_item_id'] : 0;

if ($cartItemId <= 0 && $orderItemId <= 0) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo "400 Bad Request: Missing or invalid item ID.\n";
    exit;
}

// Check administrator authentication
$isAdmin = is_admin_logged_in();

$storedFilename = '';
$originalFilename = 'custom-photo.jpg';
$expectedMime = 'image/jpeg';

$pdo = getDB();

// -------------------------------------------------------------------------
// 1. ORDER ITEM PHOTO ACCESS & AUTHORIZATION
// -------------------------------------------------------------------------
if ($orderItemId > 0) {
    $stmt = $pdo->prepare("
        SELECT 
            oi.id AS order_item_id,
            oi.order_id,
            cd.stored_filename,
            cd.original_filename,
            cd.mime_type
        FROM `order_items` oi
        JOIN `orders` o ON oi.order_id = o.id
        LEFT JOIN `custom_designs` cd ON cd.order_item_id = oi.id
        WHERE oi.id = :oid
        LIMIT 1
    ");
    $stmt->execute([':oid' => $orderItemId]);
    $design = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$design || empty($design['stored_filename'])) {
        upload_not_found();
    }

    // Verify ownership: Admin or Customer Session Owner
    if (!$isAdmin) {
        $orderId = (int) $design['order_id'];
        $isAuthorizedCustomer = false;

        // Check if customer session owns this order
        if (!empty($_SESSION['authorized_orders']) && is_array($_SESSION['authorized_orders'])) {
            if (!empty($_SESSION['authorized_orders'][$orderId]) || in_array($orderId, $_SESSION['authorized_orders'], true)) {
                $isAuthorizedCustomer = true;
            }
        }

        if (!empty($_SESSION['active_checkout']['order_id']) && (int) $_SESSION['active_checkout']['order_id'] === $orderId) {
            $isAuthorizedCustomer = true;
        }

        if (!$isAuthorizedCustomer) {
            deny_upload_access('403 Forbidden: You do not have permission to view this order upload.');
        }
    }

    $storedFilename   = basename((string) $design['stored_filename']);
    $originalFilename = !empty($design['original_filename']) ? basename((string) $design['original_filename']) : 'custom-cover-photo.jpg';
    $expectedMime     = (string) ($design['mime_type'] ?? 'image/jpeg');

// -------------------------------------------------------------------------
// 2. CART ITEM PHOTO ACCESS & AUTHORIZATION
// -------------------------------------------------------------------------
} else {
    if ($isAdmin) {
        // Admins can inspect any cart item
        $stmt = $pdo->prepare("
            SELECT 
                ci.id AS cart_item_id,
                cd.stored_filename,
                cd.original_filename,
                cd.mime_type
            FROM `cart_items` ci
            LEFT JOIN `custom_designs` cd ON ci.id = cd.cart_item_id
            WHERE ci.id = :cid
            LIMIT 1
        ");
        $stmt->execute([':cid' => $cartItemId]);
        $cartItem = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        // Customers are strictly verified against their current active cart session_id
        $cartItem = get_cart_item_by_id($cartItemId);
    }

    if (!$cartItem || empty($cartItem['stored_filename'])) {
        upload_not_found();
    }

    $storedFilename   = basename((string) $cartItem['stored_filename']);
    $originalFilename = !empty($cartItem['original_filename']) ? basename((string) $cartItem['original_filename']) : 'custom-cover-photo.jpg';
    $expectedMime     = (string) ($cartItem['mime_type'] ?? 'image/jpeg');
}

// Release session lock before filesystem I/O and binary streaming so concurrent thumbnails do not block
if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

// -------------------------------------------------------------------------
// 3. SECURE FILE PATH & DIRECTORY TRAVERSAL BOUNDARY CHECK
// -------------------------------------------------------------------------
if (empty($storedFilename)) {
    upload_not_found();
}

$filePath = UPLOAD_PATH . DIRECTORY_SEPARATOR . $storedFilename;
$realUploadDir = realpath(UPLOAD_PATH);
$realFilePath  = realpath($filePath);

if (!$realFilePath || !file_exists($realFilePath) || !is_file($realFilePath)) {
    upload_not_found();
}

// Ensure the resolved physical file path is strictly inside the designated upload directory
if ($realUploadDir === false || !str_starts_with($realFilePath, $realUploadDir . DIRECTORY_SEPARATOR)) {
    deny_upload_access();
}

// -------------------------------------------------------------------------
// 4. VERIFY CONTENT MIME TYPE
// -------------------------------------------------------------------------
$allowedMimes = ALLOWED_IMAGE_MIMES;
$finfo = new finfo(FILEINFO_MIME_TYPE);
$detectedMime = (string) $finfo->file($realFilePath);

if (!in_array($detectedMime, $allowedMimes, true)) {
    http_response_code(415);
    header('Content-Type: text/plain; charset=utf-8');
    echo "415 Unsupported Media Type: File content is not a supported image format.\n";
    exit;
}

// -------------------------------------------------------------------------
// 5. STREAM AUTHORIZED IMAGE WITH SAFE RESPONSE HEADERS
// -------------------------------------------------------------------------
$safeFilename = preg_replace('/[^\w.-]/', '_', $originalFilename);
if (empty($safeFilename) || $safeFilename === '.') {
    $safeFilename = 'custom-cover-photo.jpg';
}

header('Content-Type: ' . $detectedMime);
header('Content-Length: ' . (string) filesize($realFilePath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-transform, max-age=86400');
header('Content-Disposition: inline; filename="' . addslashes($safeFilename) . '"');

// Clear any output buffers to ensure binary integrity
while (ob_get_level() > 0) {
    ob_end_clean();
}

readfile($realFilePath);
exit;
