<?php
/**
 * CoverCraft - Admin Index Router (Phase 5)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/admin_auth.php';

if (is_admin_logged_in()) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}
exit;

