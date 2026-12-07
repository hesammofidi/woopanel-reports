<?php defined('ABSPATH') || exit; ?>
<form class="hub-form" method="post" action="<?= $e(\WooPanel\Hub::url('new')) ?>" data-order-form
    data-lookup="<?= $e(\WooPanel\Hub::url('lookup')) ?>" data-busy>
    <input type="hidden" name="_wpnonce" value="<?= $e($nonce) ?>">
    <input type="hidden" name="request" value="<?= $e($request) ?>">
    <section class="surface hub-panel">
        <h2 class="panel-title">مشخصات فروش</h2>
        <div class="hub-grid">
            <?php if (\WooPanel\Access::manager()): ?>
                <label>نوع خرید<select name="channel" class="form-select">
                    <?php foreach ($channels as $id => $label): ?>
                        <option value="<?= $e($id) ?>" <?= $id === $channel ? 'selected' : '' ?>><?= $e($label) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <?php else: ?>
                <div><span class="field-label">نوع خرید</span><strong><?= $e($channels[$channel] ?? '') ?></strong></div>
            <?php endif; ?>
            <label>روش پرداخت<select name="payment" class="form-select">
                <?php foreach ($payments as $id => $label): ?>
                    <option value="<?= $e($id) ?>" <?= \WooPanel\Hub::field($input, 'payment') === $id ? 'selected' : '' ?>><?= $e($label) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>روش ارسال<input name="shipping_method" class="form-control" value="<?= $e(\WooPanel\Hub::field($input, 'shipping_method')) ?>"></label>
            <label>هزینهٔ ارسال<input name="shipping_cost" inputmode="decimal" dir="ltr" class="form-control"
                value="<?= $e(\WooPanel\Hub::field($input, 'shipping_cost', '0')) ?>"></label>
        </div>
    </section>
    <section class="surface hub-panel">
        <h2 class="panel-title">اقلام سفارش</h2>
        <div data-order-items>
            <?php $entries = $items ?: [['id' => '', 'name' => '', 'qty' => '1']]; foreach ($entries as $index => $item): ?>
                <?php require __DIR__ . '/order-item.php'; ?>
            <?php endforeach; ?>
        </div>
        <template data-order-template>
            <?php $index = 'INDEX'; $item = ['id' => '', 'name' => '', 'qty' => '1']; require __DIR__ . '/order-item.php'; ?>
        </template>
        <button type="button" class="btn btn-light" data-add-item>افزودن قلم</button>
    </section>
    <section class="surface hub-panel">
        <h2 class="panel-title">مشتری و تحویل</h2>
        <p>برای فروش حضوری می‌توانید اطلاعات مشتری و نشانی را خالی بگذارید.</p>
        <?php $type = 'billing'; require __DIR__ . '/order-address.php'; ?>
        <details <?= !empty($input['separate_shipping']) ? 'open' : '' ?>>
            <summary>نشانی ارسال متفاوت</summary>
            <label class="form-check">
                <input name="separate_shipping" class="form-check-input" value="1" type="checkbox" <?= !empty($input['separate_shipping']) ? 'checked' : '' ?>>
                سفارش به نشانی زیر ارسال شود
            </label>
            <?php $type = 'shipping'; require __DIR__ . '/order-address.php'; ?>
        </details>
        <label>یادداشت سفارش<textarea name="note" class="form-control" rows="3"><?= $e(\WooPanel\Hub::field($input, 'note')) ?></textarea></label>
    </section>
    <div><button class="btn btn-primary" type="submit">ثبت سفارش</button></div>
</form>
