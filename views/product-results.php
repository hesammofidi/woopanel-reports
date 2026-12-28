<?php defined('ABSPATH') || exit; ?>
<?php use WooPanelReports\Text; ?>
<?php
['page' => $page, 'pages' => $pages, 'total' => $total, 'offset' => $offset,
    'units' => $units, 'quantities' => $quantities, 'links' => $links] = $pagination;
?>
<section class="surface table-panel" aria-labelledby="products-title">
    <header class="panel-heading result-heading">
        <h2 class="panel-title" id="products-title">جزئیات فروش محصولات</h2>
        <span class="result-count"><?= $e($money($units)) ?> قلم فروخته‌شده</span>
        <?php if ($total > 0): ?>
            <form method="post" action="<?= $e($url($links)) ?>" data-download>
                <input type="hidden" name="_wpnonce" value="<?= $e(wp_create_nonce('woopanel_export_products')) ?>">
                <button class="btn btn-sm btn-primary" name="export_products" value="1">دانلود اکسل گزارش</button>
            </form>
        <?php endif; ?>
    </header>
<div class="table-responsive">
    <table class="table dashboard-table align-middle product-report-table">
        <thead><tr><th>محصول</th><th>رنگ / سایز</th><th>تعداد فروش</th><th>آخرین فروش</th></tr></thead>
        <tbody>
        <?php $group = null; foreach ($result as $row): ?>
            <?php if ($sort === 'product' && $group !== $row['product_group']): ?>
                <?php $group = $row['product_group']; ?>
                <tr class="product-group">
                    <th colspan="2" scope="rowgroup"><?= $e($row['name']) ?></th>
                    <td class="fw-bold"><?= $e($money($quantities[$group])) ?></td><td></td>
                </tr>
            <?php endif; ?>
            <tr>
                <td><div class="product-cell">
                    <?php if ($row['image'] !== ''): ?>
                        <a class="product-image-link" data-product-image href="<?= esc_url($row['large_image'] ?: $row['image']) ?>"
                            aria-label="<?= $e('بزرگ‌نمایی تصویر ' . $row['name']) ?>">
                            <img class="product-image" src="<?= esc_url($row['image']) ?>" alt="" width="44" height="44" loading="lazy">
                        </a>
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
<?php if ($pages > 1): ?>
    <nav class="table-pagination" aria-label="صفحه‌بندی گزارش محصولات">
        <span><?= $e($money($offset + 1)) ?> تا <?= $e($money($offset + count($result))) ?> از <?= $e($money($total)) ?> ردیف</span>
        <div class="page-links">
            <?php if ($page > 1): ?><a href="<?= $e($url($links + ['p' => $page - 1])) ?>">قبلی</a><?php endif; ?>
            <?php $previous = 0; foreach (array_unique([1, ...range(max(1, $page - 2), min($pages, $page + 2)), $pages]) as $number): ?>
                <?php if ($previous && $number > $previous + 1): ?><span aria-hidden="true">…</span><?php endif; ?>
                <?php if ($page === $number): ?><span aria-current="page"><?= $e($money($number)) ?></span>
                <?php else: ?><a href="<?= $e($url($links + ['p' => $number])) ?>"><?= $e($money($number)) ?></a><?php endif; ?>
                <?php $previous = $number; ?>
            <?php endforeach; ?>
            <?php if ($page < $pages): ?><a href="<?= $e($url($links + ['p' => $page + 1])) ?>">بعدی</a><?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
</section>
<dialog class="product-image-dialog" data-product-dialog aria-labelledby="product-image-title">
    <form method="dialog"><button class="btn btn-light" type="submit">بستن</button></form>
    <img alt="">
    <p id="product-image-title"></p>
</dialog>
