<?php
/**
 * CoverCraft - Phone Catalogue Manager Library (Phase 5)
 *
 * Implements safe, atomic file operations, file locking, automated timestamped
 * backups, and bidirectional brand/model synchronization.
 *
 * PHP 8.2+ compatible.
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';

/**
 * Create a timestamped backup copy of a catalogue JSON file before modifying.
 *
 * @param string $sourcePath E.g. ROOT_PATH . '/data/brands.json'
 * @return string Path to the created backup file
 * @throws RuntimeException
 */
function backup_catalogue_file(string $sourcePath): string {
    if (!file_exists($sourcePath)) {
        throw new RuntimeException("Cannot backup missing file: {$sourcePath}");
    }

    $backupDir = ROOT_PATH . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($backupDir)) {
        if (!@mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
            throw new RuntimeException("Failed to create backup directory: {$backupDir}");
        }
    }

    $baseName = pathinfo($sourcePath, PATHINFO_FILENAME);
    $timestamp = date('Ymd_His');
    $backupPath = $backupDir . DIRECTORY_SEPARATOR . "{$baseName}_{$timestamp}.json";

    if (!@copy($sourcePath, $backupPath)) {
        throw new RuntimeException("Failed to copy {$sourcePath} to {$backupPath}");
    }

    return $backupPath;
}

/**
 * Write array data to a JSON file atomically using file locking and temp files.
 *
 * @param string $filePath
 * @param array $data
 * @return bool
 * @throws RuntimeException
 */
function save_json_file_atomic(string $filePath, array $data): bool {
    // 1. Validate that data serializes cleanly to JSON
    $jsonContent = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($jsonContent === false || json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException("JSON encoding failed: " . json_last_error_msg());
    }

    // 2. Write to a temporary file in the same directory
    $dir = dirname($filePath);
    $tempFile = $dir . DIRECTORY_SEPARATOR . '.' . basename($filePath) . '.' . bin2hex(random_bytes(4)) . '.tmp';

    $fp = @fopen($tempFile, 'wb');
    if (!$fp) {
        throw new RuntimeException("Cannot open temporary file for writing: {$tempFile}");
    }

    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        @unlink($tempFile);
        throw new RuntimeException("Failed to acquire exclusive lock on {$tempFile}");
    }

    $written = fwrite($fp, $jsonContent);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    if ($written === false || $written !== strlen($jsonContent)) {
        @unlink($tempFile);
        throw new RuntimeException("Incomplete write to temporary file: {$tempFile}");
    }

    // 3. Atomically replace the destination file
    // On Windows, rename over an existing file may fail if locked; fallback to copy+unlink if needed
    if (!@rename($tempFile, $filePath)) {
        if (!@copy($tempFile, $filePath)) {
            @unlink($tempFile);
            throw new RuntimeException("Failed to replace {$filePath} with updated content.");
        }
        @unlink($tempFile);
    }

    // 4. Invalidate in-memory catalogue cache
    $GLOBALS['_cached_phone_catalogue'] = null;
    return true;
}

/**
 * Get active brand catalogue files (v2 and legacy).
 */
function get_active_brands_files(): array {
    $files = [ROOT_PATH . '/data/brands-v2.json', ROOT_PATH . '/data/brands.json'];
    return array_values(array_filter($files, 'file_exists'));
}

/**
 * Get active model catalogue files (v2 and legacy).
 */
function get_active_models_files(): array {
    $files = [ROOT_PATH . '/data/models-v2.json', ROOT_PATH . '/data/models.json'];
    return array_values(array_filter($files, 'file_exists'));
}

/**
 * Add a new phone brand to brands catalogue and initialize its array in models catalogue.
 *
 * @param string $brandName
 * @return bool
 * @throws RuntimeException
 */
