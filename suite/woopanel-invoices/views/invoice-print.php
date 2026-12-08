<?php defined('ABSPATH') || exit; ?>
<?php

use WooPanelInvoices\Text;

$address = $order['recipient'];
$fullAddress = implode('، ', array_filter(array_map(
    static fn(string $key): string => trim((string) ($address[$key] ?? '')),
    ['city', 'address_1', 'address_2'],
)));
?>
<table class="print-sheet" dir="rtl" width="100%">
    <tbody>
        <tr><td class="print-brand" colspan="5" align="center">
            <div class="print-brand-title" dir="ltr"><?= $e($invoice['title']) ?></div>
            <div class="print-brand-subtitle" dir="ltr"><?= $e($invoice['subtitle']) ?></div>
        </td></tr>
        <tr>
            <td class="print-sender" colspan="2"><b>نام فرستنده:</b> <?= $e($invoice['sender']) ?></td>
            <td class="print-sender" colspan="2"><b>صندوق پستی:</b> <span dir="ltr"><?= $e($invoice['postbox']) ?></span></td>
            <td></td>
        </tr>
        <tr>
            <td class="print-rule-space" width="17%"></td>
            <td class="print-double-rule" colspan="3"></td>
            <td class="print-rule-space" width="10%"></td>
        </tr>
        <tr>
            <th class="print-detail" width="17%">نام گیرنده:</th>
            <td class="print-detail" width="30%"><?= $e(Text::name($address)) ?></td>
            <th class="print-detail print-paired-label" width="23%">تاریخ سفارش:</th>
            <td class="print-detail print-emphasis" width="20%"><span dir="ltr"><?= $e(Text::date($order['date_utc'], $zone, false)) ?></span></td>
            <td class="print-detail print-shipping" width="10%"><?= $e($order['methods']) ?></td>
        </tr>
        <tr>
            <th class="print-detail">شماره تماس:</th><td class="print-detail"><span dir="ltr"><?= $e($order['phone']) ?></span></td>
            <th class="print-detail print-paired-label">شماره سفارش:</th>
            <td class="print-detail print-emphasis"><span dir="ltr"><?= $e($order['number']) ?></span></td><td></td>
        </tr>
        <tr>
            <th class="print-detail">استان:</th><td class="print-detail"><?= $e($address['state'] ?? '') ?></td>
            <th class="print-detail print-paired-label">کد پستی:</th>
            <td class="print-detail"><span dir="ltr"><?= $e($address['postcode'] ?? '') ?></span></td><td></td>
        </tr>
        <tr><td class="print-address" colspan="5"><?= $e($fullAddress) ?></td></tr>
        <?php foreach ($order['lines'] ?: [null] as $index => $line): ?>
            <tr>
                <th class="print-item-label"><?= $index === 0 ? (!empty($continuation) ? 'ادامهٔ سفارش:' : 'سفارش:') : '' ?></th>
                <td class="print-item" colspan="4"><?= $line ? $e(Text::line($line)) : '' ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (trim((string) $order['note']) !== ''): ?>
            <tr><th class="print-item-label">توضیحات:</th><td class="print-note" colspan="4"><?= $e($order['note']) ?></td></tr>
        <?php endif; ?>
    </tbody>
</table>
