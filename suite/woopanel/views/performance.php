<?php defined('ABSPATH') || exit; ?>
<?php
$price = static fn(string $value, string $currency): string => wp_kses_post(wc_price($value, ['currency' => $currency]));
$currentFilters = array_filter(['channel' => $channel, 'owner' => $seller ? 0 : $owner]);
$range = ['period' => 'range', 'from' => $from, 'to' => $to];
$reportRange = ['from' => $from . ' 00:00', 'to' => $to . ' 23:59', 'channel' => $channel];
$canOpenReports = !$seller && \WooPanel\Hub::enabled('reports');
$performanceUrl = add_query_arg($range + array_filter(['channel' => $channel === \WooPanel\Orders::SITE ? '' : $channel]),
    \WooPanel\Hub::url('performance'));
$best = $overview ? array_slice($products, 0, 5) : $products;
foreach ($best as &$product) {
    $current = $product['id'] > 0 ? wc_get_product($product['id']) : false;
    if ($current) {
        $product['name'] = $current->get_name();
    }
}
unset($product);
?>
<form class="filter-panel surface hub-performance-filters" method="get" action="<?= esc_url(admin_url('admin-post.php')) ?>">
    <input type="hidden" name="action" value="woopanel">
    <input type="hidden" name="view" value="<?= $e($screen) ?>">
    <input type="hidden" name="period" value="range">
    <?php foreach (['from' => 'از تاریخ', 'to' => 'تا تاریخ'] as $name => $label): ?>
        <?= $this->render('date-field', ['name' => $name, 'label' => $label,
            'value' => $name === 'from' ? $from : $to, 'today' => $today, 'dateOnly' => true], false) ?>
    <?php endforeach; ?>
    <?php if (!$seller): ?>
        <label>نوع خرید<select class="form-select" name="channel">
            <option value="">همهٔ کانال‌ها</option>
            <?php foreach ($channelOptions as $id => $label): ?>
                <option value="<?= $e($id) ?>" <?= selected($channel, $id, false) ?>><?= $e($label) ?></option>
            <?php endforeach; ?>
        </select></label>
        <?php if (!$overview): ?>
            <label>ثبت‌کننده<select class="form-select" name="owner">
                <option value="0">همهٔ ثبت‌کننده‌ها</option>
                <?php foreach ($owners as $id => $label): ?>
                    <option value="<?= (int) $id ?>" <?= selected($owner, $id, false) ?>><?= $e($label) ?></option>
                <?php endforeach; ?>
            </select></label>
        <?php endif; ?>
    <?php endif; ?>
    <div class="hub-period-buttons">
        <button class="btn btn-primary">اعمال بازه</button>
        <a class="btn btn-light" href="<?= esc_url(add_query_arg($currentFilters + ['period' => 'day'], \WooPanel\Hub::url($screen))) ?>">امروز</a>
        <a class="btn btn-light" href="<?= esc_url(add_query_arg($currentFilters, \WooPanel\Hub::url($screen))) ?>">این ماه</a>
    </div>
</form>
<?php if ($error !== '') { return; } ?>
<p class="hub-stat-note">آمار بر پایهٔ سفارش‌های پرداخت‌شده است. مبلغ فروش پس از کسر بازپرداخت‌ها محاسبه می‌شود.</p>
<div class="hub-kpis">
    <section class="surface hub-kpi">
        <h2><?= $seller ? 'فروش من' : 'مبلغ فروش' ?></h2>
        <?php foreach ($totals as $currency => $row): ?><strong><?= $price($row['amount'], $currency) ?></strong><?php endforeach; ?>
        <?php if ($totals === []): ?><strong>—</strong><?php endif; ?>
        <?php if ($overview && ($seller || $canOpenReports)): ?>
            <a class="hub-more" href="<?= esc_url($seller ? $performanceUrl
                : add_query_arg($reportRange, \WooPanel\Hub::url('sales', 'woopanel_reports'))) ?>"
                aria-label="نمایش بیشتر گزارش فروش">نمایش بیشتر</a>
        <?php endif; ?>
    </section>
    <section class="surface hub-kpi"><h2>سفارش‌های پرداخت‌شده</h2><strong><?= $e($money($count)) ?></strong></section>
    <section class="surface hub-kpi"><h2>تعداد اقلام فروخته‌شده</h2><strong><?= $e($money($units)) ?></strong></section>
    <section class="surface hub-kpi">
        <h2>میانگین مبلغ سفارش</h2>
        <?php foreach ($totals as $currency => $row): ?>
            <strong><?= $price(bcdiv($row['amount'], (string) $row['count'], 4), $currency) ?></strong>
        <?php endforeach; ?>
        <?php if ($totals === []): ?><strong>—</strong><?php endif; ?>
    </section>
