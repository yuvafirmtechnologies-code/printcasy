<?php
/**
 * CoverCraft - Admin Order Photos ZIP Downloader (Phase 5)
 *
 * Packages all customer-uploaded custom cover design photos for a specific
 * order into a single ZIP archive for streamlined printing workflow.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';
require_admin_role(['super_admin', 'admin', 'order_manager', 'customer_support']);

// Release session lock after auth before ZIP packaging and streaming
if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

$orderId = (int) ($_GET['order_id'] ?? 0);
if ($orderId <= 0) {
    http_response_code(400);
    die('Bad Request: Invalid or missing order ID.');
}

$pdo = getDB();
$order = get_order_by_id($orderId);
if (!$order) {
    http_response_code(404);
    die('Not Found: Order not found.');
}

$stmt = $pdo->prepare("
    SELECT 
        cd.stored_filename,
        cd.original_filename,
        oi.id AS order_item_id,
        oi.phone_brand_snapshot,
        oi.phone_model_snapshot
    FROM `custom_designs` cd
    JOIN `order_items` oi ON cd.order_item_id = oi.id
    WHERE oi.order_id = :oid
");
$stmt->execute([':oid' => $orderId]);
$designs = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($designs)) {
    http_response_code(404);
    die('No custom photo designs found for this order.');
}

if (!class_exists('ZipArchive')) {
    http_response_code(500);
    die('ZIP Archive support is not enabled on this server.');
}

$zip = new ZipArchive();
$tempZipPath = tempnam(sys_get_temp_dir(), 'cc_zip_');
if ($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    die('Failed to create temporary ZIP archive.');
}

$addedFiles = 0;
$realUploadDir = realpath(UPLOAD_PATH);

foreach ($designs as $d) {
    $storedFilename = basename($d['stored_filename']);
    $physicalPath = UPLOAD_PATH . DIRECTORY_SEPARATOR . $storedFilename;
    $realPhysicalPath = realpath($physicalPath);

    if ($realPhysicalPath && file_exists($realPhysicalPath) && is_file($realPhysicalPath)) {
        if ($realUploadDir !== false && str_starts_with($realPhysicalPath, $realUploadDir)) {
            $ext = pathinfo($d['original_filename'], PATHINFO_EXTENSION) ?: 'png';
            $cleanModel = preg_replace('/[^a-zA-Z0-9_-]/', '_', $d['phone_model_snapshot']);
            $zipEntryName = "{$order['order_number']}_item{$d['order_item_id']}_{$cleanModel}.{$ext}";
            $zip->addFile($realPhysicalPath, $zipEntryName);
            $addedFiles++;
        }
    }
}

$zip->close();

if ($addedFiles === 0) {
    @unlink($tempZipPath);
    http_response_code(404);
    die('None of the physical design files could be found on server storage.');
}

$downloadZipName = "PRINTCASY_{$order['order_number']}_Photos.zip";

header('Content-Description: File Transfer');
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . addslashes($downloadZipName) . '"');
header('Content-Length: ' . (string) filesize($tempZipPath));
header('Pragma: public');
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');

while (ob_get_level() > 0) {
    ob_end_clean();
}

readfile($tempZipPath);
@unlink($tempZipPath);
exit;

