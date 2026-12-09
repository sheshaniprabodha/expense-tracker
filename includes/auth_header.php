<?php
/** Layout for login / register pages. Expects $pageTitle. */
$pageTitle = $pageTitle ?? 'Welcome';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/head_assets.php'; ?>
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
</head>
<body class="auth-body">
<div class="auth-shell">
    <section class="auth-aside">
        <a href="index.php" class="brand mb-5">
            <span class="brand-mark"><i class="bi bi-wallet2"></i></span>
            <span class="brand-name"><?= e(APP_NAME) ?></span>
        </a>
        <h2 class="auth-headline">Know where your money goes.</h2>
        <p class="auth-lead">Log income and expenses, sort them into categories, and see monthly and weekly reports without a spreadsheet.</p>
        <ul class="auth-points">
            <li><i class="bi bi-check2-circle"></i> Your own private categories and transactions</li>
            <li><i class="bi bi-check2-circle"></i> Monthly, weekly and category reports</li>
            <li><i class="bi bi-check2-circle"></i> Works on your phone, tablet and desktop</li>
        </ul>
    </section>
    <section class="auth-main">
        <a href="index.php" class="brand brand-dark d-lg-none mb-4">
            <span class="brand-mark"><i class="bi bi-wallet2"></i></span>
            <span class="brand-name"><?= e(APP_NAME) ?></span>
        </a>
        <div class="auth-card">
            <?php foreach (get_flashes() as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
            <?php endforeach; ?>
