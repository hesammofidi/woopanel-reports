<?php

declare(strict_types=1);

namespace WooPanel;

use WC_Data_Store;
use WC_Order;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;

final class Sales
{
    private const CASH = 'woopanel_cash';
    private const ADDRESS = ['first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'company' => 'شرکت',
        'country' => 'کشور', 'state' => 'استان', 'city' => 'شهر', 'address_1' => 'آدرس', 'address_2' => 'ادامهٔ آدرس',
        'postcode' => 'کد پستی', 'phone' => 'موبایل', 'email' => 'ایمیل'];

    public static function lookup(string $term): array
    {
        if (mb_strlen($term) < 2) {
            return [];
        }
        $products = WC_Data_Store::load('product')->search_products(mb_substr($term, 0, 100), '', true, false, 20);
        $results = [];
        foreach (array_unique($products) as $id) {
            $product = wc_get_product($id);
            if ($product && self::sellable($product)) {
                $results[] = ['id' => $product->get_id(), 'name' => self::productLabel($product),
                    'price' => html_entity_decode(wp_strip_all_tags(wc_price($product->get_price())), ENT_QUOTES, 'UTF-8')];
            }
        }

        return $results;
    }

    public static function screen(array $input): array
    {
        $payments = self::payments();
        $countries = WC()->countries->get_countries();
        $channel = Access::manager() ? Hub::field($input, 'channel', Orders::STORE) : Access::sellerChannel();
        $channels = [Orders::STORE => Orders::CHANNELS[Orders::STORE], Orders::INSTAGRAM => Orders::CHANNELS[Orders::INSTAGRAM]];
        $items = [];
        foreach (array_slice((array) ($input['items'] ?? []), 0, 40) as $line) {
            if (is_array($line)) {
                $id = (int) Hub::field($line, 'id');
                $product = wc_get_product($id);
                $items[] = ['id' => $id > 0 ? $id : '', 'name' => $product ? self::productLabel($product) : '',
                    'qty' => Hub::field($line, 'qty', '1')];
            }
        }
        $request = Hub::field($input, 'request');
        if (!wp_is_uuid($request)) {
            $request = wp_generate_uuid4();
        }

        return compact('payments', 'countries', 'channel', 'channels', 'items', 'request', 'input') + ['fields' => self::ADDRESS];
    }

