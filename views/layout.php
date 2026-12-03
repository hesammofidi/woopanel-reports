<?php defined('ABSPATH') || exit; ?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> | WooPanel</title>
    <link rel="stylesheet" href="<?= $e($assets . 'bootstrap.rtl.min.css') ?>">
    <link rel="stylesheet" href="<?= $e($assets . 'app.css') ?>">
    <script defer src="<?= $e($assets . 'app.js') ?>"></script>
    <script defer src="<?= $e($assets . 'persian-calendar.js') ?>"></script>
</head>
<body class="dashboard-body">
<aside class="dashboard-sidebar no-print">
    <a class="brand" href="<?= $e($url(['view' => 'sales'])) ?>">
        <span class="brand-mark" aria-hidden="true">W</span><span><b>WooPanel</b><small>گزارش‌های فروشگاه</small></span>
    </a>
    <nav class="dashboard-nav" aria-label="منوی پنل گزارش‌گیری">
        <?php foreach (['sales' => 'گزارش فروش', 'products' => 'فروش محصولات'] as $key => $label): ?>
            <a href="<?= $e($url(['view' => $key])) ?>" <?= $route === $key ? 'aria-current="page"' : '' ?>>
                <span class="nav-icon icon-<?= $e($key) ?>" aria-hidden="true"></span><?= $e($label) ?>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>
<main class="dashboard-main" id="main-content"><?= $content ?></main>
</body>
</html>
