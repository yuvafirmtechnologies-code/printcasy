<?php
/**
 * CoverCraft - Admin Secure Logout (Phase 5)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';

admin_logout();
header('Location: login.php?logged_out=1');
exit;

