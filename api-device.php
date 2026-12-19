<?php
/**
 * PRINTCASY - Smart Device Detection & Phone Catalogue API
 *
 * Provides:
 * 1. Fast JSON phone catalogue (brands + models) from brands-v2.json and models-v2.json.
 * 2. High-accuracy device detection matching using Client Hints, User-Agent,
 *    hardware build identifiers from devices.json, and fuzzy matching against models-v2.json.
 * 3. Session & cookie persistence for customer-selected phone models.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();

$action = trim($_GET['action'] ?? $_POST['action'] ?? 'catalogue');

switch ($action) {
    case 'catalogue':
        handle_get_catalogue();
        break;

    case 'detect':
        handle_device_detect();
        break;

    case 'select':
        handle_select_phone();
        break;

    case 'clear':
        handle_clear_phone();
        break;

    case 'selected':
        handle_get_selected();
        break;

    case 'compatible_covers':
        handle_compatible_covers();
        break;

    case 'models':
        handle_get_brand_models();
        break;

    default:
        http_response_code(400);
        echo json_encode([
            'status'  => 'error',
            'message' => 'Invalid action.'
        ], JSON_UNESCAPED_SLASHES);
        exit;
}

/**
 * Return full brands & models catalogue with logo URLs and model counts.
 */