    public function create(array $input): int
    {
        if (!Hub::enabled('sales') || !Hub::allowed()) {
            throw new \InvalidArgumentException('ثبت سفارش برای این حساب فعال نیست.');
        }
        $channel = Access::manager() ? Hub::field($input, 'channel') : Access::sellerChannel();
        if (!in_array($channel, [Orders::STORE, Orders::INSTAGRAM], true)) {
            throw new \InvalidArgumentException('کانال فروش حضوری یا اینستاگرام را انتخاب کنید.');
        }
        $seller = get_current_user_id();
        $token = Hub::field($input, 'request');
        if (!wp_is_uuid($token)) {
            throw new \InvalidArgumentException('شناسهٔ فرم معتبر نیست. صفحه را دوباره باز کنید.');
        }
        $request = hash('sha256', $seller . ':' . $token);
        $store = new RequestStore();
        $existing = $store->existing($request);
        if ($existing > 0) {
            return $existing;
        }

        $billing = self::address((array) ($input['billing'] ?? []));
        $shipping = !empty($input['separate_shipping']) ? self::address((array) ($input['shipping'] ?? [])) : $billing;
        if ($channel === Orders::INSTAGRAM
            && ($billing['phone'] === '' || $shipping['first_name'] === '' || $shipping['last_name'] === ''
                || $shipping['country'] === '' || $shipping['city'] === '' || $shipping['address_1'] === '')) {
            throw new \InvalidArgumentException('برای فروش اینستاگرام، موبایل و نام، کشور، شهر و نشانی گیرنده را وارد کنید.');
        }
        $payments = self::payments();
        $payment = Hub::field($input, 'payment');
        if (!isset($payments[$payment])) {
            throw new \InvalidArgumentException('روش پرداخت معتبر انتخاب کنید.');
        }
        $shippingCost = str_replace('٫', '.', \WooPanelInvoices\Text::digits(Hub::field($input, 'shipping_cost', '0')));
        if ($shippingCost === '') {
            $shippingCost = '0';
        }
        if (!preg_match('/^\d{1,12}(?:\.\d{1,4})?$/D', $shippingCost)) {
            throw new \InvalidArgumentException('هزینهٔ ارسال را به‌صورت عدد مثبت یا صفر وارد کنید.');
        }
        $quantities = [];
        $rawItems = (array) ($input['items'] ?? []);
        if ($rawItems === [] || count($rawItems) > 40) {
            throw new \InvalidArgumentException('بین ۱ تا ۴۰ قلم کالا وارد کنید.');
        }
        foreach ($rawItems as $line) {
            if (!is_array($line)) {
                throw new \InvalidArgumentException('یکی از ردیف‌های کالا معتبر نیست.');
            }
            $id = filter_var(Hub::field($line, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $qty = filter_var(\WooPanelInvoices\Text::digits(Hub::field($line, 'qty')), FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 10000]]);
            if (!$id || !$qty) {
                throw new \InvalidArgumentException('کالا را از نتایج جست‌وجو انتخاب کنید و تعداد معتبر وارد کنید.');
            }
            $quantities[$id] = ($quantities[$id] ?? 0) + $qty;
        }
        $order = new WC_Order();
        $order->set_created_via('woopanel');
        $order->set_address($billing, 'billing');
        unset($shipping['email']);
        $order->set_address($shipping, 'shipping');
        $order->set_payment_method($payment);
        $order->set_payment_method_title($payments[$payment]);
        $order->set_customer_note(sanitize_textarea_field(Hub::field($input, 'note')));
        $order->update_meta_data(Orders::CHANNEL, $channel);
        $order->update_meta_data(Orders::OWNER, $seller);
        $order->update_meta_data(Orders::REQUEST, $request);
        $stock = [];
        foreach ($quantities as $id => $qty) {
            $product = wc_get_product($id);
            if (!$product || !self::sellable($product) || !$product->is_in_stock() || $qty > 10000
                || ($product->is_sold_individually() && $qty > 1)) {
                throw new \InvalidArgumentException('یکی از کالاها با این تعداد قابل فروش نیست.');
            }
            $stockId = $product->get_stock_managed_by_id();
            $stock[$stockId] = ($stock[$stockId] ?? 0) + $qty;
            if (!$product->has_enough_stock($stock[$stockId])) {
                throw new \InvalidArgumentException('موجودی یکی از کالاها برای این سفارش کافی نیست.');
            }
            $item = new WC_Order_Item_Product();
            $item->set_product($product);
            $item->set_quantity($qty);
            $lineTotal = wc_get_price_excluding_tax($product, ['qty' => $qty]);
            $item->set_subtotal($lineTotal);
            $item->set_total($lineTotal);
            $order->add_item($item);
        }
        if ((float) $shippingCost > 0) {
            $item = new WC_Order_Item_Shipping();
            $item->set_method_title(sanitize_text_field(Hub::field($input, 'shipping_method')) ?: 'ارسال دستی');
            $item->set_method_id('woopanel_manual');
            $item->set_total($shippingCost);
            $order->add_item($item);
        }
        if (!$store->claim($request)) {
            $existing = $store->existing($request);
            if ($existing > 0) {
                return $existing;
            }
            $recovered = wc_get_orders(Orders::query('', $seller, $request) + ['limit' => 1, 'return' => 'ids']);
            if ($recovered !== []) {
                $id = (int) reset($recovered);
                $store->finish($request, $id);
                return $id;
            }
            throw new \RuntimeException('این سفارش در حال ثبت است. فهرست سفارش‌ها را بررسی کنید.');
        }
        try {
            $order->set_status('processing');
            $order->calculate_totals();
            $id = $order->get_id();
            if (!$id) {
                throw new \RuntimeException('شناسهٔ سفارش ذخیره نشد.');
            }
            $store->finish($request, $id);

            return $id;
        } catch (\Throwable $error) {
            if ($order->get_id() > 0 && wc_get_order($order->get_id())) {
                $store->finish($request, $order->get_id());
                throw new \RuntimeException('سفارش ذخیره شد اما ادامهٔ ثبت خطا داشت. سفارش‌ها را بررسی کنید.', 0, $error);
            }
            $store->release($request);
            throw new \RuntimeException('ثبت سفارش انجام نشد. دوباره تلاش کنید.', 0, $error);
        }
    }

    private static function payments(): array
    {
        $payments = [self::CASH => 'نقدی / ثبت دستی'];
        foreach (WC()->payment_gateways()->payment_gateways() as $gateway) {
            $payments[$gateway->id] = wp_strip_all_tags($gateway->get_title()) ?: $gateway->id;
        }

        return $payments;
    }

    private static function address(array $fields): array
    {
        $values = [];
        foreach (array_keys(self::ADDRESS) as $field) {
            $value = Hub::field($fields, $field);
            $values[$field] = in_array($field, ['address_1', 'address_2'], true)
                ? sanitize_textarea_field(mb_substr($value, 0, 200)) : sanitize_text_field($value);
        }
        if ($values['email'] !== '' && !is_email($values['email'])) {
            throw new \InvalidArgumentException('نشانی ایمیل واردشده معتبر نیست.');
        }
        $values['phone'] = \WooPanelInvoices\Text::digits($values['phone']);
        if ($values['country'] !== '' && !isset(WC()->countries->get_countries()[$values['country']])) {
            throw new \InvalidArgumentException('کشور انتخاب‌شده معتبر نیست.');
        }

        return $values;
    }

    private static function sellable(\WC_Product $product): bool
    {
        return $product->is_type(['simple', 'variation']) && $product->get_status() === 'publish' && $product->get_price() !== '';
    }

    private static function productLabel(\WC_Product $product): string
    {
        $name = $product->get_name();
        $sku = $product->get_sku();

        return $sku !== '' ? "$name ($sku)" : $name;
    }
}
