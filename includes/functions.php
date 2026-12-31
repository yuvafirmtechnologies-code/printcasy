<?php
/**
 * CoverCraft - Mobile Cover Store
 * Shared Helper Functions & Security Library
 *
 * Provides phone catalogue loading, HTML sanitization, CSRF token management,
 * server-side input validation, password hashing, and storage validation.
 */

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/site_settings.php';

// =========================================================================
// 1. OUTPUT ESCAPING & SANITIZATION
// =========================================================================

/**
 * Escape a string for safe HTML output (XSS prevention).
 *
 * @param mixed $value
 * @return string
 */
function e($value): string {
    if ($value === null) {
        return '';
    }
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Sanitize plain single-line string input.
 *
 * @param string $input
 * @return string
 */
function sanitize_text(string $input): string {
    $trimmed = trim($input);
    // Remove null bytes and invisible control characters
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $trimmed);
    return strip_tags($clean ?? '');
}

// =========================================================================
// 2. CSRF PROTECTION HELPERS
// =========================================================================

/**
 * Generate or retrieve current CSRF token from active session.
 *
 * @return string
 */
function csrf_token(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Render a hidden CSRF input field for HTML forms.
 *
 * @return string
 */
function csrf_field(): string {
    $token = csrf_token();
    return '<input type="hidden" name="_csrf_token" value="' . e($token) . '">';
}

/**
 * Verify submitted CSRF token against session token using timing-attack safe comparison.
 *
 * @param string|null $submittedToken
 * @return bool
 */
function verify_csrf_token(?string $submittedToken): bool {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    if (empty($submittedToken) || empty($_SESSION['_csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['_csrf_token'], $submittedToken);
}

// =========================================================================
// 3. INPUT VALIDATION HELPERS
// =========================================================================

/**
 * Validate an email address format.
 *
 * @param string $email
 * @return bool
 */
function validate_email(string $email): bool {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate a telephone number (10-15 digits, optional leading +).
 *
 * @param string $phone
 * @return bool
 */
function validate_phone(string $phone): bool {
    $cleaned = preg_replace('/[\s\-\(\)]/', '', $phone);
    return (bool) preg_match('/^\+?[0-9]{10,15}$/', $cleaned);
}

/**
 * Check that required fields are non-empty in input array.
 *
 * @param array $data Input dataset ($_POST, etc.)
 * @param array $requiredFields Field keys that must exist and be non-empty
 * @return array Array of missing field names (empty if all valid)
 */
function validate_required(array $data, array $requiredFields): array {
    $missing = [];
    foreach ($requiredFields as $field) {
        if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
            $missing[] = $field;
        }
    }
    return $missing;
}

// =========================================================================
// 4. PASSWORD HASHING
// =========================================================================

/**
 * Hash a customer password using strong, modern standard algorithms.
 *
 * @param string $password
 * @return string
 */
function hash_password(string $password): string {
    return password_hash($password, PASSWORD_DEFAULT, ['cost' => 12]);
}

/**
 * Verify a plain text password against a stored password hash.
 *
 * @param string $password
 * @param string $hash
 * @return bool
 */
function verify_password(string $password, string $hash): bool {
    return password_verify($password, $hash);
}

// =========================================================================
// 5. PHONE CATALOGUE LOADER & VERIFIER
// =========================================================================

/**
 * Cache for loaded catalogue in memory per request.
 */
$GLOBALS['_cached_phone_catalogue'] = null;

/**
 * Load phone brands and models from data/ directory.
 * Gracefully handles missing, corrupted, or empty JSON files without crashing.
 * Filters out non-phone devices (TVs, tablets, smart displays, streaming sticks).
 *
 * @param bool $activeOnly When true (default for storefront), excludes brands marked inactive in `phone_brands`.
 * @return array Array with keys: 'brands' (list of strings), 'models' (brand => [models]), 'errors' => [messages]
 */
function get_brand_visibility_map(): array {
    if (isset($GLOBALS['_cached_brand_visibility_map']) && is_array($GLOBALS['_cached_brand_visibility_map'])) {
        return $GLOBALS['_cached_brand_visibility_map'];
    }
    $map = [];
    try {
        $pdo = getDB();
        $rows = $pdo->query("SELECT `name`, `is_active` FROM `phone_brands`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $k = strtolower(trim((string) ($row['name'] ?? '')));
            if ($k !== '') {
                $map[$k] = ((int) ($row['is_active'] ?? 1) === 1);
            }
        }
    } catch (Throwable $e) {
        error_log("get_brand_visibility_map error: " . $e->getMessage());
        return [];
    }
    $GLOBALS['_cached_brand_visibility_map'] = $map;
    return $map;
}

function set_brand_visibility(string $brandName, bool $isActive): bool {
    $cleanName = trim($brandName);
    if ($cleanName === '') {
        return false;
    }
    $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $cleanName), '-'));
    if ($slug === '') {
        $slug = 'brand-' . substr(md5($cleanName), 0, 8);
    }
    $activeVal = $isActive ? 1 : 0;

    $pdo = getDB();
    $stmt = $pdo->prepare("
        INSERT INTO `phone_brands` (`name`, `slug`, `is_active`)
        VALUES (:name, :slug, :active)
        ON DUPLICATE KEY UPDATE `is_active` = :active_upd
    ");
    $ok = $stmt->execute([
        ':name'       => $cleanName,
        ':slug'       => $slug,
        ':active'     => $activeVal,
        ':active_upd' => $activeVal,
    ]);
    $GLOBALS['_cached_phone_catalogue'] = null;
    $GLOBALS['_cached_brand_visibility_map'] = null;
    return $ok;
}

function load_phone_catalogue(bool $activeOnly = true): array {
    $cacheKey = $activeOnly ? 'active' : 'all';
    if (is_array($GLOBALS['_cached_phone_catalogue']) && isset($GLOBALS['_cached_phone_catalogue'][$cacheKey])) {
        return $GLOBALS['_cached_phone_catalogue'][$cacheKey];
    }

    $result = [
        'brands' => [],
        'models' => [],
        'errors' => []
    ];

    $dataDir = ROOT_PATH . DIRECTORY_SEPARATOR . 'data';
    $brandsFile = $dataDir . DIRECTORY_SEPARATOR . 'brands.json';
    $modelsFile = $dataDir . DIRECTORY_SEPARATOR . 'models.json';

    // 1. Read brands.json
    if (!file_exists($brandsFile) || !is_readable($brandsFile)) {
        $result['errors'][] = 'brands.json is missing or unreadable.';
        $GLOBALS['_cached_phone_catalogue'] = $result;
        return $result;
    }

    $brandsRaw = @file_get_contents($brandsFile);
    if ($brandsRaw === false || trim($brandsRaw) === '') {
        $result['errors'][] = 'brands.json is empty.';
        $GLOBALS['_cached_phone_catalogue'] = $result;
        return $result;
    }

    $brandsData = json_decode($brandsRaw, true);
    if (!is_array($brandsData)) {
        $result['errors'][] = 'brands.json does not contain valid JSON array.';
        $GLOBALS['_cached_phone_catalogue'] = $result;
        return $result;
    }

    // Sanitize and normalize brand list (support string array or object array)
    $visMap = $activeOnly ? get_brand_visibility_map() : [];
    $cleanBrands = [];
    foreach ($brandsData as $item) {
        $name = is_string($item) ? trim($item) : trim($item['name'] ?? '');
        if ($name === '') {
            continue;
        }
        if ($activeOnly) {
            $visKey = strtolower($name);
            if (isset($visMap[$visKey]) && $visMap[$visKey] === false) {
                continue;
            }
        }
        if (!in_array($name, $cleanBrands, true)) {
            $cleanBrands[] = $name;
        }
    }
    $result['brands'] = $cleanBrands;

    // 2. Read models.json
    if (!file_exists($modelsFile) || !is_readable($modelsFile)) {
        $result['errors'][] = 'models.json is missing or unreadable.';
        $GLOBALS['_cached_phone_catalogue'] = $result;
        return $result;
    }

    $modelsRaw = @file_get_contents($modelsFile);
    if ($modelsRaw === false || trim($modelsRaw) === '') {
        $result['errors'][] = 'models.json is empty.';
        $GLOBALS['_cached_phone_catalogue'] = $result;
        return $result;
    }

    $modelsData = json_decode($modelsRaw, true);
    if (!is_array($modelsData)) {
        $result['errors'][] = 'models.json does not contain valid JSON object.';
        $GLOBALS['_cached_phone_catalogue'] = $result;
        return $result;
    }

    // Pattern to filter non-phone devices (TVs, tablets, smart displays, streaming boxes)
    $nonPhonePattern = '/\b(tv|television|smarttv|androidtv|bravia|tablet|tab|tablette|pad|mediapad|ideapad|thinkpad|yoga pad|g pad|zenpad|transpad|fonepad|eee pad|memo pad|smart display|smartdisplay|interactive display|streaming stick|streaming box|steaming box|tv box|tv dongle|media box|set-top box|settop box|tv stick|chromecast|projector|soundbar|smartwatch|wear os|nexus player|galaxy player|5g hub|box pro|box voice)\b/i';

    // Filter, validate, and deduplicate models for each brand in brands catalogue
    foreach ($cleanBrands as $brand) {
        $brandModels = $modelsData[$brand] ?? [];
        if (!is_array($brandModels)) {
            $result['models'][$brand] = [];
            continue;
        }

        $cleanList = [];
        $seen = [];

        foreach ($brandModels as $item) {
            $modelName = is_string($item) ? trim($item) : trim($item['name'] ?? '');
            if ($modelName === '') {
                continue;
            }

            // Exclude TVs, tablets, smart displays, streaming devices
            if (preg_match($nonPhonePattern, $modelName)) {
                continue;
            }

            $key = strtolower($modelName);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $cleanList[] = $modelName;
        }

        if ($brand !== 'Apple') {
            natcasesort($cleanList);
            $cleanList = array_values($cleanList);
        }
        $result['models'][$brand] = $cleanList;
    }

    if (!is_array($GLOBALS['_cached_phone_catalogue'])) {
        $GLOBALS['_cached_phone_catalogue'] = [];
    }
    $GLOBALS['_cached_phone_catalogue'][$cacheKey] = $result;
    return $result;
}

/**
 * Get all available phone brands.
 *
 * @return array
 */
function get_phone_brands(): array {
    $catalogue = load_phone_catalogue();
    return $catalogue['brands'];
}

/**
 * Get all phone models for a specific brand.
 *
 * @param string $brand
 * @return array
 */
function get_phone_models(string $brand): array {
    $catalogue = load_phone_catalogue();
    return $catalogue['models'][$brand] ?? [];
}

/**
 * Validate if a brand exists in the phone catalogue.
 *
 * @param string $brand
 * @return bool
 */
function is_valid_brand(string $brand): bool {
    $brands = get_phone_brands();
    return in_array($brand, $brands, true);
}

/**
 * Validate if a model belongs to a given brand in the phone catalogue.
 *
 * @param string $brand
 * @param string $model
 * @return bool
 */
function is_valid_model(string $brand, string $model): bool {
    $models = get_phone_models($brand);
    return in_array($model, $models, true);
}

/**
 * Retrieve currently selected smartphone brand and model from session, cookie, or GET parameters.
 *
 * @return array|null Associative array with 'brand' and 'model' or null
 */
function get_selected_phone(): ?array {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    // 1. Explicit URL parameter check
    if (!empty($_GET['brand']) && !empty($_GET['model'])) {
        $b = trim((string) $_GET['brand']);
        $m = trim((string) $_GET['model']);
        if (is_valid_brand($b) && is_valid_model($b, $m)) {
            return ['brand' => $b, 'model' => $m];
        }
    }
    // 2. Active Session check
    if (!empty($_SESSION['selected_brand']) && !empty($_SESSION['selected_model'])) {
        $b = (string) $_SESSION['selected_brand'];
        $m = (string) $_SESSION['selected_model'];
        if (is_valid_brand($b) && is_valid_model($b, $m)) {
            return ['brand' => $b, 'model' => $m];
        }
    }
    // 3. Persistent Client Cookie check
    if (!empty($_COOKIE['printcasy_selected_device'])) {
        $decoded = json_decode((string) $_COOKIE['printcasy_selected_device'], true);
        if (is_array($decoded) && !empty($decoded['brand']) && !empty($decoded['model'])) {
            $b = trim((string) $decoded['brand']);
            $m = trim((string) $decoded['model']);
            if (is_valid_brand($b) && is_valid_model($b, $m)) {
                return ['brand' => $b, 'model' => $m];
            }
        }
    }
    return null;
}

/**
 * Persist selected smartphone brand and model in session and client-accessible cookie.
 *
 * @param string $brand
 * @param string $model
 * @return bool
 */
function set_selected_phone(string $brand, string $model): bool {
    if (!is_valid_brand($brand) || !is_valid_model($brand, $model)) {
        return false;
    }
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    // Normalize to exact canonical catalogue casing
    $catalogue = load_phone_catalogue();
    $canonicalBrand = $brand;
    foreach ($catalogue['brands'] as $b) {
        if (strcasecmp($b, $brand) === 0) {
            $canonicalBrand = $b;
            break;
        }
    }
    $canonicalModel = $model;
    foreach ($catalogue['models'][$canonicalBrand] ?? [] as $m) {
        if (strcasecmp($m, $model) === 0) {
            $canonicalModel = $m;
            break;
        }
    }

    $_SESSION['selected_brand'] = $canonicalBrand;
    $_SESSION['selected_model'] = $canonicalModel;

    $payload = json_encode([
        'brand'     => $canonicalBrand,
        'model'     => $canonicalModel,
        'timestamp' => time()
    ], JSON_UNESCAPED_SLASHES);

    $cookieLifetime = time() + (86400 * 30); // 30 days
    setcookie('printcasy_selected_device', $payload, [
        'expires'  => $cookieLifetime,
        'path'     => '/',
        'domain'   => '',
        'secure'   => false,
        'httponly' => false, // Client JavaScript can access
        'samesite' => 'Lax'
    ]);
    return true;
}

/**
 * Clear customer's selected phone model.
 */
function clear_selected_phone(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    unset($_SESSION['selected_brand'], $_SESSION['selected_model']);
    setcookie('printcasy_selected_device', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'domain'   => '',
        'secure'   => false,
        'httponly' => false,
        'samesite' => 'Lax'
    ]);
}

// =========================================================================
// 5b. MODEL-WISE BACK-COVER TYPE COMPATIBILITY (Dynamic DB-Driven)
// =========================================================================

/**
 * Fetch all cover types dynamically from the `products` table.
 * Cover type codes follow the convention 'C' . product_id (preserving C1..C4).
 *
 * @param bool $activeOnly When true, returns only products with status = 'active'.
 * @return array<string, array>
 */
function get_all_cover_types(bool $activeOnly = false): array {
    static $cache = [];
    $cacheKey = $activeOnly ? 'active' : 'all';
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    try {
        $pdo = getDB();
        $sql = "
            SELECT 
                p.id,
                p.product_name,
                p.slug,
                p.description,
                p.regular_price,
                p.sale_price,
                p.price,
                p.status,
                p.video_path,
                COALESCE(pi.image_path, 'assets/images/products/cover-1-front.svg') AS primary_image
            FROM `products` p
            LEFT JOIN `product_images` pi ON p.id = pi.product_id AND pi.is_primary = 1
        ";
        if ($activeOnly) {
            $sql .= " WHERE p.status = 'active' ";
        }
        $sql .= " ORDER BY p.display_order ASC, p.id ASC ";

        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $row) {
            $pid = (int) $row['id'];
            $code = 'C' . $pid;
            $map[$code] = [
                'code'          => $code,
                'product_id'    => $pid,
                'name'          => (string) $row['product_name'],
                'slug'          => (string) $row['slug'],
                'description'   => (string) ($row['description'] ?? ''),
                'price'         => (float) $row['price'],
                'regular_price' => (float) $row['regular_price'],
                'sale_price'    => $row['sale_price'] !== null ? (float) $row['sale_price'] : null,
                'status'        => (string) $row['status'],
                'video_path'    => $row['video_path'] ?? null,
                'primary_image' => (string) $row['primary_image'],
            ];
        }
        $cache[$cacheKey] = $map;
        return $map;
    } catch (Throwable $e) {
        error_log("get_all_cover_types error: " . $e->getMessage());
        return [];
    }
}