function handle_get_catalogue(): void {
    header('Cache-Control: public, max-age=300'); // 5 minutes cache
    $catalogue = load_phone_catalogue();
    $brands = $catalogue['brands'];
    $models = $catalogue['models'];

    $brandsData = [];
    $totalModelsCount = 0;

    foreach ($brands as $brand) {
        $mList = $models[$brand] ?? [];
        $count = count($mList);
        $totalModelsCount += $count;
        $logo = get_brand_logo_url($brand);
        $brandsData[] = [
            'name'        => $brand,
            'model_count' => $count,
            'logo'        => $logo,
            'url'         => 'models.php?brand=' . urlencode($brand)
        ];
    }

    echo json_encode([
        'status'       => 'success',
        'total_brands' => count($brands),
        'total_models' => $totalModelsCount,
        'brands'       => $brandsData,
        'models'       => $models
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Identify visitor device category, brand, and exact model.
 */
function handle_device_detect(): void {
    // Read input from POST JSON or form
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $clientModel    = trim((string)($input['model'] ?? ''));
    $clientPlatform = trim((string)($input['platform'] ?? ''));
    $clientMobile   = isset($input['mobile']) ? (bool)$input['mobile'] : null;
    $userAgent      = trim((string)($input['userAgent'] ?? $_SERVER['HTTP_USER_AGENT'] ?? ''));

    $detection = detect_smart_device($clientModel, $clientPlatform, $clientMobile, $userAgent);

    echo json_encode([
        'status'    => 'success',
        'detection' => $detection
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Core smart detection and matching logic.
 */
function detect_smart_device(string $clientModel, string $clientPlatform, ?bool $clientMobile, string $ua): array {
    $catalogue = load_phone_catalogue();
    $allBrands = $catalogue['brands'];
    $allModels = $catalogue['models'];

    $result = [
        'category'         => 'desktop',
        'is_mobile'        => false,
        'detected_brand'   => null,
        'detected_model'   => null,
        'matched_brand'    => null,
        'matched_model'    => null,
        'confidence'       => 'unknown', // 'exact', 'brand_only', 'unknown'
        'message'          => ''
    ];

    // 1. Determine device category (mobile, tablet, desktop)
    $uaLower = strtolower($ua);
    $isTablet = (bool)preg_match('/(ipad|tablet|(android(?!.*mobile))|silk|kindle)/i', $ua);
    $isMobile = false;

    if ($clientMobile !== null) {
        $isMobile = $clientMobile;
    } else {
        $isMobile = (bool)preg_match('/(mobi|iphone|ipod|android|blackberry|opera mini|windows phone)/i', $ua);
    }

    if ($isTablet) {
        $result['category'] = 'tablet';
        $result['is_mobile'] = true;
    } elseif ($isMobile) {
        $result['category'] = 'mobile';
        $result['is_mobile'] = true;
    } else {
        $result['category'] = 'desktop';
        $result['is_mobile'] = false;
    }

    // 2. Client Hints Model (from Chromium getHighEntropyValues)
    $rawModelCandidate = $clientModel;

    // 3. If no high entropy model, extract build candidate from User-Agent
    if ($rawModelCandidate === '' && str_contains($uaLower, 'android')) {
        // Typical: Mozilla/5.0 (Linux; Android 14; SM-S928B Build/UP1A...)
        // or (Linux; U; Android 13; en-us; Pixel 7 Pro Build/...)
        if (preg_match('/android\s+[0-9\.]+[^;]*;\s*([^;)]+?)(?:\s+Build|\))/i', $ua, $matches)) {
            $extracted = trim($matches[1]);
            // Filter generic tokens like "K", "Linux", "wv"
            if (strlen($extracted) > 1 && !in_array(strtolower($extracted), ['k', 'wv', 'mobile', 'touch', 'generic'], true)) {
                $rawModelCandidate = $extracted;
            }
        }
    }

    // 4. Check for Apple iOS
    if (preg_match('/(iphone|ipod)/i', $ua)) {
        $result['detected_brand'] = 'Apple';
        $result['matched_brand'] = 'Apple';
        // iOS does not reveal the exact iPhone generation in browser user agent strings
        $result['confidence'] = 'brand_only';
        $result['message'] = "We detected an Apple iPhone. Select your exact model to view precision-fit covers.";
        return $result;
    }

    // 5. If we have a raw candidate, search devices.json for hardware code resolution
    $hardwareLookup = null;
    if ($rawModelCandidate !== '') {
        $devicesPath = ROOT_PATH . '/data/devices.json';
        if (file_exists($devicesPath) && is_readable($devicesPath)) {
            // Check direct match or upper/lower in devices.json
            static $devicesMap = null;
            if ($devicesMap === null) {
                $rawDevs = @file_get_contents($devicesPath);
                $devicesMap = $rawDevs ? json_decode($rawDevs, true) : [];
            }
            if (is_array($devicesMap)) {
                if (isset($devicesMap[$rawModelCandidate])) {
                    $hardwareLookup = $devicesMap[$rawModelCandidate];
                } else {
                    // Try case-insensitive lookup
                    foreach ($devicesMap as $code => $info) {
                        if (strcasecmp($code, $rawModelCandidate) === 0) {
                            $hardwareLookup = $info;
                            break;
                        }
                    }
                }
            }
        }
    }

    $brandToMatch = '';
    $nameToMatch = '';

    if ($hardwareLookup && !empty($hardwareLookup['brand']) && !empty($hardwareLookup['name'])) {
        $brandToMatch = trim((string)$hardwareLookup['brand']);
        $nameToMatch = trim((string)$hardwareLookup['name']);
        $result['detected_brand'] = $brandToMatch;
        $result['detected_model'] = $nameToMatch;
    } elseif ($rawModelCandidate !== '') {
        $result['detected_model'] = $rawModelCandidate;
        // Attempt to guess brand from candidate name
        foreach ($allBrands as $b) {
            if (stripos($rawModelCandidate, $b) !== false) {
                $brandToMatch = $b;
                $nameToMatch = $rawModelCandidate;
                $result['detected_brand'] = $b;
                break;
            }
        }
        if ($brandToMatch === '') {
            $nameToMatch = $rawModelCandidate;
        }
    }

    // 6. Match against models-v2.json
    if ($nameToMatch !== '') {
        $bestMatch = match_model_in_catalogue($brandToMatch, $nameToMatch, $allBrands, $allModels);
        if ($bestMatch) {
            $result['matched_brand'] = $bestMatch['brand'];
            $result['matched_model'] = $bestMatch['model'];
            $result['confidence']    = ($bestMatch['score'] >= 0.8) ? 'exact' : 'brand_only';
            $result['message']       = "Is this your phone? {$bestMatch['model']}";
            return $result;
        }
    }

    // 7. Check if brand is detectable from UA even without exact model
    if ($result['matched_brand'] === null) {
        foreach ($allBrands as $b) {
            // Look for brand name bounded by non-alphanumeric in UA
            if (preg_match('/\b' . preg_quote($b, '/') . '\b/i', $ua)) {
                $result['detected_brand'] = $b;
                $result['matched_brand'] = $b;
                $result['confidence'] = 'brand_only';
                $result['message'] = "We detected a {$b} device. Choose your model:";
                return $result;
            }
        }
    }

    // Fallback: unknown
    $result['confidence'] = 'unknown';
    $result['message'] = "Select your smartphone model for precision-fit custom covers.";
    return $result;
}

/**
 * Fuzzy / token normalizer and matcher for phone models.
 */
function match_model_in_catalogue(string $hintBrand, string $rawName, array $brands, array $models): ?array {
    $normalize = function(string $s): string {
        $s = str_replace(['(', ')', '[', ']', '{', '}'], ' ', $s);
        $s = preg_replace('/\b(5g|4g|lte|dual sim|duos)\b/i', ' ', $s);
        $s = preg_replace('/[^a-zA-Z0-9\s]/', ' ', $s);
        return trim(preg_replace('/\s+/', ' ', strtolower($s)));
    };

    $normRaw = $normalize($rawName);
    $rawTokens = array_filter(explode(' ', $normRaw));

    $candidateBrands = [];
    if ($hintBrand !== '') {
        foreach ($brands as $b) {
            if (strcasecmp($b, $hintBrand) === 0 || stripos($hintBrand, $b) !== false || stripos($b, $hintBrand) !== false) {
                $candidateBrands[] = $b;
            }
        }
    }
    if (empty($candidateBrands)) {
        $candidateBrands = $brands;
    }

    $bestMatch = null;
    $highestScore = 0.0;

    foreach ($candidateBrands as $b) {
        $bModels = $models[$b] ?? [];
        $normBrand = $normalize($b);
        $brandTokens = array_filter(explode(' ', $normBrand));

        // Strip brand tokens from raw input for unbiased model comparison
        $cleanRawTokens = array_values(array_diff($rawTokens, $brandTokens));

        foreach ($bModels as $m) {
            $normM = $normalize($m);
            $mTokens = array_filter(explode(' ', $normM));
            $cleanMTokens = array_values(array_diff($mTokens, $brandTokens));

            // Exact match
            if ($normRaw === $normM || ($cleanRawTokens && $cleanRawTokens === $cleanMTokens)) {
                return ['brand' => $b, 'model' => $m, 'score' => 1.0];
            }

            // Jaccard similarity of model tokens
            if (!empty($cleanRawTokens) && !empty($cleanMTokens)) {
                $intersection = array_intersect($cleanRawTokens, $cleanMTokens);
                $union = array_unique(array_merge($cleanRawTokens, $cleanMTokens));
                $score = count($intersection) / count($union);

                if ($score > $highestScore && $score >= 0.55) {
                    $highestScore = $score;
                    $bestMatch = ['brand' => $b, 'model' => $m, 'score' => $score];
                }
            }
        }
    }

    return $bestMatch;
}

/**
 * Handle user model selection. Persists to session and cookie.
 */
function handle_select_phone(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed.']);
        exit;
    }

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['_csrf_token'] ?? $_POST['_csrf_token'] ?? '');
    if (!verify_csrf_token($csrfToken)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'CSRF validation failed.']);
        exit;
    }

    $brand = trim((string)($input['brand'] ?? ''));
    $model = trim((string)($input['model'] ?? ''));

    if ($brand === '' || $model === '') {
        http_response_code(400);
        echo json_encode([
            'status'  => 'error',
            'message' => 'Brand and model parameters are required.'
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    if (!set_selected_phone($brand, $model)) {
        http_response_code(422);
        echo json_encode([
            'status'  => 'error',
            'message' => 'The selected brand or model is not valid in the catalogue.'
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    echo json_encode([
        'status'   => 'success',
        'message'  => 'Phone model selected successfully.',
        'selected' => [
            'brand' => $brand,
            'model' => $model,
            'url'   => 'customize.php?brand=' . urlencode($brand) . '&model=' . urlencode($model)
        ]
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Clear customer's selected phone model.
 */
function handle_clear_phone(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed.']);
        exit;
    }

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    $csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? (is_array($input) ? ($input['_csrf_token'] ?? '') : '') ?? $_POST['_csrf_token'] ?? '');
    if (!verify_csrf_token($csrfToken)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'CSRF validation failed.']);
        exit;
    }

    clear_selected_phone();
    echo json_encode([
        'status'  => 'success',
        'message' => 'Phone selection cleared.'
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Get current active selection from session or cookie.
 */
function handle_get_selected(): void {
    $selected = get_selected_phone();
    echo json_encode([
        'status'   => 'success',
        'selected' => $selected
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Get compatible cover options for a specific brand and phone model.
 */
function handle_compatible_covers(): void {
    $brand = trim((string) ($_GET['brand'] ?? ''));
    $model = trim((string) ($_GET['model'] ?? ''));
    if ($brand === '' || $model === '' || !is_valid_brand($brand) || !is_valid_model($brand, $model)) {
        echo json_encode([
            'status' => 'error',
            'covers' => [],
            'message' => 'Valid brand and model are required.'
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    set_selected_phone($brand, $model);
    $covers = get_customize_compatible_covers($brand, $model);
    echo json_encode([
        'status' => 'success',
        'brand'  => $brand,
        'model'  => $model,
        'covers' => $covers
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Return models for a single requested phone brand (avoids loading all brands' models at once).
 */
function handle_get_brand_models(): void {
    header('Cache-Control: public, max-age=300');
    $brand = trim((string) ($_GET['brand'] ?? ''));
    if ($brand === '' || !is_valid_brand($brand)) {
        echo json_encode([
            'status' => 'error',
            'models' => [],
            'message' => 'Valid brand is required.'
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    $models = get_phone_models($brand);
    echo json_encode([
        'status' => 'success',
        'brand'  => $brand,
        'models' => $models
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
