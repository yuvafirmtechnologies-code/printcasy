<?php
/**
 * PRINTCASY - Unified Phone Brand & Model Search API
 *
 * Lightning-fast JSON search endpoint for homepage hero and global navigation.
 * Searches smartphone brands and phone models in real time from the phone catalogue.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=60');

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

if (!is_feature_enabled('feature_product_search', true)) {
    echo json_encode(['status' => 'disabled', 'query' => '', 'brands' => [], 'models' => []]);
    exit;
}

$query = trim($_GET['q'] ?? '');
if (strlen($query) < 1) {
    echo json_encode([
        'query'  => '',
        'brands' => [],
        'models' => []
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$catalogue = load_phone_catalogue();
$allBrands = $catalogue['brands'];
$allModels = $catalogue['models'];

$queryLower = strtolower($query);

// 1. Search Brands
$matchedBrands = [];
foreach ($allBrands as $brand) {
    if (stripos($brand, $queryLower) !== false) {
        $logoUrl = get_brand_logo_url($brand);
        $mCount = count($allModels[$brand] ?? []);
        $matchedBrands[] = [
            'name'        => $brand,
            'model_count' => $mCount,
            'logo'        => $logoUrl,
            'url'         => 'models.php?brand=' . urlencode($brand) . '&flow=custom'
        ];
        if (count($matchedBrands) >= 8) {
            break;
        }
    }
}

// 2. Search Models across all brands
$matchedModels = [];
// Prioritize brand match if user searched e.g. "Apple" or "Samsung"
$searchPool = $allBrands;
// Move brands matching query to the front
usort($searchPool, function($a, $b) use ($queryLower) {
    $aMatch = stripos($a, $queryLower) !== false ? 1 : 0;
    $bMatch = stripos($b, $queryLower) !== false ? 1 : 0;
    return $bMatch <=> $aMatch;
});

foreach ($searchPool as $brand) {
    $models = $allModels[$brand] ?? [];
    foreach ($models as $model) {
        // Match model name directly or combined brand + model (e.g. "Apple iPhone 16" or "Samsung S24")
        $combined = strtolower("{$brand} {$model}");
        if (str_contains($combined, $queryLower) || str_contains(strtolower($model), $queryLower)) {
            $matchedModels[] = [
                'name'  => $model,
                'brand' => $brand,
                'url'   => 'covers.php?brand=' . urlencode($brand) . '&model=' . urlencode($model) . '&flow=custom'
            ];
            if (count($matchedModels) >= 20) {
                break 2;
            }
        }
    }
}

echo json_encode([
    'status' => 'success',
    'query'  => $query,
    'brands' => $matchedBrands,
    'models' => $matchedModels
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
