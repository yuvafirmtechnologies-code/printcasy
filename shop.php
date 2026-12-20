<?php
/**
 * PRINTCASY - Backward-Compatible Storefront Redirect
 * Safely redirects legacy /shop.php requests to the primary entry point (index.php).
 *
 * PHP 8.2+ / 8.3 compatible.
 */

declare(strict_types=1);

$qs = trim((string) ($_SERVER['QUERY_STRING'] ?? ''));
$target = 'index.php' . ($qs !== '' ? '?' . $qs : '');

header('Location: ' . $target, true, 301);
exit;
