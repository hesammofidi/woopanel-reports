<?php defined('ABSPATH') || exit; ?>
<div class="hub-grid">
    <?php foreach ($fields as $field => $label): ?>
        <?php
        if ($type === 'shipping' && $field === 'email') { continue; }
        $data = is_array($input[$type] ?? null) ? $input[$type] : [];
        $value = \WooPanel\Hub::field($data, $field, $field === 'country' ? 'IR' : '');
        ?>
        <label<?= in_array($field, ['address_1', 'address_2'], true) ? ' class="hub-address"' : '' ?>><?= $e($label) ?>
        <?php if ($field === 'country'): ?>
            <select class="form-select" name="<?= $e($type) ?>[country]">
                <option value="">انتخاب کشور</option>
                <?php foreach ($countries as $code => $country): ?><option value="<?= $e($code) ?>" <?= $value === $code ? 'selected' : '' ?>><?= $e($country) ?></option><?php endforeach; ?>
            </select>
        <?php elseif (in_array($field, ['address_1', 'address_2'], true)): ?>
            <textarea class="form-control" rows="<?= $field === 'address_1' ? 3 : 2 ?>"
                name="<?= $e($type) ?>[<?= $e($field) ?>]" maxlength="200"><?= $e($value) ?></textarea>
        <?php else: ?>
            <input class="form-control" type="<?= $field === 'email' ? 'email' : ($field === 'phone' ? 'tel' : 'text') ?>"
                name="<?= $e($type) ?>[<?= $e($field) ?>]" value="<?= $e($value) ?>" maxlength="200">
        <?php endif; ?>
        </label>
    <?php endforeach; ?>
</div>
