<?php defined('ABSPATH') || exit; ?>
<?php \WooPanelInvoices\Workspace::prepareToolbar(); ?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> | WooPanel</title>
    <link rel="stylesheet" href="<?= $e($assets . 'bootstrap.rtl.min.css') ?>">
    <link rel="stylesheet" href="<?= $e($assets . 'app.css') ?>">
    <link rel="stylesheet" href="<?= esc_url(includes_url('css/dashicons.min.css')) ?>">
    <link rel="stylesheet" href="<?= esc_url(includes_url('css/admin-bar-rtl.min.css')) ?>">
    <link rel="stylesheet" href="<?= $e($assets . 'workspace.css?ver=' . filemtime(dirname(__DIR__) . '/assets/workspace.css')) ?>">
    <link rel="stylesheet" href="<?= $e($assets . 'invoice.css') ?>">
    <script defer src="<?= $e($assets . 'app.js?ver=' . filemtime(dirname(__DIR__) . '/assets/app.js')) ?>"></script>
    <?php if (defined('WOOPANEL_BUNDLED_MODULES')): ?>
        <link rel="stylesheet" href="<?= $e(\WooPanel\Hub::reportsAssets() . 'responsive.css?ver=' . \WooPanel\Hub::VERSION) ?>">
        <script defer src="<?= $e(\WooPanel\Hub::reportsAssets() . 'navigation.js?ver=' . \WooPanel\Hub::VERSION) ?>"></script>
        <link rel="stylesheet" href="<?= $e(\WooPanel\Hub::assets() . 'hub.css?ver=' . \WooPanel\Hub::VERSION) ?>">
        <script defer src="<?= $e(\WooPanel\Hub::assets() . 'hub.js?ver=' . \WooPanel\Hub::VERSION) ?>"></script>
        <?php if ($template === 'orders' || in_array($workspaceSection ?? '', ['overview', 'performance'], true)): ?>
            <script defer src="<?= $e($assets . 'persian-calendar.js?ver=' . \WooPanel\Hub::VERSION) ?>"></script>
        <?php endif; ?>
        <?php \WooPanel\App::head(); ?>
    <?php endif; ?>
</head>
<body class="dashboard-body">
<?php $active = $workspaceSection ?? 'orders'; require __DIR__ . '/workspace-navigation.php'; ?>
<main class="dashboard-main" id="main-content"><?= $content ?></main>
<?php if (defined('WOOPANEL_BUNDLED_MODULES')): ?><div class="hub-loading no-print" data-woopanel-loading hidden role="status"><div><span class="spinner-border" aria-hidden="true"></span> در حال پردازش…</div></div><?php endif; ?>
<?php wp_print_scripts('admin-bar'); ?>
</body>
</html>