function get_cover_type_by_code(string $code, bool $activeOnly = false): ?array {
    $code = strtoupper(trim($code));
    if ($code === '') {
        return null;
    }
    $all = get_all_cover_types($activeOnly);
    return $all[$code] ?? null;
}

function get_cover_type_by_product_id(int $productId, bool $activeOnly = false): ?array {
    if ($productId <= 0) {
        return null;
    }
    $all = get_all_cover_types($activeOnly);
    $code = 'C' . $productId;
    if (isset($all[$code])) {
        return $all[$code];
    }
    foreach ($all as $ct) {
        if ((int) $ct['product_id'] === $productId) {
            return $ct;
        }
    }
    return null;
}

function get_phone_model_record(string $brand, string $model): ?array {
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT * FROM `phone_models` WHERE `brand_name` = :b AND `model_name` = :m LIMIT 1");
        $stmt->execute([':b' => $brand, ':m' => $model]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
        // Fallback: check case-insensitively
        $stmt2 = $pdo->prepare("SELECT * FROM `phone_models` WHERE LOWER(`brand_name`) = LOWER(:b) AND LOWER(`model_name`) = LOWER(:m) LIMIT 1");
        $stmt2->execute([':b' => $brand, ':m' => $model]);
        $row2 = $stmt2->fetch(PDO::FETCH_ASSOC);
        if ($row2) {
            return $row2;
        }
        // If still not found but valid in catalogue, auto-insert into phone_models
        if (is_valid_brand($brand) && is_valid_model($brand, $model)) {
            $pdo->prepare("INSERT IGNORE INTO `phone_models` (`brand_name`, `model_name`) VALUES (:b, :m)")
                ->execute([':b' => $brand, ':m' => $model]);
            $stmt3 = $pdo->prepare("SELECT * FROM `phone_models` WHERE `brand_name` = :b AND `model_name` = :m LIMIT 1");
            $stmt3->execute([':b' => $brand, ':m' => $model]);
            return $stmt3->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    } catch (Throwable $e) {
        error_log("get_phone_model_record error: " . $e->getMessage());
    }
    return null;
}

function get_phone_model_by_id(int $modelId): ?array {
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT * FROM `phone_models` WHERE `id` = :id LIMIT 1");
        $stmt->execute([':id' => $modelId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        error_log("get_phone_model_by_id error: " . $e->getMessage());
        return null;
    }
}

function get_model_compatible_cover_types(int $modelId): array {
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            SELECT 
                mcc.cover_type_code,
                mcc.product_id,
                p.product_name,
                p.slug,
                p.price,
                p.regular_price,
                p.sale_price,
                p.description,
                p.specifications,
                p.status,
                p.stock_status,
                p.stock_qty,
                p.video_path,
                COALESCE(pi.image_path, 'assets/images/products/cover-1-front.svg') AS primary_image,
                COALESCE(pi.alt_text, p.product_name) AS primary_alt
            FROM `model_cover_compatibility` mcc
            JOIN `products` p ON mcc.product_id = p.id
            LEFT JOIN `product_images` pi ON p.id = pi.product_id AND pi.is_primary = 1
            WHERE mcc.model_id = :mid AND p.status = 'active'
            ORDER BY p.display_order ASC, p.id ASC
        ");
        $stmt->execute([':mid' => $modelId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log("get_model_compatible_cover_types error: " . $e->getMessage());
        return [];
    }
}

function get_model_compatible_cover_types_by_name(string $brand, string $model): array {
    $modelRec = get_phone_model_record($brand, $model);
    if (!$modelRec) {
        return [];
    }
    return get_model_compatible_cover_types((int) $modelRec['id']);
}

/**
 * Get compatible cover options for the Customize workflow.
 * Strictly returns ONLY active cover types mapped in model_cover_compatibility
 * for this phone model. Models with zero mappings return an empty array.
 */
function get_customize_compatible_covers(string $brand, string $model): array {
    $modelRec = get_phone_model_record($brand, $model);
    if (!$modelRec) {
        return [];
    }

    $rows = get_model_compatible_cover_types((int) $modelRec['id']);
    if (empty($rows)) {
        return [];
    }

    $result = [];
    foreach ($rows as $row) {
        $pid = (int) ($row['product_id'] ?? 0);
        $coverCode = strtoupper((string) ($row['cover_type_code'] ?? ('C' . $pid)));
        $title = trim((string) ($row['product_name'] ?? ''));
        if ($title === '') {
            $title = 'Cover ' . $pid;
        }
        $description = trim((string) ($row['description'] ?? ''));
        $sale = ($row['sale_price'] !== null && (float) $row['sale_price'] > 0)
            ? (float) $row['sale_price']
            : (float) ($row['price'] ?? 0);
        $reg = (float) ($row['regular_price'] ?? 0);
        if ($reg <= 0) {
            $reg = $sale;
        }
        $tiltImage = ($coverCode === 'C4' && file_exists(ROOT_PATH . '/assets/images/products/cover-4-angle.svg'))
            ? 'assets/images/products/cover-4-angle.svg'
            : null;

        $result[] = [
            'product_id'    => $pid,
            'cover_type'    => $coverCode,
            'slug'          => (string) ($row['slug'] ?? ('cover-' . $pid)),
            'title'         => $title,
            'label'         => $coverCode . ' – ' . $title,
            'description'   => $description,
            'image'         => !empty($row['primary_image']) ? (string) $row['primary_image'] : 'assets/images/products/cover-1-front.svg',
            'tilt_image'    => $tiltImage,
            'price'         => $sale,
            'regular_price' => $reg,
            'stock_status'  => (string) ($row['stock_status'] ?? 'in_stock'),
            'stock_qty'     => (int) ($row['stock_qty'] ?? 100),
        ];
    }
    return $result;
}

function get_model_compatible_type_codes(int $modelId): array {
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT `cover_type_code` FROM `model_cover_compatibility` WHERE `model_id` = :mid ORDER BY `cover_type_code` ASC");
        $stmt->execute([':mid' => $modelId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        error_log("get_model_compatible_type_codes error: " . $e->getMessage());
        return [];
    }
}

function set_model_cover_compatibility(int $modelId, array $coverTypeCodes): bool {
    if ($modelId <= 0) {
        return false;
    }
    try {
        $pdo = getDB();
        // Validate model ID exists
        $modelCheck = $pdo->prepare("SELECT 1 FROM `phone_models` WHERE `id` = :mid LIMIT 1");
        $modelCheck->execute([':mid' => $modelId]);
        if (!$modelCheck->fetchColumn()) {
            return false;
        }

        $validMap = get_all_cover_types(true);
        $cleanCodes = [];
        foreach ($coverTypeCodes as $code) {
            $code = strtoupper(trim((string) $code));
            if (isset($validMap[$code]) && !in_array($code, $cleanCodes, true)) {
                $cleanCodes[] = $code;
            }
        }

        // Validate product IDs exist and are active in products table
        $prodCheck = $pdo->prepare("SELECT 1 FROM `products` WHERE `id` = :pid AND `status` = 'active' LIMIT 1");
        $verifiedCodes = [];
        foreach ($cleanCodes as $code) {
            $pid = (int) $validMap[$code]['product_id'];
            $prodCheck->execute([':pid' => $pid]);
            if ($prodCheck->fetchColumn()) {
                $verifiedCodes[] = $code;
            }
        }

        $pdo->beginTransaction();
        // Remove existing
        $del = $pdo->prepare("DELETE FROM `model_cover_compatibility` WHERE `model_id` = :mid");
        $del->execute([':mid' => $modelId]);

        // Insert new
        if (!empty($verifiedCodes)) {
            $ins = $pdo->prepare("INSERT INTO `model_cover_compatibility` (`model_id`, `product_id`, `cover_type_code`) VALUES (:mid, :pid, :code)");
            foreach ($verifiedCodes as $code) {
                $ins->execute([
                    ':mid'  => $modelId,
                    ':pid'  => $validMap[$code]['product_id'],
                    ':code' => $code
                ]);
            }
        }
        $pdo->prepare("UPDATE `phone_models` SET `compatibility_configured` = 1 WHERE `id` = :mid")
            ->execute([':mid' => $modelId]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("set_model_cover_compatibility error: " . $e->getMessage());
        return false;
    }
}

function is_cover_type_compatible(string $brand, string $model, int|string $productOrCode): bool {
    $modelRec = get_phone_model_record($brand, $model);
    if (!$modelRec) {
        return false;
    }
    $modelId = (int) $modelRec['id'];
    try {
        $pdo = getDB();
        if (is_int($productOrCode) || ctype_digit((string) $productOrCode)) {
            $pid = (int) $productOrCode;
            $stmt = $pdo->prepare("
                SELECT 1
                FROM `model_cover_compatibility` mcc
                JOIN `products` p ON mcc.product_id = p.id
                WHERE mcc.model_id = :mid AND mcc.product_id = :pid AND p.status = 'active'
                LIMIT 1
            ");
            $stmt->execute([':mid' => $modelId, ':pid' => $pid]);
            return (bool) $stmt->fetchColumn();
        } else {
            $code = strtoupper(trim((string) $productOrCode));
            $stmt = $pdo->prepare("
                SELECT 1
                FROM `model_cover_compatibility` mcc
                JOIN `products` p ON mcc.product_id = p.id
                WHERE mcc.model_id = :mid AND mcc.cover_type_code = :code AND p.status = 'active'
                LIMIT 1
            ");
            $stmt->execute([':mid' => $modelId, ':code' => $code]);
            return (bool) $stmt->fetchColumn();
        }
    } catch (Throwable $e) {
        error_log("is_cover_type_compatible error: " . $e->getMessage());
        return false;
    }
}

// =========================================================================
// 6. STORAGE & UPLOAD VALIDATION
// =========================================================================

// =========================================================================
// 6. BRAND LOGOS & POPULAR BRANDS
// =========================================================================

/**
 * Get brand logo relative URL from assets/images/logos/ (preferring SVG, falling back to PNG).
 *
 * Normalizes filename matching (case-insensitive) and handles brand aliases:
 * - mi.svg -> Xiaomi
 * - Redmi -> Xiaomi (uses mi.svg)
 * - Google -> Google
 * - HMD -> HMD (clean text fallback if file missing)
 *
 * @param string $brandName
 * @return string|null Relative URL path to the logo image, or null for text fallback
 */
function get_brand_logo_url(string $brandName): ?string {
    static $logoFileCache = null;

    $normalized = strtolower(trim($brandName));
    if ($normalized === '') {
        return null;
    }

    // Load available files from assets/images/logos/ once per request
    if ($logoFileCache === null) {
        $logoDir = ROOT_PATH . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'logos';
        $logoFileCache = [];
        if (is_dir($logoDir)) {
            $scanned = scandir($logoDir);
            if ($scanned !== false) {
                foreach ($scanned as $f) {
                    if ($f === '.' || $f === '..') continue;
                    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                    if (in_array($ext, ['svg', 'png', 'jpg', 'jpeg', 'webp', 'jps'], true)) {
                        $logoFileCache[strtolower($f)] = $f;
                    }
                }
            }
        }
    }

    // Brand alias mappings to candidate base filenames or specific logo files
    $aliasMap = [
        'xiaomi'        => ['xioami.jps', 'xiaomi.jpg', 'xioami.jpg', 'xioami', 'xiaomi', 'mi'],
        'tecno'         => ['tecno_mobile_logo.svg', 'tecno_mobile_logo', 'tecno'],
        'redmi'         => ['mi', 'redmi'],
        'huawei/honor'  => ['honor', 'huawei'],
        'honor'         => ['honor', 'huawei'],
        'huawei'        => ['huawei', 'honor'],
        'apple'         => ['apple-logo', 'apple'],
        'ai+'           => ['ai', 'ai+'],
        'ai'            => ['ai'],
        'infinix'       => ['infinix_logo', 'infinix'],
        'itel'          => ['itel_mobile_logo', 'itel'],
        'lava'          => ['lava_international', 'lava'],
        'lenovo'        => ['lenovo_logo_2015', 'lenovo'],
        'micromax'      => ['micromax_logo', 'micromax'],
        'nokia'         => ['nokia'],
        'google'        => ['google', 'google-logo'],
        'google pixel'  => ['google'],
        'hmd'           => ['hmd.png', 'hmd'],
        'iqoo'          => ['iqoo'],
        'motorola'      => ['motorola', 'moto'],
        'oneplus'       => ['oneplus'],
        'oppo'          => ['oppo'],
        'poco'          => ['poco'],
        'realme'        => ['realme'],
        'samsung'       => ['samsung'],
        'vivo'          => ['vivo'],
        'asus'          => ['asus'],
        'nothing'       => ['nothing'],
        'zte'           => ['zte'],
    ];

    $candidates = $aliasMap[$normalized] ?? [
        $normalized,
        str_replace([' ', '/', '-', '_', '+', '.'], '', $normalized)
    ];

    // Check candidate base names or exact filenames
    foreach ($candidates as $base) {
        $cLower = strtolower($base);
        // Direct match if candidate contains extension
        if (isset($logoFileCache[$cLower])) {
            return 'assets/images/logos/' . $logoFileCache[$cLower];
        }
        // Match with extensions in preference order: svg, png, jpg, jpeg, webp, jps
        foreach (['svg', 'png', 'jpg', 'jpeg', 'webp', 'jps'] as $ext) {
            $key = $cLower . '.' . $ext;
            if (isset($logoFileCache[$key])) {
                return 'assets/images/logos/' . $logoFileCache[$key];
            }
        }
    }

    return null;
}

/**
 * Get list of popular/featured phone brands for prominent homepage showcases.
 *
 * @return array
 */
function get_popular_brands(): array {
    return [
        'Apple',
        'Samsung',
        'OnePlus',
        'vivo',
        'OPPO',
        'Realme',
        'Xiaomi',
        'Redmi',
        'Motorola',
        'Nothing',
        'iQOO',
        'Google',
        'Poco',
    ];
}

/**
 * Ensure storage directories exist, have correct permissions, and are protected.
 *
 * @return array Array with status and directory paths
 */
function ensure_storage_directories(): array {
    $dirs = [
        'uploads'        => UPLOAD_PATH,
        'print-ready'    => PRINT_READY_PATH,
        'product-videos' => defined('PRODUCT_VIDEOS_PATH') ? PRODUCT_VIDEOS_PATH : (ROOT_PATH . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'videos' . DIRECTORY_SEPARATOR . 'products')
    ];

    $status = [];
    foreach ($dirs as $key => $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $status[$key] = [
            'path'     => $dir,
            'exists'   => is_dir($dir),
            'writable' => is_writable($dir)
        ];
    }
    return $status;
}

// =========================================================================
// 7. PRODUCT DATA HELPERS
// =========================================================================

/**
 * Fetch active products from MySQL database, with a safe fallback to default covers
 * if database is not yet connected during development.
 *
 * @return array
 */
function get_catalog_products(): array {
    return get_store_products();
}

/**
 * Fetch active products with primary gallery image from MySQL database.
 * Supports keyword search using PDO prepared statements.
 *
 * @param string|null $searchQuery
 * @return array
 */
function get_store_products(?string $searchQuery = null): array {
    try {
        $pdo = getDB();
        $query = "
            SELECT 
                p.id,
                p.product_name,
                p.slug,
                p.description,
                p.specifications,
                p.regular_price,
                p.sale_price,
                p.price,
                p.status,
                p.video_path,
                p.created_at,
                COALESCE(pi.image_path, 'assets/images/products/cover-1-front.svg') AS primary_image,
                COALESCE(pi.alt_text, p.product_name) AS primary_alt
            FROM `products` p
            LEFT JOIN `product_images` pi 
                ON p.id = pi.product_id AND pi.is_primary = 1
            WHERE p.status = 'active'
        ";

        $params = [];
        $cleanSearch = trim($searchQuery ?? '');
        if ($cleanSearch !== '') {
            $query .= " AND (p.product_name LIKE :term1 OR p.description LIKE :term2 OR p.specifications LIKE :term3)";
            $wildcard = '%' . $cleanSearch . '%';
            $params[':term1'] = $wildcard;
            $params[':term2'] = $wildcard;
            $params[':term3'] = $wildcard;
        }

        $query .= " ORDER BY p.id ASC";

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log("get_store_products error: " . $e->getMessage());
        return [];
    }
}

/**
 * Fetch a single product by unique slug, including all associated gallery images.
 *
 * @param string $slug
 * @return array|null Returns product array with 'images' key, or null if not found
 */
function get_product_by_slug(string $slug): ?array {
    $cleanSlug = trim($slug);
    if ($cleanSlug === '') {
        return null;
    }

    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT * FROM `products` WHERE `slug` = :slug AND `status` = 'active' LIMIT 1");
        $stmt->execute([':slug' => $cleanSlug]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            return null;
        }

        // Fetch gallery images ordered by primary first, then display_order
        $imgStmt = $pdo->prepare("
            SELECT id, image_path, alt_text, is_primary, display_order 
            FROM `product_images` 
            WHERE `product_id` = :id 
            ORDER BY `is_primary` DESC, `display_order` ASC
        ");
        $imgStmt->execute([':id' => $product['id']]);
        $product['images'] = $imgStmt->fetchAll(PDO::FETCH_ASSOC);

        // Fallback placeholder image if none exists
        if (empty($product['images'])) {
            $product['images'] = [
                [
                    'id'            => 0,
                    'image_path'    => 'assets/images/products/cover-1-front.svg',
                    'alt_text'      => $product['product_name'],
                    'is_primary'    => 1,
                    'display_order' => 1
                ]
            ];
        }

        return $product;
    } catch (Throwable $e) {
        error_log("get_product_by_slug error: " . $e->getMessage());
        return null;
    }
}

/**
 * Format monetary amount in Indian Rupees (₹).
 *
 * @param float|int|string $amount
 * @return string
 */
function format_inr_price($amount): string {
    $num = is_numeric($amount) ? (float) $amount : 0.0;
    return '₹' . number_format($num, 2);
}

/**
 * Render structured product pricing HTML (Sale price, struck regular price, discount badge).
 *
 * @param float|int|string $regularPrice
 * @param float|int|string|null $salePrice
 * @param string $context 'card' | 'detail' | 'compact'
 * @return string
 */
function render_product_pricing_html($regularPrice, $salePrice = null, string $context = 'card'): string {
    $reg = (float) $regularPrice;
    $sale = ($salePrice !== null && $salePrice !== '') ? (float) $salePrice : null;
    $hasSale = ($sale !== null && $sale > 0 && $sale < $reg);
    $discount = $hasSale ? (int) round((1 - ($sale / $reg)) * 100) : 0;

    $html = '<div class="product-price-wrapper price-context-' . e($context) . '">';
    if ($hasSale) {
        $html .= '<span class="price-current price-sale">' . format_inr_price($sale) . '</span>';
        $html .= '<del class="price-regular-struck">' . format_inr_price($reg) . '</del>';
        $html .= '<span class="price-discount-pill">' . $discount . '% OFF</span>';
    } else {
        $html .= '<span class="price-current">' . format_inr_price($reg) . '</span>';
    }
    $html .= '</div>';
    return $html;
}

/**
 * Parse raw specifications text into an associative array of key => value pairs.
 *
 * @param string|null $specsRaw
 * @return array
 */
function parse_specifications(?string $specsRaw): array {
    if (empty($specsRaw)) {
        return [];
    }

    $lines = explode("\n", $specsRaw);
    $specs = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (str_contains($line, ':')) {
            [$key, $val] = explode(':', $line, 2);
            $cleanKey = trim($key);
            if (strcasecmp($cleanKey, 'Sample Record') === 0 || strcasecmp($cleanKey, 'Sample') === 0) {
                continue;
            }
            $specs[$cleanKey] = trim($val);
        } else {
            $specs[$line] = '';
        }
    }
    return $specs;
}

// =========================================================================
// 8. PHASE 3 — SHOPPING CART & SECURE CUSTOM PHOTO UPLOAD
// =========================================================================

/**
 * Get the current secure session ID for guest cart association.
 *
 * @return string
 */
function get_cart_session_id(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        start_secure_session();
    }
    return session_id();
}

/**
 * Format raw bytes into human-readable string (e.g. 2.4 MB, 850 KB).
 *
 * @param int $bytes
 * @return string
 */
function format_file_size(int $bytes): string {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 0) . ' KB';
    }
    return $bytes . ' B';
}

/**
 * Validate customer uploaded photo file.
 * Checks for upload errors, size limits (10MB), valid image MIME types,
 * valid image extensions, and decodable image headers.
 *
 * @param array $file The $_FILES['photo'] array
 * @return array Array with keys: 'valid' (bool), 'error' (string), 'mime' (string), 'extension' (string)
 */
function validate_uploaded_photo(array $file): array {
    $result = [
        'valid'     => false,
        'error'     => '',
        'mime'      => '',
        'extension' => ''
    ];

    if (!isset($file['error']) || is_array($file['error'])) {
        $result['error'] = 'Invalid upload payload received.';
        return $result;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        switch ($file['error']) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $result['error'] = 'The uploaded photo exceeds the 10 MB maximum file limit.';
                break;
            case UPLOAD_ERR_NO_FILE:
                $result['error'] = 'Please select a photo to upload for your custom cover.';
                break;
            default:
                $result['error'] = 'Photo upload failed due to a server transmission error (Code: ' . $file['error'] . ').';
        }
        return $result;
    }

    // 1. Validate file size (10 MB maximum)
    if ($file['size'] <= 0 || $file['size'] > MAX_UPLOAD_BYTES) {
        $result['error'] = 'The uploaded image must be between 1 KB and 10 MB in size.';
        return $result;
    }

    // 2. Inspect real MIME type using PHP Fileinfo extension
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($file['tmp_name']);

    if (!in_array($detectedMime, ALLOWED_IMAGE_MIMES, true)) {
        $result['error'] = 'Invalid file format (' . htmlspecialchars($detectedMime) . '). Only JPG, PNG, and WEBP images are accepted.';
        return $result;
    }

    // 3. Inspect file extension
    $origName = basename($file['name']);
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_IMAGE_EXTENSIONS, true)) {
        $result['error'] = 'Invalid file extension. Please upload a file ending in .jpg, .jpeg, .png, or .webp.';
        return $result;
    }

    // Normalize jpg/jpeg
    if ($ext === 'jpeg') {
        $ext = 'jpg';
    }

    // 4. Verify image content structure using getimagesize()
    $imgInfo = @getimagesize($file['tmp_name']);
    if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
        $result['error'] = 'The uploaded file is not a valid or readable image.';
        return $result;
    }

    $result['valid'] = true;
    $result['mime'] = $detectedMime;
    $result['extension'] = $ext;
    return $result;
}

