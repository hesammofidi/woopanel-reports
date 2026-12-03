<?php defined('ABSPATH') || exit; ?>
<?php
use WooPanelReports\Text;
$metrics = [
    ['جمع فروش', $result['totals']['total'], $currency],
    ['فروش خالص', $result['totals']['net'], $currency],
    ['تعداد سفارش', $result['orders'], 'سفارش'],
    ['تعداد اقلام', $result['quantity'], 'قلم'],
];
$adjustments = ['shipping_total' => 'هزینهٔ ارسال', 'tax' => 'مالیات',
    'discount' => 'تخفیف کوپن', 'sale_discount' => 'تخفیف فروش ویژه'];
?>
<section class="metric-grid" aria-label="خلاصهٔ فروش">
    <?php foreach ($metrics as $index => [$label, $value, $unit]): ?>
        <div class="metric-card surface <?= $index === 0 ? 'metric-primary' : '' ?>">
            <div class="metric-label"><?= $e($label) ?></div>
            <div class="metric-number"><strong><bdi><?= $e($money($value)) ?></bdi></strong><span><?= $e($unit) ?></span></div>
        </div>
    <?php endforeach; ?>
</section>
<div class="report-breakdown">
<section class="surface table-panel" aria-labelledby="gateways-title">
    <header class="panel-heading"><h2 class="panel-title" id="gateways-title">فروش به تفکیک درگاه</h2></header>
    <div class="table-responsive">
    <table class="table dashboard-table">
        <thead><tr><th>درگاه</th><th>تعداد سفارش</th><th>جمع فروش</th><th>سهم از فروش</th></tr></thead>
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
            </tr>
        <?php endforeach; ?>
        <?php if ($result['gateways'] === []): ?>
            <tr><td colspan="4" class="empty-state">فروشی در این بازه ثبت نشده است.</td></tr>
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
