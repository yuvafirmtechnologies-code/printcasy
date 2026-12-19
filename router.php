<?php
/**
 * CoverCraft - Development Server Router & Security Gateway
 *
 * Used with PHP's built-in web server: `php -S localhost:8000 router.php`
 *
 * Security Responsibilities:
 * 1. Blocks direct HTTP access to environment configuration files (.env, .env.*).
 * 2. Blocks direct access to hidden files and directories (.git, .gitignore, .vscode, etc.).
 * 3. Blocks direct access to private directories: /storage/, /config/, /database/, /sql/, /scratch/, /data/backups/.
 * 4. Blocks path traversal attacks (.. sequences, encoded traversals).
 * 5. Denies access to sensitive extensions: .sql, .log, .md, .bak, .ini, .conf, .tmp.
 * 6. Serves legitimate storefront and admin PHP scripts and static assets (CSS, JS, images, SVG, JSON catalogue).
 * 7. Emits generic, safe HTTP 403/404 responses without leaking internal filesystem paths.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

$rawUri = $_SERVER['REQUEST_URI'] ?? '/';
$parsedPath = parse_url($rawUri, PHP_URL_PATH) ?? '/';

// Decode URL percent-encoding to catch encoded traversal and file access
$path = rawurldecode($parsedPath);
$path = str_replace('\\', '/', $path);

/**
 * Emit a clean, generic 403 Forbidden error response and terminate.
 */
function deny_access(string $reason = 'Access denied.'): void {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo "403 Forbidden: Access denied.\n";
    exit;
}

/**
 * Emit a clean, generic 404 Not Found error response and terminate.
 */
function not_found(): void {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo "404 Not Found: The requested resource could not be found.\n";
    exit;
}

// -------------------------------------------------------------------------
// 1. PATH TRAVERSAL DEFENSE
// -------------------------------------------------------------------------
if (str_contains($rawUri, '..') || str_contains($path, '..') || str_contains($path, "\0")) {
    deny_access();
}

// -------------------------------------------------------------------------
// 2. BLOCKED SENSITIVE DIRECTORIES & FILES
// -------------------------------------------------------------------------
$cleanPathLower = strtolower($path);

// Block any dotfile or hidden directory (e.g. /.env, /.git, /.gitignore, /.env.example)
if (preg_match('#(^|/)\.[a-zA-Z0-9_-]#', $cleanPathLower)) {
    deny_access();
}

// Block protected internal directories from direct web access
$blockedPrefixes = [
    '/storage/',
    '/config/',
    '/database/',
    '/data/backups/',
    '/includes/',
    '/sql/',
    '/scratch/'
];

foreach ($blockedPrefixes as $prefix) {
    if (str_starts_with($cleanPathLower, $prefix) || $cleanPathLower === rtrim($prefix, '/')) {
        deny_access();
    }
}

// Block direct access to config.php or database.php at any path
if (preg_match('#(^|/)(config|database)\.php$#i', $cleanPathLower)) {
    deny_access();
}

// Block sensitive file extensions
$blockedExtensions = [
    'env', 'example', 'sql', 'sqlite', 'sqlite3', 'db', 'log', 'md', 'bak', 'ini', 'conf',
    'sh', 'bat', 'cmd', 'ps1', 'exe', 'tmp', 'temp', 'git'
];

$ext = strtolower(pathinfo($cleanPathLower, PATHINFO_EXTENSION));
if (in_array($ext, $blockedExtensions, true)) {
    deny_access();
}

// Specific data files to protect: devices.json is a private raw dataset
if ($cleanPathLower === '/data/devices.json') {
    deny_access();
}

// -------------------------------------------------------------------------
// 3. TARGET FILE RESOLUTION & VALIDATION
// -------------------------------------------------------------------------
$docRoot = realpath(__DIR__);
if ($docRoot === false) {
    $docRoot = __DIR__;
}

$target = $docRoot . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);

// If target is a directory, look for index.php (e.g. /admin/) or shop.php (root storefront)
if (is_dir($target)) {
    foreach (['index.php', 'shop.php'] as $entryFile) {
        $entryPath = rtrim($target, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $entryFile;
        if (file_exists($entryPath)) {
            chdir(dirname($entryPath));
            require $entryPath;
            exit;
        }
    }
    // Prevent directory listing
    deny_access();
}

// If target file does not exist, return 404
if (!file_exists($target)) {
    not_found();
}

// Ensure the resolved realpath is strictly within the project document root
$realTarget = realpath($target);
if ($realTarget === false || !str_starts_with($realTarget, $docRoot)) {
    deny_access();
}

// -------------------------------------------------------------------------
// 4. SCRIPT EXECUTION VS STATIC ASSET STREAMING
// -------------------------------------------------------------------------
$fileExt = strtolower(pathinfo($realTarget, PATHINFO_EXTENSION));

// If target is a PHP file, execute it within its directory context
if ($fileExt === 'php') {
    chdir(dirname($realTarget));
    require $realTarget;
    exit;
}

// Allowed static file extensions for the public storefront and admin
$allowedStaticExtensions = [
    'css', 'js', 'json', 'svg', 'png', 'jpg', 'jpeg', 'webp',
    'gif', 'ico', 'woff', 'woff2', 'ttf', 'eot', 'map', 'txt',
    'mp4', 'webm', 'jps', 'mkv'
];

if (in_array($fileExt, $allowedStaticExtensions, true)) {
    if ($fileExt === 'jps') {
        header('Content-Type: image/jpeg');
        readfile($realTarget);
        exit;
    }
    if ($fileExt === 'mkv') {
        header('Content-Type: video/x-matroska');
        readfile($realTarget);
        exit;
    }
    // Return false to instruct PHP built-in server to stream the static file
    return false;
}

// Any other file type is forbidden by default
deny_access();