/**
 * Store a validated uploaded photo into storage/uploads/ with a cryptographically
 * random filename and secure file permissions.
 *
 * @param array $file The validated $_FILES array
 * @param array $valResult The result array from validate_uploaded_photo()
 * @return array Stored file metadata array
 * @throws RuntimeException If moving the file fails
 */
function store_uploaded_photo(array $file, array $valResult): array {
    ensure_storage_directories();

    $ext = $valResult['extension'];
    $randomName = 'cover_' . bin2hex(random_bytes(16)) . '.' . $ext;
    $destination = UPLOAD_PATH . DIRECTORY_SEPARATOR . $randomName;

    // Move uploaded file to secure storage directory
    $success = false;
    if (is_uploaded_file($file['tmp_name'])) {
        $success = move_uploaded_file($file['tmp_name'], $destination);
    } else {
        // Fallback for CLI testing
        $success = copy($file['tmp_name'], $destination);
    }

    if (!$success) {
        throw new RuntimeException("Failed to write uploaded photo to storage directory.");
    }

    // Set secure read/write permissions (no execution)
    @chmod($destination, 0644);

    return [
        'original_filename' => sanitize_text(basename($file['name'])),
        'stored_filename'   => $randomName,
        'file_path'         => 'storage/uploads/' . $randomName,
        'mime_type'         => $valResult['mime'],
        'file_size'         => (int) $file['size']
    ];
}

