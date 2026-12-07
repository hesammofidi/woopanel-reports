<?php defined('ABSPATH') || exit; ?>
<div class="hub-order-line" data-order-line>
    <div class="hub-item-picker">
        <label>جست‌وجوی کالا
            <input class="form-control" type="search" data-product-search value="<?= $e($item['name']) ?>" autocomplete="off" placeholder="نام یا کد کالا" required>
        </label>
        <input type="hidden" name="items[<?= $e($index) ?>][id]" data-product-id value="<?= $e($item['id']) ?>">
        <div class="hub-item-results" data-product-results hidden></div>
    </div>
    <label>تعداد<input class="form-control" name="items[<?= $e($index) ?>][qty]" type="number" min="1" max="10000" value="<?= $e($item['qty']) ?>" required></label>
    <button class="btn btn-light" type="button" data-remove-item>حذف</button>
</div>
