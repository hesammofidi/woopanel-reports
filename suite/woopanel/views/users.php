<?php defined('ABSPATH') || exit; ?>
<section class="surface hub-panel">
    <h2 class="panel-title"><?= $edit ? 'ویرایش کاربر' : 'افزودن کاربر' ?></h2>
    <form method="post" class="hub-form" action="<?= $e(\WooPanel\Hub::url('users') . ($edit ? '&user=' . $edit->ID : '')) ?>" data-busy>
        <input type="hidden" name="_wpnonce" value="<?= $e($nonce) ?>">
        <input type="hidden" name="user" value="<?= $edit ? (int) $edit->ID : 0 ?>">
        <div class="hub-grid">
            <?php if (!$edit): ?><label>نام کاربری<input class="form-control" name="username" dir="ltr" required></label><?php endif; ?>
            <label>نام نمایشی<input class="form-control" name="name" value="<?= $e($edit ? $edit->display_name : '') ?>"></label>
            <label>ایمیل<input class="form-control" name="email" type="email" dir="ltr" value="<?= $e($edit ? $edit->user_email : '') ?>" required></label>
            <label><?= $edit ? 'رمز جدید (اختیاری)' : 'رمز (حداقل ۱۲ کاراکتر)' ?>
                <input class="form-control" name="password" dir="ltr" minlength="12" maxlength="72" type="password" autocomplete="new-password" <?= $edit ? '' : 'required' ?>>
            </label>
            <label>نقش
                <select class="form-select" name="role">
                    <?php $current = $edit ? ($edit->roles[0] ?? '') : 'customer'; ?>
                    <?php foreach (($edit ? ['' => 'بدون نقش'] : []) + $roleOptions as $role => $label): ?>
                        <option value="<?= $e($role) ?>" <?= $current === $role ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div><button class="btn btn-primary" type="submit">ذخیرهٔ کاربر</button>
            <?php if ($edit): ?><a href="<?= $e(\WooPanel\Hub::url('users')) ?>" class="btn btn-light">لغو ویرایش</a><?php endif; ?>
        </div>
    </form>
</section>
<section class="surface table-panel">
    <header class="panel-heading result-heading">
        <h2 class="panel-title">کاربران قابل مدیریت</h2>
        <form class="filter-panel" method="get" data-busy>
            <input type="hidden" name="action" value="woopanel"><input type="hidden" name="view" value="users">
            <input class="form-control" name="q" type="search" value="<?= $e($search) ?>" aria-label="جست‌وجوی کاربر" placeholder="نام، نام کاربری یا ایمیل">
            <button type="submit" class="btn btn-light">جست‌وجو</button>
        </form>
    </header>
    <div class="table-responsive">
        <table class="table dashboard-table"><thead><tr><th>نام</th><th>نام کاربری</th><th>ایمیل</th><th>نقش</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($users as $user): ?>
                <tr><td><?= $e($user->display_name) ?></td><td><bdi><?= $e($user->user_login) ?></bdi></td><td><bdi><?= $e($user->user_email) ?></bdi></td>
                    <td><?= $e(implode('، ', array_intersect_key($roleOptions, array_flip($user->roles))) ?: 'بدون نقش') ?></td>
                    <td><a class="btn btn-sm btn-light" href="<?= esc_url(add_query_arg('user', $user->ID, \WooPanel\Hub::url('users'))) ?>">ویرایش</a></td></tr>
            <?php endforeach; ?>
            <?php if ($users === []): ?><tr><td class="empty-state" colspan="5">کاربری پیدا نشد.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <nav class="table-pagination" aria-label="صفحه‌بندی کاربران">
            <span>صفحهٔ <?= $page ?> از <?= $totalPages ?></span>
            <div class="page-links">
                <?php if ($page > 1): ?><a href="<?= esc_url(add_query_arg(['page' => $page - 1, 'q' => rawurlencode($search)], \WooPanel\Hub::url('users'))) ?>">قبلی</a><?php endif; ?>
                <?php if ($page < $totalPages): ?><a href="<?= esc_url(add_query_arg(['page' => $page + 1, 'q' => rawurlencode($search)], \WooPanel\Hub::url('users'))) ?>">بعدی</a><?php endif; ?>
            </div>
        </nav>
    <?php endif; ?>
</section>
