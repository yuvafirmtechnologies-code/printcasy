<?php
/**
 * PRINTCASY - Customer Logout Handler
 */

declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';

start_secure_session();

unset(
    $_SESSION['customer_id'],
    $_SESSION['customer_name'],
    $_SESSION['customer_email'],
    $_SESSION['authorized_orders'],
    $_SESSION['active_checkout']
);

// Regenerate session ID on logout while preserving any guest cart items
if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
    $oldSid = session_id();
    if (@session_regenerate_id(true)) {
        $newSid = session_id();
        if ($oldSid !== '' && $newSid !== '' && $oldSid !== $newSid) {
            try {
                $pdo = getDB();
                $pdo->prepare("UPDATE `cart_items` SET `session_id` = :new_sid WHERE `session_id` = :old_sid")
                    ->execute([':new_sid' => $newSid, ':old_sid' => $oldSid]);
            } catch (Throwable $e) {
                error_log("logout cart migration error: " . $e->getMessage());
            }
        }
    }
}

$_SESSION['flash_success'] = 'You have been successfully logged out.';
header('Location: index.php');
exit;
