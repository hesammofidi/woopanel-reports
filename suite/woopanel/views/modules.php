<?php defined('ABSPATH') || exit; ?>
<section class="surface hub-panel">
    <h2 class="panel-title">وضعیت ماژول‌ها</h2>
    <form method="post" class="hub-form" data-busy>
        <input type="hidden" name="_wpnonce" value="<?= $e($nonce) ?>">
        <?php foreach (\WooPanel\Hub::LABELS as $key => $label): ?>
            <?php $protected = $key === 'sales' && $locked; ?>
            <label class="form-check">
                <?php if ($protected): ?><input type="hidden" name="modules[sales]" value="1"><?php endif; ?>
                <input class="form-check-input" type="checkbox" name="modules[<?= $e($key) ?>]" value="1"
                    <?= $settings[$key] ? 'checked' : '' ?> <?= $protected ? 'disabled' : '' ?>>
                <?= $e($label) ?>
            </label>
        <?php endforeach; ?>
        <?php if ($locked): ?><p>پنل فروشندگان پس از ثبت اولین سفارش دستی قفل شده است.</p><?php endif; ?>
        <p>با فعال بودن پنل فروشندگان، ماژول سفارش‌ها هم باید فعال باشد.</p>
        <div><button class="btn btn-primary" type="submit">ذخیرهٔ ماژول‌ها</button></div>
    </form>
</section>
