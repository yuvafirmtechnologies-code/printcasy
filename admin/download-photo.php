<?php
/**
 * CoverCraft - Admin Secure Customer Photo Downloader (Phase 5)
 *
 * Authenticated download endpoint for individual customer cover upload files.
 * Protects against path traversal, verifies order item association, and forces download.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin', 'order_manager', 'customer_support']);

// Release session lock after auth so concurrent downloads/page loads do not block
if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

$orderItemId = (int) ($_GET['order_item_id'] ?? 0);
if ($orderItemId <= 0) {
    http_response_code(400);
    die('Bad Request: Invalid or missing order item ID.');
}

$pdo = getDB();
$stmt = $pdo->prepare("
    SELECT 
        cd.stored_filename,
        cd.original_filename,
        cd.mime_type,
        oi.phone_brand_snapshot,
        oi.phone_model_snapshot,
        o.order_number
    FROM `custom_designs` cd
    JOIN `order_items` oi ON cd.order_item_id = oi.id
    JOIN `orders` o ON oi.order_id = o.id
    WHERE oi.id = :oid
    LIMIT 1
");
$stmt->execute([':oid' => $orderItemId]);
$design = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$design || empty($design['stored_filename'])) {
    http_response_code(404);
    die('Not Found: No customer photo design linked to this order item.');
}

// Security: Extract clean basename to prevent path traversal
$storedFilename = basename($design['stored_filename']);
$filePath = UPLOAD_PATH . DIRECTORY_SEPARATOR . $storedFilename;

$realUploadDir = realpath(UPLOAD_PATH);
$realFilePath = realpath($filePath);

if (!$realFilePath || !file_exists($realFilePath) || !is_file($realFilePath)) {
    http_response_code(404);
    die('Not Found: Image file missing from physical storage.');
}

if ($realUploadDir === false || !str_starts_with($realFilePath, $realUploadDir)) {
    http_response_code(403);
    die('Forbidden: Access outside storage directory denied.');
}

// Construct clean printable filename with order and model context
$ext = pathinfo($design['original_filename'], PATHINFO_EXTENSION) ?: 'png';
$cleanModel = preg_replace('/[^a-zA-Z0-9_-]/', '_', $design['phone_model_snapshot']);
$downloadFilename = "{$design['order_number']}_{$cleanModel}_item{$orderItemId}.{$ext}";

// Stream binary file with attachment header
header('Content-Description: File Transfer');
header('Content-Type: ' . ($design['mime_type'] ?: 'application/octet-stream'));
header('Content-Disposition: attachment; filename="' . addslashes($downloadFilename) . '"');
header('Content-Length: ' . (string) filesize($realFilePath));
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('X-Content-Type-Options: nosniff');

while (ob_get_level() > 0) {
    ob_end_clean();
}

readfile($realFilePath);
exit;

