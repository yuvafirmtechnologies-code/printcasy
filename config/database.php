<?php
/**
 * CoverCraft - Mobile Cover Store
 * Database Connection & PDO Factory
 *
 * Provides a singleton PDO connection with exception-based error handling,
 * prepared statements, and utf8mb4 encoding.
 */

require_once __DIR__ . '/config.php';

class Database {
    private static ?PDO $instance = null;

    /**
     * Get the active PDO database connection instance.
     *
     * @return PDO
     * @throws RuntimeException If database connection cannot be established
     */
    public static function getConnection(): PDO {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $host = DB_HOST;
        $port = DB_PORT;
        $db   = DB_NAME;
        $user = DB_USER;
        $pass = DB_PASS;
        $charset = DB_CHARSET;

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 3,
        ];

        // Attempt primary connection
        $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
        try {
            self::$instance = new PDO($dsn, $user, $pass, $options);
            return self::$instance;
        } catch (PDOException $primaryException) {
            // Log technical details internally; never leak to customer
            error_log("Database connection attempt failed on port {$port}: " . $primaryException->getMessage());

            // Smart fallback: If primary port (e.g. 3307) failed, try standard port 3306 (or 3307 if on 3306)
            $fallbackPort = ($port === 3307) ? 3306 : 3307;
            try {
                $fallbackDsn = "mysql:host={$host};port={$fallbackPort};dbname={$db};charset={$charset}";
                self::$instance = new PDO($fallbackDsn, $user, $pass, $options);
                return self::$instance;
            } catch (PDOException $fallbackException) {
                error_log("Database fallback connection attempt also failed on port {$fallbackPort}: " . $fallbackException->getMessage());
            }

            // Both primary and fallback failed: handle error safely
            self::handleConnectionError($primaryException);
            throw new RuntimeException("Database service is currently unavailable. Please try again shortly.");
        }
    }

    /**
     * Test if database connection is functional.
     *
     * @return bool
     */
    public static function testConnection(): bool {
        try {
            $pdo = self::getConnection();
            $stmt = $pdo->query("SELECT 1");
            return $stmt !== false;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Handle connection errors securely without leaking sensitive credentials to users.
     *
     * @param PDOException $e
     */
    private static function handleConnectionError(PDOException $e): void {
        if (APP_DEBUG && php_sapi_name() !== 'cli') {
            http_response_code(500);
            ?>
            <!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="utf-8">
                <title>Database Setup Notice — CoverCraft</title>
                <style>
                    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #101827; color: #f9fafb; margin: 0; padding: 2rem; display: flex; justify-content: center; align-items: center; min-height: 80vh; }
                    .card { background: #1f2937; border: 1px solid #374151; border-radius: 12px; max-width: 580px; width: 100%; padding: 2rem; box-shadow: 0 10px 25px rgba(0,0,0,0.4); }
                    h1 { color: #f87171; font-size: 1.4rem; margin-top: 0; }
                    p { color: #9ca3af; line-height: 1.6; font-size: 0.95rem; }
                    code { background: #111827; color: #60a5fa; padding: 0.2rem 0.4rem; border-radius: 4px; font-size: 0.9em; font-family: monospace; }
                    .tip { background: rgba(59, 130, 246, 0.1); border-left: 3px solid #3b82f6; padding: 0.8rem 1rem; border-radius: 4px; color: #93c5fd; margin-top: 1rem; font-size: 0.9rem; }
                </style>
            </head>
            <body>
                <div class="card">
                    <h1>⚠️ Database Connection Notice</h1>
                    <p>Unable to connect to MySQL database <code><?= htmlspecialchars(DB_NAME) ?></code> on <code><?= htmlspecialchars(DB_HOST) ?>:<?= htmlspecialchars((string) DB_PORT) ?></code>.</p>
                    <p><strong>XAMPP Check:</strong> Ensure MySQL / MariaDB service is started in the XAMPP Control Panel and the database <code>mobile_cover_store</code> has been imported from <code>database/schema.sql</code>.</p>
                    <div class="tip">
                        <strong>Credentials Guide:</strong> Default XAMPP settings use user <code>root</code> with no password. Configure them in <code>config/config.php</code> or <code>.env</code>.
                    </div>
                </div>
            </body>
            </html>
            <?php
            exit;
        }
    }
}

/**
 * Global procedural helper to obtain the PDO database connection.
 *
 * @return PDO
 */
function getDB(): PDO {
    return Database::getConnection();
}

