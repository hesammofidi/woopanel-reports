<?php defined('ABSPATH') || exit; ?>
<?php
use WooPanelReports\Text;
$metrics = [
    ['جمع فروش', $result['totals']['total'], $currency],
    ['فروش خالص پس از کارمزد', $result['totals']['net_after_fees'], $currency],
    ['تعداد سفارش', $result['orders'], 'سفارش'],
    ['تعداد اقلام', $result['quantity'], 'قلم'],
];
$adjustments = ['shipping_total' => 'هزینهٔ ارسال', 'tax' => 'مالیات فروش',
    'net' => 'فروش خالص پیش از کارمزد', 'gateway_fees' => 'جمع کارمزد درگاه‌ها', 'gateway_fee_tax' => 'جمع مالیات کارمزد',
    'discount' => 'تخفیف کوپن', 'sale_discount' => 'تخفیف فروش ویژه'];
?>
<section class="metric-grid" aria-label="خلاصهٔ فروش">
    <?php foreach ($metrics as $index => [$label, $value, $unit]): ?>
        <div class="metric-card surface <?= $index === 0 ? 'metric-primary' : '' ?>">
            <div class="metric-label"><?= $e($label) ?></div>
            <div class="metric-number"><strong><bdi><?= $e($money($value)) ?></bdi></strong><span><?= $e($unit) ?></span></div>
            <?php if ($index === 1): ?><small class="cell-subtitle"><bdi><?= $e($result['totals']['net_percent']) ?>٪ از جمع فروش</bdi></small><?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>
<div class="report-breakdown">
<section class="surface table-panel gateway-results" aria-labelledby="gateways-title">
    <header class="panel-heading result-heading">
        <h2 class="panel-title" id="gateways-title">فروش به تفکیک درگاه</h2>
        <a class="btn btn-sm btn-light" href="<?= $e($url(['view' => 'fees'])) ?>">تنظیم کارمزدها</a>
    </header>
    <div class="table-responsive">
    <table class="table dashboard-table">
        <thead><tr><th>درگاه</th><th>تعداد سفارش</th><th>جمع فروش</th><th>سهم از فروش</th><th>کارمزد</th><th>مالیات کارمزد</th><th>خالص درگاه</th></tr></thead>
        <tbody>
        <?php foreach ($result['gateways'] as $gateway): ?>
            <?php $gross = $result['totals']['total'];
            $share = bccomp($gross, '0', 8) === 0 ? '0.0' : Text::round(bcdiv(bcmul($gateway['total'], '100', 8), $gross, 4), 1); ?>
            <tr>
                <td class="fw-bold"><?= $e($gateway['title']) ?></td>
                <td><?= $e($money($gateway['count'])) ?></td>
                <td class="amount text-nowrap"><?= $e($money($gateway['total'])) ?> <small><?= $e($currency) ?></small></td>
                <td><div class="share-cell">
                    <meter min="0" max="100" value="<?= $e(max(0, min(100, (float) $share))) ?>" aria-label="سهم <?= $e($gateway['title']) ?>"></meter>
                    <bdi><?= $e($share) ?>٪</bdi>
                </div></td>
                <td class="text-nowrap"><bdi><?= $e($money($gateway['fee'])) ?></bdi>
                    <small class="cell-subtitle"><bdi><?= $e($gateway['fee_rate']) ?>٪</bdi></small></td>
                <td class="text-nowrap"><bdi><?= $e($money($gateway['fee_tax'])) ?></bdi>
                    <small class="cell-subtitle"><bdi><?= $e($gateway['fee_tax_rate']) ?>٪ از کارمزد</bdi></small></td>
                <td class="amount text-nowrap"><bdi><?= $e($money($gateway['net_after_fees'])) ?></bdi>
                    <small class="cell-subtitle"><bdi><?= $e($gateway['net_percent']) ?>٪ از فروش درگاه</bdi></small></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($result['gateways'] === []): ?>
            <tr><td colspan="7" class="empty-state">فروشی در این بازه ثبت نشده است.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</section>
<section class="surface adjustment-panel" aria-labelledby="adjustments-title">
    <h2 class="panel-title" id="adjustments-title">هزینه‌ها و تخفیف‌ها</h2>
    <dl>
        <?php foreach ($adjustments as $key => $label): ?>
            <div><dt><?= $e($label) ?></dt><dd><bdi><?= $e($money($result['totals'][$key])) ?></bdi> <small><?= $e($currency) ?></small></dd></div>
        <?php endforeach; ?>
    </dl>
</section>
</div>
