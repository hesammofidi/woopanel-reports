<?php defined('ABSPATH') || exit; $showDiscount = defined('WOOPANEL_BUNDLED_MODULES'); ?>
<header class="page-hero">
    <div><h1><?= $showDiscount ? 'کارمزد و تخفیف درگاه‌ها' : 'کارمزد درگاه‌ها' ?></h1><p>درصد کارمزد از مبلغ فروش و درصد مالیات از مبلغ کارمزد محاسبه می‌شود.</p></div>
</header>
<?php if ($saved): ?><p class="alert alert-success" role="status">تنظیمات این درگاه ذخیره شد.</p><?php endif; ?>
<?php if ($error !== ''): ?><p class="alert alert-danger" role="alert"><?= $e($error) ?></p><?php endif; ?>
<?php if ($options === []): ?>
    <div class="surface empty-state"><h2>درگاه پرداختی برای تنظیم پیدا نشد</h2></div>
<?php else: ?>
    <section class="surface report-filters" aria-labelledby="gateway-fee-form">
        <h2 class="panel-title" id="gateway-fee-form">تنظیم نرخ درگاه</h2>
        <form class="filter-panel" method="post" action="<?= $e($url(['view' => 'fees'])) ?>" data-gateway-fees>
            <input type="hidden" name="_wpnonce" value="<?= $e($nonce) ?>">
            <label>درگاه پرداخت
                <select class="form-select" name="gateway" required>
                    <?php foreach ($options as $id => $label): ?>
                        <option value="<?= $e($id) ?>" data-fee="<?= $e($rates[$id]['fee']) ?>" data-tax="<?= $e($rates[$id]['tax']) ?>"
                            <?php if ($showDiscount): ?>data-discount="<?= $e($rates[$id]['discount']) ?>"<?php endif; ?>
                            <?= (string) $id === $selected ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>درصد کارمزد از فروش
                <input class="form-control" name="fee" inputmode="decimal" dir="ltr" maxlength="8" value="<?= $e($values['fee']) ?>" required>
            </label>
            <label>درصد مالیات از کارمزد
                <input class="form-control" name="tax" inputmode="decimal" dir="ltr" maxlength="8" value="<?= $e($values['tax']) ?>" required>
            </label>
            <?php if ($showDiscount): ?>
                <label>درصد تخفیف مشتری
                    <input class="form-control" name="discount" inputmode="decimal" dir="ltr" maxlength="8"
                        value="<?= $e($values['discount']) ?>" aria-describedby="gateway-discount-help" required>
                </label>
                <p id="gateway-discount-help" class="small text-muted">تخفیف روی مبلغ کالاها اعمال می‌شود. برای غیرفعال‌کردن، صفر وارد کنید.</p>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary">ذخیرهٔ نرخ</button>
        </form>
    </section>
    <section class="surface table-panel" aria-labelledby="saved-gateway-rates">
        <header class="panel-heading"><h2 class="panel-title" id="saved-gateway-rates">نرخ درگاه‌های موجود</h2></header>
        <div class="table-responsive">
            <table class="table dashboard-table">
                <thead><tr><th>درگاه</th><th>درصد کارمزد</th><th>درصد مالیات کارمزد</th><?php if ($showDiscount): ?><th>درصد تخفیف مشتری</th><?php endif; ?></tr></thead>
                <tbody>
                    <?php foreach ($options as $id => $label): ?>
                        <tr><td><?= $e($label) ?></td><td><bdi><?= $e($rates[$id]['fee']) ?>٪</bdi></td><td><bdi><?= $e($rates[$id]['tax']) ?>٪</bdi></td>
                            <?php if ($showDiscount): ?><td><bdi><?= $e($rates[$id]['discount']) ?>٪</bdi></td><?php endif; ?></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