</div>
<section class="surface hub-analytics-panel" id="performance-products">
    <div class="hub-analytics-heading">
        <h2>پرفروش‌ترین محصولات</h2>
        <?php if ($overview && ($seller || $canOpenReports)): ?>
            <a href="<?= esc_url($seller ? $performanceUrl . '#performance-products'
                : add_query_arg($reportRange, \WooPanel\Hub::url('products', 'woopanel_reports'))) ?>"
                aria-label="نمایش بیشتر فروش محصولات">نمایش بیشتر</a>
        <?php endif; ?>
    </div>
    <?php if ($best === []): ?><p class="empty-state">در این بازه محصولی فروخته نشده است.</p><?php endif; ?>
    <?php $maximum = $best === [] ? 1 : reset($best)['quantity']; ?>
    <ul class="hub-product-ranking">
        <?php foreach ($best as $product): ?>
            <li><div><span><?= $e($product['name']) ?></span><b><?= $e($money($product['quantity'])) ?> عدد</b></div>
                <meter min="0" max="<?= (int) $maximum ?>" value="<?= (int) $product['quantity'] ?>"
                    aria-label="<?= $e('تعداد فروش ' . $product['name']) ?>"></meter></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php if (!$seller && $owner === 0): ?>
    <section class="surface hub-analytics-panel">
        <div class="hub-analytics-heading">
            <h2>رتبه‌بندی ثبت‌کننده‌ها</h2>
            <?php if ($overview && \WooPanel\Hub::performanceAllowed()): ?>
                <a href="<?= esc_url($performanceUrl) ?>" aria-label="نمایش بیشتر عملکرد فروشندگان">نمایش بیشتر</a>
            <?php endif; ?>
        </div>
        <?php if ($ranking === []): ?><p class="empty-state">در این بازه سفارشی با ثبت‌کننده پیدا نشد.</p><?php endif; ?>
        <?php foreach ($ranking as $currency => $group): ?>
            <div class="table-responsive"><table class="table align-middle hub-stat-table">
                <thead><tr><th scope="col">رتبه</th><th scope="col">ثبت‌کننده</th><th scope="col">فروش</th><th scope="col">سفارش</th><th scope="col">اقلام</th></tr></thead>
                <tbody>
                <?php $position = 0; foreach (($overview ? array_slice($group, 0, 10) : $group) as $row): ?>
                    <tr><td><?= ++$position ?></td><td>
                        <?php if (\WooPanel\Hub::performanceAllowed()): ?>
                            <a href="<?= esc_url(add_query_arg(['owner' => $row['id'], 'channel' => $channel] + $range, \WooPanel\Hub::url('performance'))) ?>">
                                <?= $e(\WooPanel\Performance::ownerName($row['id'])) ?>
                            </a>
                        <?php else: ?><?= $e(\WooPanel\Performance::ownerName($row['id'])) ?><?php endif; ?>
                    </td><td><?= $price($row['amount'], $currency) ?></td><td><?= $e($money($row['count'])) ?></td><td><?= $e($money($row['quantity'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<?php if (!$overview): ?>
    <section class="surface hub-analytics-panel">
        <h2>فروش روزانه</h2>
        <?php if ($daily === []): ?><p class="empty-state">در این بازه فروشی ثبت نشده است.</p><?php else: ?>
            <div class="table-responsive"><table class="table align-middle hub-stat-table">
                <thead><tr><th scope="col">روز</th><th scope="col">فروش</th><th scope="col">سفارش</th><th scope="col">اقلام</th></tr></thead>
                <tbody>
                    <?php foreach ($daily as $day => $currencies): foreach ($currencies as $currency => $row): ?>
                        <tr><td><bdi><?= $e($day) ?></bdi></td><td><?= $price($row['amount'], $currency) ?></td>
                            <td><?= $e($money($row['count'])) ?></td><td><?= $e($money($row['quantity'])) ?></td></tr>
                    <?php endforeach; endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>
<?php endif; ?>
