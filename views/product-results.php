<?php defined('ABSPATH') || exit; ?>
<?php use WooPanelReports\Text; ?>
<?php
$quantities = [];
if ($sort === 'product') {
    foreach ($result as $row) {
        $quantities[$row['product']] = ($quantities[$row['product']] ?? 0) + $row['qty'];
    }
}
?>
<section class="surface table-panel" aria-labelledby="products-title">
    <header class="panel-heading result-heading">
        <h2 class="panel-title" id="products-title">جزئیات فروش محصولات</h2>
        <span class="result-count"><?= $e($money(array_sum(array_column($result, 'qty')))) ?> قلم فروخته‌شده</span>
    </header>
<div class="table-responsive">
    <table class="table dashboard-table align-middle">
        <thead><tr><th>محصول</th><th>رنگ / سایز</th><th>تعداد فروش</th><th>آخرین فروش</th></tr></thead>
        <tbody>
        <?php $group = null; foreach ($result as $row): ?>
            <?php if ($sort === 'product' && $group !== $row['product']): ?>
                <?php $group = $row['product']; ?>
                <tr class="product-group">
                    <th colspan="2" scope="rowgroup"><?= $e($row['name']) ?></th>
                    <td class="fw-bold"><?= $e($money($quantities[$group])) ?></td><td></td>
                </tr>
            <?php endif; ?>
            <tr>
                <td><div class="product-cell">
                    <?php if ($row['image'] !== ''): ?>
                        <img class="product-image" src="<?= $e($row['image']) ?>" alt="" width="44" height="44" loading="lazy">
                    <?php else: ?>
                        <span class="product-image product-placeholder" aria-hidden="true"><?= $e(mb_substr($row['name'], 0, 1)) ?></span>
                    <?php endif; ?>
                    <b><?= $e($row['name']) ?></b>
                </div></td>
                <td><?= $e($row['attributes']) ?></td>
                <td><span class="quantity-tag"><?= $e($money($row['qty'])) ?></span></td>
                <td><bdi><?= $e(Text::date($row['date'], $zone)) ?></bdi></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($result === []): ?>
            <tr><td colspan="4" class="empty-state">محصولی مطابق این بازه و فیلترها پیدا نشد.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
</section>
