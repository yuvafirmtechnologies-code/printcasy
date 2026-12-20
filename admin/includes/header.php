<?php
/**
 * PRINTCASY - Admin Layout Top Navigation Header (Phase 1)
 */

declare(strict_types=1);

require_once __DIR__ . '/admin_auth.php';
require_admin_login();

$currentAdmin = get_current_admin();
$flashMessage = get_admin_flash();
$adminPageTitle = $pageTitle ?? 'Admin Dashboard — PRINTCASY';
$topbarTitle = trim(preg_replace('/\s*[—–|-]\s*PRINTCASY.*$/u', '', (string) $adminPageTitle));
if ($topbarTitle === '') {
    $topbarTitle = 'Admin Dashboard';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($adminPageTitle) ?></title>
  <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body class="admin-body">
  <div class="admin-layout">
    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <div class="admin-main">
      <header class="admin-topbar">
        <div class="topbar-left">
          <button type="button" class="mobile-menu-toggle" aria-label="Toggle navigation menu" aria-expanded="false">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
          </button>
          <span class="topbar-page-title"><?= e($topbarTitle) ?></span>
        </div>

        <div class="topbar-right">
          <span class="admin-welcome-text">Signed in as <strong><?= e($currentAdmin['full_name'] ?? $currentAdmin['username']) ?></strong></span>
          <a href="../index.php" target="_blank" class="topbar-store-link" title="Open public store in a new browser tab">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
            <span>View Storefront</span>
          </a>
          <a href="logout.php" class="logout-link" title="Sign out securely">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            <span>Sign Out</span>
          </a>
        </div>
      </header>

      <div class="admin-content">
        <?php if ($flashMessage): ?>
          <div class="alert-box alert-<?= e($flashMessage['type']) ?> admin-flash-alert" role="alert" style="margin-bottom: 1.5rem;">
            <span class="alert-message"><?= e($flashMessage['message']) ?></span>
          </div>
        <?php endif; ?>