/**
 * Get total quantity of items in current customer's cart.
 *
 * @return int
 */
function get_cart_count(?string $overrideSessionId = null): int {
    $sid = $overrideSessionId ?? get_cart_session_id();
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM `cart_items` WHERE `session_id` = :sid");
        $stmt->execute([':sid' => $sid]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log("get_cart_count error: " . $e->getMessage());
        return 0;
    }
}

/**
 * Get all cart items for the current session, joined with product and design details.
 *
 * @return array
 */
function get_cart_items(?string $overrideSessionId = null): array {
    $sid = $overrideSessionId ?? get_cart_session_id();
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            SELECT 
                ci.id AS cart_item_id,
                ci.session_id,
                ci.customer_id,
                ci.product_id,
                ci.phone_brand,
                ci.phone_model,
                ci.quantity,
                ci.created_at AS item_created_at,
                ci.updated_at AS item_updated_at,
                p.product_name,
                p.slug AS product_slug,
                p.regular_price,
                p.sale_price,
                p.price AS unit_price,
                p.status AS product_status,
                COALESCE(pi.image_path, 'assets/images/products/cover-1-front.svg') AS product_image,
                cd.id AS design_id,
                cd.original_filename,
                cd.stored_filename,
                cd.file_path,
                cd.mime_type,
                cd.file_size
            FROM `cart_items` ci
            JOIN `products` p ON ci.product_id = p.id
            LEFT JOIN `product_images` pi ON p.id = pi.product_id AND pi.is_primary = 1
            LEFT JOIN `custom_designs` cd ON ci.id = cd.cart_item_id
            WHERE ci.session_id = :sid
            ORDER BY ci.id DESC
        ");
        $stmt->execute([':sid' => $sid]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            $price = (float) $row['unit_price'];
            $qty = (int) $row['quantity'];
            $subtotal = $price * $qty;

            $regPrice = (float) ($row['regular_price'] ?? $price);
            $salePrice = ($row['sale_price'] !== null && $row['sale_price'] !== '') ? (float) $row['sale_price'] : null;
            $hasSale = ($salePrice !== null && $salePrice > 0 && $salePrice < $regPrice);

            $row['subtotal'] = $subtotal;
            $row['has_sale'] = $hasSale;
            $row['regular_price'] = $regPrice;
            $row['sale_price'] = $salePrice;
            $row['formatted_unit_price'] = format_inr_price($price);
            $row['formatted_regular_price'] = format_inr_price($regPrice);
            $row['discount_percent'] = $hasSale ? (int) round((1 - ($salePrice / $regPrice)) * 100) : 0;
            $isCustom = !empty($row['design_id']);
            $row['is_custom'] = $isCustom;
            $row['product_type'] = $isCustom ? 'Custom Cover' : 'Printed Cover';
            $row['formatted_subtotal'] = format_inr_price($subtotal);
            $row['photo_preview_url'] = $isCustom ? ('view-upload.php?cart_item_id=' . (int) $row['cart_item_id']) : null;
            $row['formatted_file_size'] = format_file_size((int) ($row['file_size'] ?? 0));

            $coverTypeCode = !empty($row['cover_type']) ? strtoupper((string) $row['cover_type']) : null;
            if (!$coverTypeCode) {
                $ctMeta = get_cover_type_by_product_id((int) $row['product_id']);
                $coverTypeCode = $ctMeta['code'] ?? 'C1';
            }
            $ctInfo = get_cover_type_by_code($coverTypeCode);
            $row['cover_type'] = $coverTypeCode;
            $row['cover_type_name'] = $ctInfo['name'] ?? $row['product_name'];
            $row['cover_type_label'] = $row['cover_type_name'];

            $items[] = $row;
        }

        return $items;
    } catch (Throwable $e) {
        error_log("get_cart_items error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get a single cart item by ID, with session ownership verification.
 *
 * @param int $cartItemId
 * @return array|null
 */
function get_cart_item_by_id(int $cartItemId, ?string $overrideSessionId = null): ?array {
    $sid = $overrideSessionId ?? get_cart_session_id();
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            SELECT 
                ci.id AS cart_item_id,
                ci.session_id,
                ci.customer_id,
                ci.product_id,
                ci.phone_brand,
                ci.phone_model,
                ci.quantity,
                p.product_name,
                p.slug AS product_slug,
                p.price AS unit_price,
                p.status AS product_status,
                cd.id AS design_id,
                cd.original_filename,
                cd.stored_filename,
                cd.file_path,
                cd.mime_type,
                cd.file_size
            FROM `cart_items` ci
            JOIN `products` p ON ci.product_id = p.id
            LEFT JOIN `custom_designs` cd ON ci.id = cd.cart_item_id
            WHERE ci.id = :id AND ci.session_id = :sid
            LIMIT 1
        ");
        $stmt->execute([':id' => $cartItemId, ':sid' => $sid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $row['formatted_unit_price'] = format_inr_price($row['unit_price']);
        $row['photo_preview_url'] = 'view-upload.php?cart_item_id=' . (int) $row['cart_item_id'];
        $row['formatted_file_size'] = format_file_size((int) ($row['file_size'] ?? 0));
        return $row;
    } catch (Throwable $e) {
        error_log("get_cart_item_by_id error: " . $e->getMessage());
        return null;
    }
}

/**
 * Add a customized cover item to customer's cart.
 * Transactional: creates a cart_items record and links a custom_designs record.
 * Important: Multiple items with the same product ID remain separate line items.
 *
 * @param int $productId
 * @param string $brand
 * @param string $model
 * @param array $photoMeta
 * @param int $quantity
 * @return int The created cart_item_id
 * @throws RuntimeException
 */
function add_item_to_cart(int $productId, string $brand, string $model, ?array $photoMeta = null, int $quantity = 1): int {
    $sid = get_cart_session_id();
    $qty = max(1, $quantity);

    // Validate brand and model against JSON catalogue
    if (!is_valid_brand($brand)) {
        throw new InvalidArgumentException("Selected phone brand '$brand' is invalid or unsupported.");
    }
    if (!is_valid_model($brand, $model)) {
        throw new InvalidArgumentException("Selected phone model '$model' is not valid for brand '$brand'.");
    }

    $pdo = getDB();
    $pdo->beginTransaction();

    try {
        // 1. Verify product exists, is active, and is in stock
        $prodStmt = $pdo->prepare("SELECT id, product_name, price, stock_status, stock_qty FROM `products` WHERE `id` = :id AND `status` = 'active'");
        $prodStmt->execute([':id' => $productId]);
        $product = $prodStmt->fetch(PDO::FETCH_ASSOC);
        if (!$product) {
            throw new RuntimeException("The selected cover product is currently unavailable.");
        }
        if (($product['stock_status'] ?? 'in_stock') === 'out_of_stock' || (int) ($product['stock_qty'] ?? 1) <= 0) {
            throw new RuntimeException("The selected cover product is currently out of stock.");
        }

        // Server-side model-wise compatibility check
        if (!is_cover_type_compatible($brand, $model, $productId)) {
            $ctMeta = get_cover_type_by_product_id($productId);
            $code = $ctMeta['code'] ?? ('C' . $productId);
            $cname = $ctMeta['name'] ?? ($product['product_name'] ?? 'Cover');
            throw new InvalidArgumentException("Cover type {$code} ({$cname}) is not compatible with '{$brand} {$model}'.");
        }

        $coverTypeMeta = get_cover_type_by_product_id($productId);
        $coverTypeCode = $coverTypeMeta['code'] ?? 'C1';

        // 2. If it's a printed item (no custom photo), combine with existing item if identical
        if ($photoMeta === null) {
            $existingStmt = $pdo->prepare("
                SELECT ci.id, ci.quantity
                FROM `cart_items` ci
                LEFT JOIN `custom_designs` cd ON ci.id = cd.cart_item_id
                WHERE ci.session_id = :sid AND ci.product_id = :pid 
                  AND ci.phone_brand = :brand AND ci.phone_model = :model
                  AND cd.id IS NULL
                LIMIT 1
            ");
            $existingStmt->execute([
                ':sid'   => $sid,
                ':pid'   => $productId,
                ':brand' => $brand,
                ':model' => $model
            ]);
            $existingItem = $existingStmt->fetch(PDO::FETCH_ASSOC);

            if ($existingItem) {
                $newQty = min(99, ((int) $existingItem['quantity']) + $qty);
                $upStmt = $pdo->prepare("UPDATE `cart_items` SET `quantity` = :qty, `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id");
                $upStmt->execute([':qty' => $newQty, ':id' => $existingItem['id']]);
                $pdo->commit();
                return (int) $existingItem['id'];
            }
        }

        // 3. Insert into cart_items (always separate items for each custom design)
        $cartStmt = $pdo->prepare("
            INSERT INTO `cart_items` (`session_id`, `product_id`, `phone_brand`, `phone_model`, `quantity`)
            VALUES (:sid, :pid, :brand, :model, :qty)
        ");
        $cartStmt->execute([
            ':sid'   => $sid,
            ':pid'   => $productId,
            ':brand' => $brand,
            ':model' => $model,
            ':qty'   => $qty
        ]);
        $cartItemId = (int) $pdo->lastInsertId();

        // 4. Link custom design upload if provided
        if ($photoMeta !== null && !empty($photoMeta['stored_filename'])) {
            $designStmt = $pdo->prepare("
                INSERT INTO `custom_designs` (`cart_item_id`, `original_filename`, `stored_filename`, `file_path`, `mime_type`, `file_size`)
                VALUES (:cid, :orig, :stored, :path, :mime, :size)
            ");
            $designStmt->execute([
                ':cid'    => $cartItemId,
                ':orig'   => $photoMeta['original_filename'],
                ':stored' => $photoMeta['stored_filename'],
                ':path'   => $photoMeta['file_path'],
                ':mime'   => $photoMeta['mime_type'],
                ':size'   => $photoMeta['file_size']
            ]);
        }

        $pdo->commit();
        return $cartItemId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log("add_item_to_cart error: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Update an existing cart item's customization (brand, model, and optionally photo).
 * Verifies session ownership to prevent unauthorized edits.
 *
 * @param int $cartItemId
 * @param string $brand
 * @param string $model
 * @param array|null $newPhotoMeta If null, existing photo is preserved
 * @return bool
 */
function update_cart_item_customization(int $cartItemId, string $brand, string $model, ?array $newPhotoMeta = null): bool {
    $existing = get_cart_item_by_id($cartItemId);
    if (!$existing) {
        return false;
    }

    if (!is_valid_brand($brand)) {
        throw new InvalidArgumentException("Selected phone brand '$brand' is invalid.");
    }
    if (!is_valid_model($brand, $model)) {
        throw new InvalidArgumentException("Selected phone model '$model' is not valid for brand '$brand'.");
    }

    $pdo = getDB();
    $pdo->beginTransaction();

    try {
        // 1. Update cart item details
        $cartStmt = $pdo->prepare("
            UPDATE `cart_items` 
            SET `phone_brand` = :brand, `phone_model` = :model, `updated_at` = CURRENT_TIMESTAMP
            WHERE `id` = :id AND `session_id` = :sid
        ");
        $cartStmt->execute([
            ':brand' => $brand,
            ':model' => $model,
            ':id'    => $cartItemId,
            ':sid'   => get_cart_session_id()
        ]);

        // 2. If a replacement photo was uploaded, update custom_designs and clean up old photo
        if ($newPhotoMeta !== null) {
            $oldStoredFilename = $existing['stored_filename'] ?? '';

            $designStmt = $pdo->prepare("
                UPDATE `custom_designs`
                SET `original_filename` = :orig,
                    `stored_filename`   = :stored,
                    `file_path`         = :path,
                    `mime_type`         = :mime,
                    `file_size`         = :size
                WHERE `cart_item_id` = :cid
            ");
            $designStmt->execute([
                ':orig'   => $newPhotoMeta['original_filename'],
                ':stored' => $newPhotoMeta['stored_filename'],
                ':path'   => $newPhotoMeta['file_path'],
                ':mime'   => $newPhotoMeta['mime_type'],
                ':size'   => $newPhotoMeta['file_size'],
                ':cid'    => $cartItemId
            ]);

            // Safely delete previous photo from disk if different
            if ($oldStoredFilename && $oldStoredFilename !== $newPhotoMeta['stored_filename']) {
                $oldPath = UPLOAD_PATH . DIRECTORY_SEPARATOR . $oldStoredFilename;
                if (file_exists($oldPath) && is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }
        }

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log("update_cart_item_customization error: " . $e->getMessage());
        return false;
    }
}

/**
 * Remove an item from the cart, verifying session ownership and deleting
 * the associated uploaded file from disk.
 *
 * @param int $cartItemId
 * @return bool
 */
function remove_cart_item(int $cartItemId): bool {
    $existing = get_cart_item_by_id($cartItemId);
    if (!$existing) {
        return false;
    }

    $pdo = getDB();
    try {
        // Delete record from cart_items (foreign key CASCADE removes custom_designs)
        $stmt = $pdo->prepare("DELETE FROM `cart_items` WHERE `id` = :id AND `session_id` = :sid");
        $stmt->execute([
            ':id'  => $cartItemId,
            ':sid' => get_cart_session_id()
        ]);

        // Delete uploaded photo file from disk safely
        if (!empty($existing['stored_filename'])) {
            $filePath = UPLOAD_PATH . DIRECTORY_SEPARATOR . $existing['stored_filename'];
            if (file_exists($filePath) && is_file($filePath)) {
                @unlink($filePath);
            }
        }

        return true;
    } catch (Throwable $e) {
        error_log("remove_cart_item error: " . $e->getMessage());
        return false;
    }
}

/**
 * Update the quantity for an existing cart item.
 *
 * @param int $cartItemId
 * @param int $quantity
 * @return bool
 */
function update_cart_quantity(int $cartItemId, int $quantity): bool {
    if ($quantity <= 0) {
        return remove_cart_item($cartItemId);
    }

    $sid = get_cart_session_id();
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            UPDATE `cart_items` 
            SET `quantity` = :qty, `updated_at` = CURRENT_TIMESTAMP 
            WHERE `id` = :id AND `session_id` = :sid
        ");
        return $stmt->execute([
            ':qty' => min(99, $quantity),
            ':id'  => $cartItemId,
            ':sid' => $sid
        ]);
    } catch (Throwable $e) {
        error_log("update_cart_quantity error: " . $e->getMessage());
        return false;
    }
}

if (!function_exists('get_store_setting')) {
    function get_store_setting(string $key, ?string $default = null): string {
        if (!isset($GLOBALS['_store_settings_cache'])) {
            $GLOBALS['_store_settings_cache'] = [];
            try {
                $pdo = getDB();
                $rows = $pdo->query("SELECT setting_key, setting_value FROM `store_settings`")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $GLOBALS['_store_settings_cache'][$r['setting_key']] = (string) $r['setting_value'];
                }
            } catch (Throwable $e) {
                error_log("get_store_setting error: " . $e->getMessage());
            }
        }
        return $GLOBALS['_store_settings_cache'][$key] ?? ($default ?? '');
    }
}

/**
 * Calculate cart financial totals server-side using verified database prices.
 *
 * @return array Array with keys: 'subtotal', 'shipping_charge', 'total_amount', 'item_count', 'formatted_*'
 */
/**
 * Validate a coupon code server-side against the `coupons` table.
 *
 * @return array{valid: bool, code: string, discount: float, error: ?string}
 */
function validate_coupon_code(string $code, float $subtotal): array {
    $cleanCode = strtoupper(trim($code));
    if ($cleanCode === '') {
        return ['valid' => false, 'code' => '', 'discount' => 0.0, 'error' => 'Please enter a coupon code.'];
    }
    if (function_exists('is_feature_enabled') && !is_feature_enabled('feature_coupons', true)) {
        return ['valid' => false, 'code' => $cleanCode, 'discount' => 0.0, 'error' => 'Coupons are currently disabled.'];
    }

    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT * FROM `coupons` WHERE `code` = :c AND `status` = 'active' LIMIT 1");
        $stmt->execute([':c' => $cleanCode]);
        $c = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$c) {
            return ['valid' => false, 'code' => $cleanCode, 'discount' => 0.0, 'error' => 'Invalid or inactive coupon code.'];
        }
        if (!empty($c['expires_at']) && strtotime((string) $c['expires_at']) < time()) {
            return ['valid' => false, 'code' => $cleanCode, 'discount' => 0.0, 'error' => 'This coupon has expired.'];
        }
        if ($c['usage_limit'] !== null && (int) $c['used_count'] >= (int) $c['usage_limit']) {
            return ['valid' => false, 'code' => $cleanCode, 'discount' => 0.0, 'error' => 'This coupon has reached its usage limit.'];
        }
        $minOrder = (float) ($c['min_order_amount'] ?? 0);
        if ($subtotal < $minOrder) {
            return ['valid' => false, 'code' => $cleanCode, 'discount' => 0.0, 'error' => 'Minimum order of ' . format_inr_price($minOrder) . ' required for this coupon.'];
        }

        $val = (float) $c['discount_value'];
        if (($c['discount_type'] ?? 'percent') === 'flat') {
            $discount = $val;
        } else {
            $discount = round($subtotal * ($val / 100), 2);
        }
        if ($c['max_discount_amount'] !== null && (float) $c['max_discount_amount'] > 0) {
            $discount = min($discount, (float) $c['max_discount_amount']);
        }
        $discount = round(min($discount, $subtotal), 2);

        return ['valid' => true, 'code' => $cleanCode, 'discount' => $discount, 'error' => null];
    } catch (Throwable $e) {
        error_log("validate_coupon_code error: " . $e->getMessage());
        return ['valid' => false, 'code' => $cleanCode, 'discount' => 0.0, 'error' => 'Could not validate coupon.'];
    }
}

function get_cart_totals(?string $overrideSessionId = null, string $paymentOption = 'full_prepaid'): array {
    $items = get_cart_items($overrideSessionId);
    $subtotal = 0.0;
    $count = 0;

    foreach ($items as $item) {
        $subtotal += (float) $item['subtotal'];
        $count += (int) $item['quantity'];
    }

    // Free delivery on orders at or above configurable threshold (from DB settings or .env)
    $freeShippingThreshold = defined('SHIPPING_FREE_THRESHOLD') ? (float) SHIPPING_FREE_THRESHOLD : 499.00;
    $flatCharge = defined('SHIPPING_FLAT_CHARGE') ? (float) SHIPPING_FLAT_CHARGE : 49.00;

    $dbThresh = get_store_setting('free_shipping_threshold');
    if ($dbThresh !== '') {
        $freeShippingThreshold = (float) $dbThresh;
    }
    $dbFlat = get_store_setting('shipping_charge');
    if ($dbFlat !== '') {
        $flatCharge = (float) $dbFlat;
    }
    $baseShipping = 0.0;
    if ($subtotal > 0 && $subtotal < $freeShippingThreshold) {
        $baseShipping = $flatCharge;
    }

    $codFee = 0.0;
    if ($subtotal > 0 && $paymentOption === 'partial_cod_25') {
        $codFee = function_exists('site_setting') ? max(0.0, (float) site_setting('shipping_cod_fee', '0.00')) : 0.0;
    }
    $shippingCharge = round($baseShipping + $codFee, 2);

    // Apply active coupon if enabled and valid
    $couponCode = null;
    $discountAmount = 0.0;
    if ($subtotal > 0 && !empty($_SESSION['applied_coupon_code']) && (!function_exists('is_feature_enabled') || is_feature_enabled('feature_coupons', true))) {
        $cRes = validate_coupon_code((string) $_SESSION['applied_coupon_code'], $subtotal);
        if ($cRes['valid']) {
            $couponCode = $cRes['code'];
            $discountAmount = $cRes['discount'];
        } else {
            unset($_SESSION['applied_coupon_code']);
        }
    }

    $totalAmount = max(0.0, round($subtotal - $discountAmount + $shippingCharge, 2));

    return [
        'subtotal'                  => $subtotal,
        'coupon_code'               => $couponCode,
        'discount_amount'           => $discountAmount,
        'base_shipping_charge'      => $baseShipping,
        'cod_fee'                   => $codFee,
        'shipping_charge'           => $shippingCharge,
        'total_amount'              => $totalAmount,
        'item_count'                => $count,
        'is_free_shipping'          => ($shippingCharge === 0.0 && $subtotal > 0),
        'free_shipping_threshold'   => $freeShippingThreshold,
        'amount_needed_for_free'    => max(0.0, $freeShippingThreshold - $subtotal),
        'formatted_subtotal'        => format_inr_price($subtotal),
        'formatted_discount'        => format_inr_price($discountAmount),
        'formatted_cod_fee'         => format_inr_price($codFee),
        'formatted_shipping'        => $shippingCharge > 0 ? format_inr_price($shippingCharge) : 'FREE',
        'formatted_total'           => format_inr_price($totalAmount),
    ];
}

// =========================================================================
// 8. CURRENCY & FINANCIAL HELPERS
// =========================================================================

/**
 * Convert an INR amount in rupees (e.g. 499.00) into integer paise (e.g. 49900).
 * Prevents floating-point rounding bugs using round().
 *
 * @param float $rupees
 * @return int
 */
function inr_to_paise(float $rupees): int {
    return (int) round($rupees * 100);
}

/**
 * Convert integer paise back into floating point INR rupees.
 *
 * @param int $paise
 * @return float
 */
function paise_to_inr(int $paise): float {
    return (float) ($paise / 100.0);
}

/**
 * Validate standard 10-digit Indian mobile number starting with 6, 7, 8, or 9.
 *
 * @param string $phone
 * @return bool
 */
function validate_indian_phone(string $phone): bool {
    $cleaned = preg_replace('/[\s\-\(\)\+]/', '', trim($phone));
    if (str_starts_with($cleaned, '91') && strlen($cleaned) === 12) {
        $cleaned = substr($cleaned, 2);
    }
    return (bool) preg_match('/^[6-9]\d{9}$/', $cleaned);
}

/**
 * Clean and normalize a 10-digit Indian phone number.
 *
 * @param string $phone
 * @return string 10-digit string or original if invalid
 */
function normalize_indian_phone(string $phone): string {
    $cleaned = preg_replace('/[\s\-\(\)\+]/', '', trim($phone));
    if (str_starts_with($cleaned, '91') && strlen($cleaned) === 12) {
        $cleaned = substr($cleaned, 2);
    }
    return $cleaned;
}

/**
 * Validate a 6-digit Indian PIN code.
 *
 * @param string $pincode
 * @return bool
 */
function validate_indian_pincode(string $pincode): bool {
    $clean = trim($pincode);
    return (bool) preg_match('/^[1-9][0-9]{5}$/', $clean);
}

/**
 * List of Indian States and Union Territories.
 *
 * @return array
 */
function get_indian_states(): array {
    return [
        'Andaman and Nicobar Islands',
        'Andhra Pradesh',
        'Arunachal Pradesh',
        'Assam',
        'Bihar',
        'Chandigarh',
        'Chhattisgarh',
        'Dadra and Nagar Haveli and Daman and Diu',
        'Delhi',
        'Goa',
        'Gujarat',
        'Haryana',
        'Himachal Pradesh',
        'Jammu and Kashmir',
        'Jharkhand',
        'Karnataka',
        'Kerala',
        'Ladakh',
        'Lakshadweep',
        'Madhya Pradesh',
        'Maharashtra',
        'Manipur',
        'Meghalaya',
        'Mizoram',
        'Nagaland',
        'Odisha',
        'Puducherry',
        'Punjab',
        'Rajasthan',
        'Sikkim',
        'Tamil Nadu',
        'Telangana',
        'Tripura',
        'Uttar Pradesh',
        'Uttarakhand',
        'West Bengal'
    ];
}

// =========================================================================
// 9. ORDER PROCESSING & DATABASE PERSISTENCE
// =========================================================================

/**
 * Generate a unique CoverCraft order number.
 * Format: CC-YYYYMMDD-XXXX (e.g. CC-20261118-9B2F)
 *
 * @return string
 */
function generate_order_number(): string {
    $pdo = getDB();
    $datePart = date('Ymd');
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $randomHex = strtoupper(bin2hex(random_bytes(2))); // 4 uppercase hex characters
        $candidate = "CC-{$datePart}-{$randomHex}";

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `orders` WHERE `order_number` = :num");
        $stmt->execute([':num' => $candidate]);
        if ((int) $stmt->fetchColumn() === 0) {
            return $candidate;
        }
    }
    // Fallback if collision
    return "CC-{$datePart}-" . strtoupper(substr(uniqid(), -4));
}

/**
 * Create a pending order in the database within a transaction.
 * Creates records in `orders`, `order_items`, and links uploaded `custom_designs`.
 *
 * @param array $customerData ['name' => ..., 'phone' => ..., 'email' => ...]
 * @param array $deliveryData ['house' => ..., 'street' => ..., 'landmark' => ..., 'city' => ..., 'state' => ..., 'pincode' => ...]
 * @param array $cartTotals ['subtotal' => ..., 'shipping_charge' => ..., 'total_amount' => ...]
 * @param array $cartItems List of cart item rows from get_cart_items()
 * @return array Created order record with 'order_id', 'order_number', 'total_amount', etc.
 * @throws RuntimeException
 */
/**
 * Calculate authoritative split payment amounts server-side.
 * Ensures online_amount + cod_balance === total_amount to the exact paisa.
 *
 * @param float $totalAmount
 * @param string $paymentOption 'full_prepaid' or 'partial_cod_25'
 * @return array{payment_option: string, total_amount: float, online_amount: float, cod_balance: float}
 */
function calculate_split_payment(float $totalAmount, string $paymentOption = 'full_prepaid'): array {
    $option = ($paymentOption === 'partial_cod_25') ? 'partial_cod_25' : 'full_prepaid';
    $totalPaise = (int) round(max(0.0, $totalAmount) * 100);
    $advPct = function_exists('site_setting') ? (float) site_setting('partial_cod_advance_pct', '25') : 25.0;
    $advPct = max(1.0, min(99.0, $advPct));
    $minAdvPaise = function_exists('site_setting') ? (int) round(max(0.0, (float) site_setting('partial_cod_min_advance', '0.00')) * 100) : 0;

    if ($option === 'partial_cod_25') {
        $onlinePaise = (int) round($totalPaise * ($advPct / 100.0));
        if ($minAdvPaise > 0 && $onlinePaise < $minAdvPaise) {
            $onlinePaise = min($totalPaise, $minAdvPaise);
        }
        $codPaise = $totalPaise - $onlinePaise;
    } else {
        $onlinePaise = $totalPaise;
        $codPaise = 0;
    }

    return [
        'payment_option' => $option,
        'advance_pct'    => (int) round($advPct),
        'balance_pct'    => (int) round(100 - $advPct),
        'total_amount'   => $totalPaise / 100.0,
        'online_amount'  => $onlinePaise / 100.0,
        'cod_balance'    => $codPaise / 100.0,
    ];
}

function create_pending_order(
    array $customerData,
    array $deliveryData,
    array $cartTotals,
    array $cartItems,
    string $paymentOption = 'full_prepaid'
): array {
    if (empty($cartItems)) {
        throw new RuntimeException('Cannot place an order with an empty cart.');
    }

    $split = calculate_split_payment((float) $cartTotals['total_amount'], $paymentOption);
    $deliveryPayStatus = ($split['payment_option'] === 'partial_cod_25') ? 'cod_pending' : 'not_applicable';

    $pdo = getDB();
    $pdo->beginTransaction();

    try {
        $orderNumber = generate_order_number();

        // Build human-readable formatted delivery address
        $addressLines = [];
        $addressLines[] = trim($deliveryData['house'] . ', ' . $deliveryData['street']);
        if (!empty($deliveryData['landmark'])) {
            $addressLines[] = 'Landmark: ' . trim($deliveryData['landmark']);
        }
        $addressLines[] = trim($deliveryData['city'] . ', ' . $deliveryData['state'] . ' - ' . $deliveryData['pincode']);
        $fullAddress = implode("\n", $addressLines);

        // 1. Insert into orders table
        $customerId = $customerData['customer_id'] ?? ($_SESSION['customer_id'] ?? null);

        $orderStmt = $pdo->prepare("
            INSERT INTO `orders` (
                `order_number`, `customer_id`, `customer_name`, `phone`, `email`,
                `delivery_address`, `subtotal`, `shipping_charge`, `coupon_code`, `discount_amount`, `total_amount`,
                `payment_option`, `advance_paid`, `cod_balance`, `delivery_payment_status`,
                `payment_status`, `order_status`
            ) VALUES (
                :order_number, :customer_id, :name, :phone, :email,
                :address, :subtotal, :shipping, :coupon_code, :discount_amount, :total,
                :payment_option, 0.00, :cod_balance, :delivery_pay_status,
                'pending', 'pending'
            )
        ");

        $orderStmt->execute([
            ':order_number'        => $orderNumber,
            ':customer_id'         => $customerId ? (int) $customerId : null,
            ':name'                => sanitize_text($customerData['name']),
            ':phone'               => normalize_indian_phone($customerData['phone']),
            ':email'               => trim(strtolower($customerData['email'])),
            ':address'             => $fullAddress,
            ':subtotal'            => $cartTotals['subtotal'],
            ':shipping'            => $cartTotals['shipping_charge'],
            ':coupon_code'         => $cartTotals['coupon_code'] ?? null,
            ':discount_amount'     => $cartTotals['discount_amount'] ?? 0.00,
            ':total'               => $split['total_amount'],
            ':payment_option'      => $split['payment_option'],
            ':cod_balance'         => $split['cod_balance'],
            ':delivery_pay_status' => $deliveryPayStatus,
        ]);

        $orderId = (int) $pdo->lastInsertId();

        // Validate active status and compatibility for all cart items before finalizing order
        foreach ($cartItems as $item) {
            if (($item['product_status'] ?? 'active') !== 'active') {
                throw new RuntimeException("Cover '{$item['product_name']}' is currently unavailable. Please remove or replace it in your cart.");
            }
            if (!is_cover_type_compatible($item['phone_brand'], $item['phone_model'], (int) $item['product_id'])) {
                throw new RuntimeException("Cover '{$item['product_name']}' is not compatible with '{$item['phone_brand']} {$item['phone_model']}'. Please update your cart.");
            }
        }

        // 2. Insert order items & link custom designs
        $itemStmt = $pdo->prepare("
            INSERT INTO `order_items` (
                `order_id`, `product_id`, `product_name_snapshot`,
                `unit_price`, `quantity`, `phone_brand_snapshot`, `phone_model_snapshot`
            ) VALUES (
                :order_id, :product_id, :name_snap,
                :unit_price, :quantity, :brand_snap, :model_snap
            )
        ");

        $linkDesignStmt = $pdo->prepare("
            UPDATE `custom_designs`
            SET `order_item_id` = :order_item_id
            WHERE `cart_item_id` = :cart_item_id
        ");

        foreach ($cartItems as $item) {
            $itemStmt->execute([
                ':order_id'   => $orderId,
                ':product_id' => (int) $item['product_id'],
                ':name_snap'  => $item['product_name'],
                ':unit_price' => (float) $item['unit_price'],
                ':quantity'   => (int) $item['quantity'],
                ':brand_snap' => $item['phone_brand'],
                ':model_snap' => $item['phone_model']
            ]);

            $orderItemId = (int) $pdo->lastInsertId();

            // Link existing custom design to order item
            if (!empty($item['cart_item_id'])) {
                $linkDesignStmt->execute([
                    ':order_item_id' => $orderItemId,
                    ':cart_item_id'  => (int) $item['cart_item_id']
                ]);
            }
        }

        $pdo->commit();

        return [
            'order_id'        => $orderId,
            'order_number'    => $orderNumber,
            'customer_name'   => $customerData['name'],
            'phone'           => $customerData['phone'],
            'email'           => $customerData['email'],
            'delivery_address'=> $fullAddress,
            'subtotal'        => $cartTotals['subtotal'],
            'shipping_charge' => $cartTotals['shipping_charge'],
            'total_amount'    => $split['total_amount'],
            'payment_option'  => $split['payment_option'],
            'advance_pct'     => $split['advance_pct'],
            'balance_pct'     => $split['balance_pct'],
            'online_amount'   => $split['online_amount'],
            'cod_balance'     => $split['cod_balance'],
        ];
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log("create_pending_order failed: " . $e->getMessage());
        throw $e;
    }
}

/**
 * Record a payment gateway order initialization in the payments table.
 *
 * @param int $orderId Internal orders.id
 * @param string $gatewayOrderNumber Razorpay order ID (e.g. "order_EKwxwAgItmmXdp")
 * @param float $amount Amount in INR
 * @param string $currency 'INR'
 * @return int Payment record ID
 */
function record_pending_payment(int $orderId, string $gatewayOrderNumber, float $amount, string $currency = 'INR'): int {
    $pdo = getDB();
    $stmt = $pdo->prepare("
        INSERT INTO `payments` (
            `order_id`, `gateway`, `gateway_order_id`, `amount`,
            `currency`, `payment_status`
        ) VALUES (
            :order_id, 'razorpay', :gateway_order_id, :amount,
            :currency, 'pending'
        )
    ");
    $stmt->execute([
        ':order_id'         => $orderId,
        ':gateway_order_id' => $gatewayOrderNumber,
        ':amount'           => $amount,
        ':currency'         => $currency
    ]);
    return (int) $pdo->lastInsertId();
}

/**
 * Update order and payment records after verified successful payment.
 * Also safely clears the session cart items and dissociates custom designs from cart items.
 *
 * @param int $orderId
 * @param string $razorpayPaymentId
 * @param string $razorpaySignature
 * @param string $paymentMethod
 * @param array $rawResponse
 * @param string|null $overrideSessionId
 * @return bool
 */
function update_order_payment_success(
    int $orderId,
    string $razorpayPaymentId,
    string $razorpaySignature,
    string $paymentMethod = 'online',
    array $rawResponse = [],
    ?string $overrideSessionId = null
): bool {
    $pdo = getDB();
    $pdo->beginTransaction();

    try {
        // 1. Update payments table
        $payStmt = $pdo->prepare("
            UPDATE `payments`
            SET `gateway_payment_id` = :pay_id,
                `gateway_signature`  = :sig,
                `payment_method`     = :method,
                `payment_status`     = 'captured',
                `raw_response`       = :raw,
                `updated_at`         = CURRENT_TIMESTAMP
            WHERE `order_id` = :order_id
            ORDER BY `id` DESC
            LIMIT 1
        ");
        $payStmt->execute([
            ':pay_id'   => $razorpayPaymentId,
            ':sig'      => $razorpaySignature,
            ':method'   => $paymentMethod,
            ':raw'      => !empty($rawResponse) ? json_encode($rawResponse, JSON_UNESCAPED_SLASHES) : null,
            ':order_id' => $orderId
        ]);

        // 2. Update orders table (respecting full_prepaid vs partial_cod_25)
        $ordFetch = $pdo->prepare("SELECT `total_amount`, `payment_option`, `coupon_code` FROM `orders` WHERE `id` = :order_id LIMIT 1");
        $ordFetch->execute([':order_id' => $orderId]);
        $ordRow = $ordFetch->fetch(PDO::FETCH_ASSOC);
        $ordTotal = $ordRow ? (float) $ordRow['total_amount'] : 0.00;
        $ordOpt = $ordRow['payment_option'] ?? 'full_prepaid';
        $split = calculate_split_payment($ordTotal, $ordOpt);

        if (!empty($ordRow['coupon_code'])) {
            $pdo->prepare("UPDATE `coupons` SET `used_count` = `used_count` + 1 WHERE `code` = :c")
                ->execute([':c' => $ordRow['coupon_code']]);
        }

        $newPaymentStatus = ($split['payment_option'] === 'partial_cod_25') ? 'partially_paid' : 'paid';
        $newDeliveryStatus = ($split['payment_option'] === 'partial_cod_25') ? 'cod_pending' : 'not_applicable';

        $orderStmt = $pdo->prepare("
            UPDATE `orders`
            SET `payment_status`          = :pay_status,
                `advance_paid`            = :adv_paid,
                `cod_balance`             = :cod_bal,
                `delivery_payment_status` = :deliv_status,
                `order_status`            = 'processing',
                `updated_at`              = CURRENT_TIMESTAMP
            WHERE `id` = :order_id
        ");
        $orderStmt->execute([
            ':pay_status'   => $newPaymentStatus,
            ':adv_paid'     => $split['online_amount'],
            ':cod_bal'      => $split['cod_balance'],
            ':deliv_status' => $newDeliveryStatus,
            ':order_id'     => $orderId,
        ]);

        // 3. Clear cart items for this customer session safely
        // First disconnect cart_item_id on custom_designs belonging to this order's items
        $pdo->prepare("
            UPDATE `custom_designs` cd
            JOIN `order_items` oi ON cd.order_item_id = oi.id
            SET cd.cart_item_id = NULL
            WHERE oi.order_id = :order_id
        ")->execute([':order_id' => $orderId]);

        // Now delete the session's cart items
        $sid = $overrideSessionId ?? get_cart_session_id();
        $pdo->prepare("DELETE FROM `cart_items` WHERE `session_id` = :sid")->execute([':sid' => $sid]);

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log("update_order_payment_success failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Mark a payment attempt as failed on order and payments tables.
 * Note: Does NOT delete the cart or uploaded files, allowing customer to retry.
 *
 * @param int $orderId
 * @param string|null $reason
 * @return bool
 */
function update_order_payment_failure(int $orderId, ?string $reason = null): bool {
    $pdo = getDB();
    try {
        $stmt = $pdo->prepare("
            UPDATE `payments`
            SET `payment_status` = 'failed',
                `raw_response`   = :reason,
                `updated_at`     = CURRENT_TIMESTAMP
            WHERE `order_id` = :order_id
            ORDER BY `id` DESC
            LIMIT 1
        ");
        $stmt->execute([
            ':reason'   => $reason ? json_encode(['error' => $reason]) : null,
            ':order_id' => $orderId
        ]);

        $stmt2 = $pdo->prepare("
            UPDATE `orders`
            SET `payment_status` = 'failed',
                `updated_at`     = CURRENT_TIMESTAMP
            WHERE `id` = :order_id AND `payment_status` != 'paid'
        ");
        $stmt2->execute([':order_id' => $orderId]);

        return true;
    } catch (Throwable $e) {
        error_log("update_order_payment_failure error: " . $e->getMessage());
        return false;
    }
}

/**
 * Clear customer's shopping cart session items.
 *
 * @param string|null $overrideSessionId
 * @return void
 */
function clear_cart(?string $overrideSessionId = null): void {
    $sid = $overrideSessionId ?? get_cart_session_id();
    $pdo = getDB();
    try {
        $stmt = $pdo->prepare("DELETE FROM `cart_items` WHERE `session_id` = :sid");
        $stmt->execute([':sid' => $sid]);
    } catch (Throwable $e) {
        error_log("clear_cart error: " . $e->getMessage());
    }
}

/**
 * Retrieve an order by unique order number.
 *
 * @param string $orderNumber E.g. "CC-20261118-9B2F"
 * @return array|null
 */
function get_order_by_number(string $orderNumber): ?array {
    $clean = trim($orderNumber);
    if ($clean === '') {
        return null;
    }
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT * FROM `orders` WHERE `order_number` = :num LIMIT 1");
        $stmt->execute([':num' => $clean]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            return null;
        }
        $order['formatted_subtotal'] = format_inr_price((float) $order['subtotal']);
        $order['formatted_shipping'] = (float) $order['shipping_charge'] > 0 ? format_inr_price((float) $order['shipping_charge']) : 'FREE';
        $order['formatted_total']    = format_inr_price((float) $order['total_amount']);
        return $order;
    } catch (Throwable $e) {
        error_log("get_order_by_number error: " . $e->getMessage());
        return null;
    }
}

/**
 * Retrieve an order by internal database ID.
 *
 * @param int $orderId
 * @return array|null
 */
function get_order_by_id(int $orderId): ?array {
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT * FROM `orders` WHERE `id` = :id LIMIT 1");
        $stmt->execute([':id' => $orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            return null;
        }
        $order['formatted_subtotal'] = format_inr_price((float) $order['subtotal']);
        $order['formatted_shipping'] = (float) $order['shipping_charge'] > 0 ? format_inr_price((float) $order['shipping_charge']) : 'FREE';
        $order['formatted_total']    = format_inr_price((float) $order['total_amount']);
        return $order;
    } catch (Throwable $e) {
        error_log("get_order_by_id error: " . $e->getMessage());
        return null;
    }
}

/**
 * Get all purchased items for an order, including snapshot data and custom design thumbnails.
 *
 * @param int $orderId
 * @return array
 */
function get_order_items(int $orderId): array {
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            SELECT 
                oi.id AS order_item_id,
                oi.order_id,
                oi.product_id,
                oi.product_name_snapshot,
                oi.unit_price,
                oi.quantity,
                oi.phone_brand_snapshot,
                oi.phone_model_snapshot,
                COALESCE(pi.image_path, 'assets/images/products/cover-1-front.svg') AS product_image,
                cd.id AS design_id,
                cd.original_filename,
                cd.stored_filename,
                cd.file_path,
                cd.mime_type,
                cd.file_size
            FROM `order_items` oi
            LEFT JOIN `products` p ON oi.product_id = p.id
            LEFT JOIN `product_images` pi ON p.id = pi.product_id AND pi.is_primary = 1
            LEFT JOIN `custom_designs` cd ON oi.id = cd.order_item_id
            WHERE oi.order_id = :order_id
            ORDER BY oi.id ASC
        ");
        $stmt->execute([':order_id' => $orderId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            $price = (float) $row['unit_price'];
            $qty = (int) $row['quantity'];
            $subtotal = $price * $qty;

            $isCustom = !empty($row['design_id']);
            $row['is_custom'] = $isCustom;
            $row['product_type'] = $isCustom ? 'Custom Cover' : 'Printed Cover';
            $row['subtotal'] = $subtotal;
            $row['formatted_unit_price'] = format_inr_price($price);
            $row['formatted_subtotal'] = format_inr_price($subtotal);
            if ($isCustom) {
                $row['photo_preview_url'] = 'view-upload.php?order_item_id=' . (int) $row['order_item_id'];
            } else {
                $row['photo_preview_url'] = null;
            }

            $coverTypeCode = !empty($row['cover_type_snapshot']) ? strtoupper((string) $row['cover_type_snapshot']) : null;
            if (!$coverTypeCode && !empty($row['product_id'])) {
                $ctMeta = get_cover_type_by_product_id((int) $row['product_id']);
                $coverTypeCode = $ctMeta['code'] ?? 'C1';
            }
            $ctInfo = $coverTypeCode ? get_cover_type_by_code($coverTypeCode) : null;
            $row['cover_type'] = $coverTypeCode;
            $row['cover_type_name'] = $ctInfo['name'] ?? $row['product_name_snapshot'];
            $row['cover_type_label'] = $coverTypeCode ? $row['cover_type_name'] : '';

            $items[] = $row;
        }
        return $items;
    } catch (Throwable $e) {
        error_log("get_order_items error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get payment gateway record for an order.
 *
 * @param int $orderId
 * @return array|null
 */
function get_order_payment(int $orderId): ?array {
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("
            SELECT * FROM `payments`
            WHERE `order_id` = :order_id
            ORDER BY `id` DESC
            LIMIT 1
        ");
        $stmt->execute([':order_id' => $orderId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        error_log("get_order_payment error: " . $e->getMessage());
        return null;
    }
}

// =========================================================================
// CUSTOMER AUTHENTICATION & ACCOUNT FUNCTIONS
// =========================================================================

/**
 * Get the currently logged-in customer profile, if any.
 *
 * @return array|null
 */
function get_logged_in_customer(): ?array {
    if (empty($_SESSION['customer_id'])) {
        return null;
    }
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare("SELECT id, full_name, email, phone, created_at FROM `customers` WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int) $_SESSION['customer_id']]);
        $cust = $stmt->fetch(PDO::FETCH_ASSOC);
        return $cust ?: null;
    } catch (Throwable $e) {
        error_log("get_logged_in_customer error: " . $e->getMessage());
        return null;
    }
}

/**
 * Authenticate customer by email or phone and password.
 *
 * @param string $identity
 * @param string $password
 * @return array|false
 */
function customer_login(string $identity, string $password): array|false {
    $cleanIdentity = trim($identity);
    if ($cleanIdentity === '' || $password === '') {
        return false;
    }

    try {
        $pdo = getDB();
        $cleanPhone = preg_replace('/[^0-9]/', '', $cleanIdentity);

        $stmt = $pdo->prepare("
            SELECT id, full_name, email, phone, password_hash 
            FROM `customers` 
            WHERE LOWER(email) = LOWER(:identity) 
               OR (phone IS NOT NULL AND phone != '' AND REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+91', '') = :clean_phone)
            LIMIT 1
        ");
        $stmt->execute([
            ':identity'    => $cleanIdentity,
            ':clean_phone' => $cleanPhone !== '' ? $cleanPhone : '__NO_PHONE__'
        ]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$customer) {
            return false;
        }

        if (!verify_password($password, $customer['password_hash'])) {
            return false;
        }

        // Regenerate session ID to prevent session fixation while preserving guest cart items
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            $oldSid = session_id();
            if (@session_regenerate_id(true)) {
                $newSid = session_id();
                if ($oldSid !== '' && $newSid !== '' && $oldSid !== $newSid) {
                    $pdo->prepare("UPDATE `cart_items` SET `session_id` = :new_sid WHERE `session_id` = :old_sid")
                        ->execute([':new_sid' => $newSid, ':old_sid' => $oldSid]);
                }
            }
        }

        // Set session
        $_SESSION['customer_id'] = (int) $customer['id'];
        $_SESSION['customer_name'] = $customer['full_name'];
        $_SESSION['customer_email'] = $customer['email'];

        return [
            'id'        => (int) $customer['id'],
            'full_name' => $customer['full_name'],
            'email'     => $customer['email'],
            'phone'     => $customer['phone']
        ];
    } catch (Throwable $e) {
        error_log("customer_login error: " . $e->getMessage());
        return false;
    }
}

/**
 * Register a new customer.
 *
 * @param string $fullName
 * @param string $email
 * @param string $phone
 * @param string $password
 * @return array ['success' => bool, 'error' => ?string, 'customer' => ?array]
 */
function customer_register(string $fullName, string $email, string $phone, string $password): array {
    $name = trim($fullName);
    $cleanEmail = trim(strtolower($email));
    $cleanPhone = trim($phone);

    if (mb_strlen($name) < 2) {
        return ['success' => false, 'error' => 'Please enter your full name (minimum 2 characters).'];
    }
    if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'Please enter a valid email address.'];
    }
    if (strlen($password) < 6) {
        return ['success' => false, 'error' => 'Password must be at least 6 characters long.'];
    }

    try {
        $pdo = getDB();

        // Check if email already registered
        $checkStmt = $pdo->prepare("SELECT id FROM `customers` WHERE LOWER(email) = :email LIMIT 1");
        $checkStmt->execute([':email' => $cleanEmail]);
        if ($checkStmt->fetch()) {
            return ['success' => false, 'error' => 'An account with this email address already exists. Please log in.'];
        }

        $hash = hash_password($password);

        $insertStmt = $pdo->prepare("
            INSERT INTO `customers` (`full_name`, `email`, `phone`, `password_hash`, `created_at`)
            VALUES (:name, :email, :phone, :hash, NOW())
        ");
        $insertStmt->execute([
            ':name'  => $name,
            ':email' => $cleanEmail,
            ':phone' => $cleanPhone !== '' ? normalize_indian_phone($cleanPhone) : null,
            ':hash'  => $hash
        ]);

        $newId = (int) $pdo->lastInsertId();

        // Regenerate session ID on privilege/authentication state change while preserving guest cart
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            $oldSid = session_id();
            if (@session_regenerate_id(true)) {
                $newSid = session_id();
                if ($oldSid !== '' && $newSid !== '' && $oldSid !== $newSid) {
                    $pdo->prepare("UPDATE `cart_items` SET `session_id` = :new_sid WHERE `session_id` = :old_sid")
                        ->execute([':new_sid' => $newSid, ':old_sid' => $oldSid]);
                }
            }
        }

        // Auto login
        $_SESSION['customer_id'] = $newId;
        $_SESSION['customer_name'] = $name;
        $_SESSION['customer_email'] = $cleanEmail;

        return [
            'success'  => true,
            'customer' => [
                'id'        => $newId,
                'full_name' => $name,
                'email'     => $cleanEmail,
                'phone'     => $cleanPhone
            ]
        ];
    } catch (Throwable $e) {
        error_log("customer_register error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Registration failed due to a system error. Please try again.'];
    }
}

/**
 * Get all orders belonging to a customer.
 *
 * @param int $customerId
 * @param string|null $email
 * @param string|null $phone
 * @return array
 */
function get_customer_orders(int $customerId, ?string $email = null, ?string $phone = null): array {
    try {
        $pdo = getDB();

        $query = "
            SELECT 
                o.*,
                (SELECT COUNT(*) FROM `order_items` WHERE `order_id` = o.id) AS item_count
            FROM `orders` o
            WHERE o.customer_id = :cid
        ";
        $params = [':cid' => $customerId];

        if (!empty($email)) {
            $query .= " OR LOWER(o.email) = LOWER(:email)";
            $params[':email'] = trim(strtolower($email));
        }

        $query .= " ORDER BY o.id DESC";

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $orders = [];
        foreach ($rows as $row) {
            $row['formatted_total'] = format_inr_price((float) $row['total_amount']);
            $row['formatted_subtotal'] = format_inr_price((float) $row['subtotal']);
            $row['formatted_shipping'] = format_inr_price((float) $row['shipping_charge']);
            $row['formatted_date'] = date('d M Y, h:i A', strtotime($row['created_at']));
            $orders[] = $row;
        }

        return $orders;
    } catch (Throwable $e) {
        error_log("get_customer_orders error: " . $e->getMessage());
        return [];
    }
}

