<?php defined('ABSPATH') || exit; ?>
<?php $navigation = \WooPanelInvoices\Workspace::navigation(); ?>
<div class="woopanel-toolbar no-print"><?php wp_admin_bar_render(); ?></div>
<aside class="dashboard-sidebar no-print">
    <a class="brand" href="<?= $e(reset($navigation)[1]) ?>">
        <span class="brand-mark" aria-hidden="true">W</span><span><b>WooPanel</b><small>مدیریت فروشگاه</small></span>
    </a>
    <nav class="dashboard-nav" aria-label="منوی WooPanel">
        <?php foreach ($navigation as $key => [$label, $href]): ?>
            <a href="<?= $e($href) ?>" <?= $active === $key ? 'aria-current="page"' : '' ?>>
                <span class="nav-icon icon-<?= $e($key) ?>" aria-hidden="true"></span><?= $e($label) ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <?php if (defined('WOOPANEL_BUNDLED_MODULES')) { \WooPanel\App::controls(); } ?>
</aside>
