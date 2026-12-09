<?php
/**
 * App layout: sidebar + top bar. Expects (optional) variables:
 *   $pageTitle, $activePage, $useCharts
 */
$user       = $user ?? require_login();
$pageTitle  = $pageTitle  ?? 'Dashboard';
$activePage = $activePage ?? '';
$useCharts  = $useCharts  ?? false;

$navItems = [
    'dashboard'    => ['dashboard.php',    'bi-grid-1x2-fill',   'Dashboard'],
    'transactions' => ['transactions.php', 'bi-arrow-left-right', 'Transactions'],
    'categories'   => ['categories.php',   'bi-tags-fill',       'Categories'],
    'reports'      => ['reports.php',      'bi-bar-chart-fill',  'Reports'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/head_assets.php'; ?>
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <?php if ($useCharts): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
        <script>window.PB_CURRENCY = <?= json_for_js(CURRENCY) ?>;</script>
        <script src="assets/js/charts.js"></script>
    <?php endif; ?>
</head>
<body class="app-body">

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<aside class="sidebar" id="sidebar" aria-label="Main navigation">
    <a href="dashboard.php" class="brand">
        <span class="brand-mark"><i class="bi bi-wallet2"></i></span>
        <span class="brand-name"><?= e(APP_NAME) ?></span>
    </a>

    <a href="transaction_form.php" class="btn btn-accent w-100 mb-4">
        <i class="bi bi-plus-lg me-1"></i> Add transaction
    </a>

    <nav class="nav flex-column gap-1">
        <?php foreach ($navItems as $key => [$href, $icon, $label]): ?>
            <a href="<?= e($href) ?>" class="side-link <?= $activePage === $key ? 'active' : '' ?>"
               <?= $activePage === $key ? 'aria-current="page"' : '' ?>>
                <i class="bi <?= e($icon) ?>"></i><span><?= e($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-foot">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="avatar"><?= e(initials($user['name'])) ?></span>
            <div class="min-w-0">
                <div class="fw-semibold text-truncate"><?= e($user['name']) ?></div>
                <div class="small text-truncate sidebar-muted"><?= e($user['email']) ?></div>
            </div>
        </div>
        <form method="post" action="logout.php">
            <?= csrf_field() ?>
            <button type="submit" class="side-link w-100 border-0 bg-transparent">
                <i class="bi bi-box-arrow-left"></i><span>Log out</span>
            </button>
        </form>
    </div>
</aside>

<div class="main-wrap">
    <header class="topbar">
        <button class="btn btn-icon d-lg-none" type="button" data-sidebar-toggle aria-label="Open menu">
            <i class="bi bi-list fs-4"></i>
        </button>
        <h1 class="topbar-title"><?= e($pageTitle) ?></h1>

        <div class="ms-auto d-flex align-items-center gap-2">
            <a href="transaction_form.php" class="btn btn-primary btn-sm d-none d-sm-inline-flex align-items-center">
                <i class="bi bi-plus-lg me-1"></i> New
            </a>
            <div class="dropdown">
                <button class="btn btn-user dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="avatar avatar-sm"><?= e(initials($user['name'])) ?></span>
                    <span class="d-none d-md-inline ms-2"><?= e($user['name']) ?></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                    <li><span class="dropdown-item-text small text-muted"><?= e($user['email']) ?></span></li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form method="post" action="logout.php">
                            <?= csrf_field() ?>
                            <button class="dropdown-item" type="submit"><i class="bi bi-box-arrow-left me-2"></i>Log out</button>
                        </form>
                    </li>
                </ul>
            </div>
        </div>
    </header>

    <main class="content">
        <?php foreach (get_flashes() as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show auto-dismiss" role="alert">
                <i class="bi <?= $f['type'] === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?> me-2"></i>
                <?= e($f['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endforeach; ?>
