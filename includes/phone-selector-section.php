<?php
/**
 * PRINTCASY - Prominent In-Page Phone Selector Section
 *
 * Displayed prominently at the TOP of the homepage (above brand & model listings).
 *
 * Visual & Functional Hierarchy:
 * 1. Phone detection suggestion (if available)
 * 2. Search phone model input
 * 3. Brand list / expandable sections
 * 4. Available phone models
 */

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

$currentPhone = function_exists('get_selected_phone') ? get_selected_phone() : null;
$hasPhone = !empty($currentPhone);
$catalogue = function_exists('load_phone_catalogue') ? load_phone_catalogue() : ['brands' => [], 'models' => []];
$allBrands = $catalogue['brands'] ?? [];
$allModels = $catalogue['models'] ?? [];
$totalModelsCount = count($allModels, COUNT_RECURSIVE) - count($allModels);

// Sort brands so popular brands appear first, followed by all remaining brands alphabetically
if (function_exists('get_popular_brands')) {
    $popular = get_popular_brands();
    $popularMap = array_flip(array_map('strtolower', $popular));

    usort($allBrands, function($a, $b) use ($popularMap) {
        $aLower = strtolower($a);
        $bLower = strtolower($b);
        $aPop = isset($popularMap[$aLower]) ? $popularMap[$aLower] : 999;
        $bPop = isset($popularMap[$bLower]) ? $popularMap[$bLower] : 999;
        if ($aPop !== $bPop) {
            return $aPop <=> $bPop;
        }
        return strcasecmp($a, $b);
    });
}
?>

<section class="phone-selector-section" id="phoneSelectorSection" aria-label="Smart Phone Selection">
  <div class="site-container">

    <!-- 1. PHONE DETECTION SUGGESTION (IF AVAILABLE) -->
    <?php include __DIR__ . '/device-detect-prompt.php'; ?>

  </div>
</section>
