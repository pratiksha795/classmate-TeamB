<?php
/**
 * ClassMate - Common Unified Header & Topbar Shell
 * Supports both Team A ($breadcrumbs, $activeNav) and Team B ($pageSubtitle, $activePage) conventions.
 */

$pageTitle = $pageTitle ?? 'ClassMate Dashboard';
$breadcrumbs = $breadcrumbs ?? [$pageTitle];
if (!isset($activeNav) || $activeNav === '') {
    $activeNav = $activePage ?? '';
}
$user = currentUser();
$displayName = $user['full_name'] ?? ($_SESSION['username'] ?? 'ClassMate User');
$displayRole = $user['role'] ?? ($_SESSION['role_name'] ?? 'User');
$initials = getInitials($displayName);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo e($pageTitle); ?> - ClassMate</title>
  <link rel="icon" type="image/svg+xml" href="<?php echo e(url('assets/img/favicon.svg')); ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?php echo e(url('assets/css/style.css')); ?>">
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="app-layout">
  <?php require __DIR__ . '/sidebar.php'; ?>

  <div class="main-wrapper">
    <header class="topbar no-print">
      <div class="topbar-left">
        <button type="button" class="menu-toggle" id="menuToggle" aria-label="Open Navigation Menu">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>
          </svg>
        </button>

        <nav class="breadcrumb" aria-label="Breadcrumb">
          <a href="<?php echo e(url('dashboard.php')); ?>">ClassMate</a>
          <?php foreach ($breadcrumbs as $idx => $crumb): ?>
            <span>/</span>
            <?php if (is_array($crumb)): ?>
              <a href="<?php echo e($crumb['url']); ?>"><?php echo e($crumb['label']); ?></a>
            <?php else: ?>
              <span class="<?php echo ($idx === count($breadcrumbs) - 1) ? 'breadcrumb-current' : ''; ?>"><?php echo e($crumb); ?></span>
            <?php endif; ?>
          <?php endforeach; ?>
        </nav>
      </div>

      <div class="topbar-right">
        <div class="user-pill">
          <div class="user-avatar"><?php echo e($initials); ?></div>
          <div class="user-meta">
            <span class="user-name"><?php echo e($displayName); ?></span>
            <span class="user-role"><?php echo e($displayRole); ?></span>
          </div>
        </div>
        <a href="<?php echo e(url('logout.php')); ?>" class="btn btn-secondary btn-sm" title="Sign out of ClassMate">Logout</a>
      </div>
    </header>

    <main class="content">
