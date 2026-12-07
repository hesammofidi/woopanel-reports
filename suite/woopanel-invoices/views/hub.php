<?php defined('ABSPATH') || exit; ?>
<header class="page-hero"><div><h1><?= $e($title) ?></h1></div></header>
<?php if ($error !== ''): ?><p class="alert alert-danger" role="alert"><?= $e($error) ?></p><?php endif; ?>
<?php if ($saved): ?><p class="alert alert-success" role="status">تغییرات ذخیره شد.</p><?php endif; ?>
<?php require $hubViews . '/' . ($workspaceSection === 'overview' ? 'performance' : $workspaceSection) . '.php'; ?>