function add_catalogue_brand(string $brandName): bool {
    $cleanBrand = trim($brandName);
    if ($cleanBrand === '') {
        throw new InvalidArgumentException("Brand name cannot be empty.");
    }

    $brandsFiles = get_active_brands_files();
    $modelsFiles = get_active_models_files();

    foreach ($brandsFiles as $bf) {
        backup_catalogue_file($bf);
    }
    foreach ($modelsFiles as $mf) {
        backup_catalogue_file($mf);
    }

    // Read current brands from primary
    $primaryBrandsFile = $brandsFiles[0] ?? (ROOT_PATH . '/data/brands-v2.json');
    $brands = json_decode((string) file_get_contents($primaryBrandsFile), true) ?: [];
    foreach ($brands as $b) {
        $name = is_string($b) ? $b : ($b['name'] ?? '');
        if (strcasecmp($name, $cleanBrand) === 0) {
            throw new RuntimeException("Brand '{$cleanBrand}' already exists.");
        }
    }

    $brands[] = $cleanBrand;
    natcasesort($brands);
    $brands = array_values($brands);

    // Read current models from primary
    $primaryModelsFile = $modelsFiles[0] ?? (ROOT_PATH . '/data/models-v2.json');
    $models = json_decode((string) file_get_contents($primaryModelsFile), true) ?: [];
    if (!isset($models[$cleanBrand])) {
        $models[$cleanBrand] = [];
    }

    foreach ($brandsFiles as $bf) {
        save_json_file_atomic($bf, $brands);
    }
    foreach ($modelsFiles as $mf) {
        save_json_file_atomic($mf, $models);
    }
    return true;
}

/**
 * Rename an existing brand in both brands.json and models.json.
 *
 * @param string $oldName
 * @param string $newName
 * @return bool
 * @throws RuntimeException
 */
function rename_catalogue_brand(string $oldName, string $newName): bool {
    $oldName = trim($oldName);
    $newName = trim($newName);

    if ($oldName === '' || $newName === '') {
        throw new InvalidArgumentException("Brand names cannot be empty.");
    }
    if ($oldName === $newName) {
        return true;
    }

    $brandsFiles = get_active_brands_files();
    $modelsFiles = get_active_models_files();

    foreach ($brandsFiles as $bf) {
        backup_catalogue_file($bf);
    }
    foreach ($modelsFiles as $mf) {
        backup_catalogue_file($mf);
    }

    $primaryBrandsFile = $brandsFiles[0] ?? (ROOT_PATH . '/data/brands-v2.json');
    $brands = json_decode((string) file_get_contents($primaryBrandsFile), true) ?: [];
    $found = false;
    foreach ($brands as $idx => $b) {
        $name = is_string($b) ? $b : ($b['name'] ?? '');
        if (strcasecmp($name, $oldName) === 0) {
            $brands[$idx] = $newName;
            $found = true;
            break;
        }
    }

    if (!$found) {
        throw new RuntimeException("Original brand '{$oldName}' not found.");
    }

    natcasesort($brands);
    $brands = array_values($brands);

    $primaryModelsFile = $modelsFiles[0] ?? (ROOT_PATH . '/data/models-v2.json');
    $models = json_decode((string) file_get_contents($primaryModelsFile), true) ?: [];
    $existingModels = $models[$oldName] ?? [];
    unset($models[$oldName]);
    $models[$newName] = $existingModels;

    foreach ($brandsFiles as $bf) {
        save_json_file_atomic($bf, $brands);
    }
    foreach ($modelsFiles as $mf) {
        save_json_file_atomic($mf, $models);
    }
    return true;
}

/**
 * Remove a brand and all its corresponding models after automated backup.
 *
 * @param string $brandName
 * @return bool
 * @throws RuntimeException
 */
function delete_catalogue_brand(string $brandName): bool {
    $brandName = trim($brandName);
    if ($brandName === '') {
        throw new InvalidArgumentException("Brand name cannot be empty.");
    }

    $brandsFiles = get_active_brands_files();
    $modelsFiles = get_active_models_files();

    foreach ($brandsFiles as $bf) {
        backup_catalogue_file($bf);
    }
    foreach ($modelsFiles as $mf) {
        backup_catalogue_file($mf);
    }

    $primaryBrandsFile = $brandsFiles[0] ?? (ROOT_PATH . '/data/brands-v2.json');
    $brands = json_decode((string) file_get_contents($primaryBrandsFile), true) ?: [];
    $cleanBrands = [];
    foreach ($brands as $b) {
        $name = is_string($b) ? $b : ($b['name'] ?? '');
        if (strcasecmp($name, $brandName) !== 0) {
            $cleanBrands[] = $name;
        }
    }

    $primaryModelsFile = $modelsFiles[0] ?? (ROOT_PATH . '/data/models-v2.json');
    $models = json_decode((string) file_get_contents($primaryModelsFile), true) ?: [];
    if (isset($models[$brandName])) {
        unset($models[$brandName]);
    }

    foreach ($brandsFiles as $bf) {
        save_json_file_atomic($bf, array_values($cleanBrands));
    }
    foreach ($modelsFiles as $mf) {
        save_json_file_atomic($mf, $models);
    }
    return true;
}

