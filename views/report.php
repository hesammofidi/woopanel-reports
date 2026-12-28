<?php defined('ABSPATH') || exit; ?>
<?php use WooPanelReports\Text; ?>
<header class="page-hero report-hero">
    <div>
        <h1><?= $e($title) ?></h1>
        <p><?= $route === 'sales' ? 'درآمد، کسورات و سهم هر درگاه پرداخت را بررسی کنید.' : 'فروش محصولات و تنوع رنگ و سایز را در بازهٔ انتخابی مقایسه کنید.' ?></p>
    </div>
    <div class="hero-report-status">
        <span>وضعیت سفارش‌های مشمول گزارش</span>
        <strong><?= $e(implode('، ', array_map(
            static fn(string $status): string => Text::STATUSES[$status] ?? $status,
            $statuses,
        ))) ?></strong>
    </div>
</header>
<section class="surface report-filters" aria-labelledby="report-filters-title">
    <h2 class="panel-title" id="report-filters-title">محدودهٔ گزارش</h2>
    <?php if ($dateError !== ''): ?><p class="alert alert-danger" role="alert"><?= $e($dateError) ?></p><?php endif; ?>
    <form method="get" class="filter-panel">
        <input type="hidden" name="action" value="<?= $e(\WooPanelReports\Admin::ACTION) ?>">
        <input type="hidden" name="view" value="<?= $e($route) ?>">
        <?php if ($route === 'products'): ?>
            <label>از سفارش
                <input class="form-control" name="order_from" dir="ltr" inputmode="numeric" maxlength="19" value="<?= $e($orderFrom) ?>">
            </label>
            <label>تا سفارش
                <input class="form-control" name="order_to" dir="ltr" inputmode="numeric" maxlength="19" value="<?= $e($orderTo) ?>">
            </label>
        <?php endif; ?>
        <?= $this->render('date-field', ['name' => 'from', 'label' => 'از تاریخ و ساعت', 'value' => $from, 'today' => $today, 'optional' => $orderFrom !== ''], false) ?>
        <?= $this->render('date-field', ['name' => 'to', 'label' => 'تا تاریخ و ساعت', 'value' => $to, 'today' => $today, 'optional' => $orderFrom !== ''], false) ?>
        <?php if ($channels !== []): ?>
            <label><?= $route === 'products' ? 'کانال فروش' : 'نوع خرید' ?><select class="form-select" name="channel">
                <option value="">همهٔ کانال‌ها</option>
                <?php foreach ($channels as $id => $label): ?>
                    <option value="<?= $e($id) ?>" <?= $id === $channel ? 'selected' : '' ?>><?= $e($label) ?></option>
                <?php endforeach; ?>
            </select></label>
        <?php endif; ?>
        <?php $filterLabel = $route === 'sales' ? 'درگاه پرداخت' : 'محصول'; ?>
        <div class="filter-field">
            <span class="field-label" id="report-filter-label"><?= $e($filterLabel) ?></span>
            <details class="choice-picker" data-choice-picker>
                <summary aria-labelledby="report-filter-label choice-value"><span id="choice-value" data-choice-value><?= $selected === [] ? 'همهٔ گزینه‌ها' : count($selected) . ' انتخاب‌شده' ?></span></summary>
                <div class="choice-popover">
                    <input class="form-control" type="search" data-filter-options placeholder="جست‌وجو در گزینه‌ها" aria-label="جست‌وجو در گزینه‌ها">
                    <div class="choice-list">
                        <?php foreach ($options as $key => $label): ?>
                            <label class="choice-item">
                                <input class="form-check-input" type="checkbox" name="filter[]" value="<?= $e($key) ?>"
                                    <?= in_array((string) $key, $selected, true) ? 'checked' : '' ?>>
                                <span><?= $e($label) ?></span>
                            </label>
                        <?php endforeach; ?>
                        <p class="choice-empty" data-choice-empty <?= $options === [] ? '' : 'hidden' ?>>گزینه‌ای پیدا نشد.</p>
                    </div>
                    <div class="choice-actions">
                        <button class="btn btn-sm btn-link" type="button" data-choice-clear>پاک‌کردن انتخاب</button>
                        <button class="btn btn-sm btn-light" type="button" data-choice-close>بستن</button>
                    </div>
                </div>
            </details>
        </div>
        <?php if ($route === 'products'): ?>
            <label>مرتب‌سازی
                <select class="form-select" name="sort">
                    <?php foreach (['quantity' => 'تعداد فروش', 'product' => 'نوع محصول', 'date' => 'آخرین فروش'] as $key => $label): ?>
                        <option value="<?= $e($key) ?>" <?= $sort === $key ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <button class="btn btn-primary">محاسبهٔ گزارش</button>
    </form>
</section>
<?php if ($result !== null): ?>
    <?= $this->render($route === 'sales' ? 'sales-results' : 'product-results',
        compact('result', 'currency', 'zone', 'sort', 'pagination'), false) ?>
<?php elseif ($dateError === ''): ?>
    <div class="surface empty-state"><h2>گزارش آمادهٔ محاسبه است</h2><p>بازهٔ موردنظر را انتخاب کنید و «محاسبهٔ گزارش» را بزنید.</p></div>
<?php endif; ?>
