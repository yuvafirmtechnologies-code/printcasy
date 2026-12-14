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
    $_SESSION['customer_email']
);

$_SESSION['flash_success'] = 'You have been successfully logged out.';
header('Location: index.php');
exit;