/**
 * Add a new phone model under a brand in models.json.
 *
 * @param string $brand
 * @param string $modelName
 * @return bool
 * @throws RuntimeException
 */
function add_catalogue_model(string $brand, string $modelName): bool {
    $brand = trim($brand);
    $modelName = trim($modelName);

    if ($brand === '' || $modelName === '') {
        throw new InvalidArgumentException("Brand and model name cannot be empty.");
    }

    $modelsFiles = get_active_models_files();
    foreach ($modelsFiles as $mf) {
        backup_catalogue_file($mf);
    }

    $primaryModelsFile = $modelsFiles[0] ?? (ROOT_PATH . '/data/models-v2.json');
    $models = json_decode((string) file_get_contents($primaryModelsFile), true) ?: [];
    if (!isset($models[$brand])) {
        $models[$brand] = [];
    }

    // Check for duplicate
    foreach ($models[$brand] as $m) {
        $name = is_string($m) ? $m : ($m['name'] ?? '');
        if (strcasecmp($name, $modelName) === 0) {
            throw new RuntimeException("Model '{$modelName}' already exists under brand '{$brand}'.");
        }
    }

    $models[$brand][] = $modelName;
    if ($brand !== 'Apple') {
        natcasesort($models[$brand]);
        $models[$brand] = array_values($models[$brand]);
    }

    foreach ($modelsFiles as $mf) {
        save_json_file_atomic($mf, $models);
    }
    return true;
}

/**
 * Rename an existing model under a brand in models.json.
 *
 * @param string $brand
 * @param string $oldModelName
 * @param string $newModelName
 * @return bool
 * @throws RuntimeException
 */
function rename_catalogue_model(string $brand, string $oldModelName, string $newModelName): bool {
    $brand = trim($brand);
    $oldModelName = trim($oldModelName);
    $newModelName = trim($newModelName);

    if ($brand === '' || $oldModelName === '' || $newModelName === '') {
        throw new InvalidArgumentException("Parameters cannot be empty.");
    }
    if ($oldModelName === $newModelName) {
        return true;
    }

    $modelsFiles = get_active_models_files();
    foreach ($modelsFiles as $mf) {
        backup_catalogue_file($mf);
    }

    $primaryModelsFile = $modelsFiles[0] ?? (ROOT_PATH . '/data/models-v2.json');
    $models = json_decode((string) file_get_contents($primaryModelsFile), true) ?: [];
    if (!isset($models[$brand])) {
        throw new RuntimeException("Brand '{$brand}' not found in catalogue.");
    }

    $found = false;
    foreach ($models[$brand] as $idx => $m) {
        $name = is_string($m) ? $m : ($m['name'] ?? '');
        if (strcasecmp($name, $oldModelName) === 0) {
            $models[$brand][$idx] = $newModelName;
            $found = true;
            break;
        }
    }

    if (!$found) {
        throw new RuntimeException("Model '{$oldModelName}' not found under brand '{$brand}'.");
    }

    foreach ($modelsFiles as $mf) {
        save_json_file_atomic($mf, $models);
    }
    return true;
}

/**
 * Delete a model from a brand in models.json.
 *
 * @param string $brand
 * @param string $modelName
 * @return bool
 * @throws RuntimeException
 */
function delete_catalogue_model(string $brand, string $modelName): bool {
    $brand = trim($brand);
    $modelName = trim($modelName);

    $modelsFiles = get_active_models_files();
    foreach ($modelsFiles as $mf) {
        backup_catalogue_file($mf);
    }

    $primaryModelsFile = $modelsFiles[0] ?? (ROOT_PATH . '/data/models-v2.json');
    $models = json_decode((string) file_get_contents($primaryModelsFile), true) ?: [];
    if (!isset($models[$brand])) {
        return false;
    }

    $clean = [];
    foreach ($models[$brand] as $m) {
        $name = is_string($m) ? $m : ($m['name'] ?? '');
        if (strcasecmp($name, $modelName) !== 0) {
            $clean[] = $name;
        }
    }

    $models[$brand] = array_values($clean);
    foreach ($modelsFiles as $mf) {
        save_json_file_atomic($mf, $models);
    }
    return true;
}
