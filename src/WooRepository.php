<?php

declare(strict_types=1);

namespace WooPanelReports;

use DateTimeImmutable;
use DateTimeZone;
use WC_Order;
use WC_Order_Item_Product;

final class WooRepository
{
    public function __construct(private readonly string $channel = '')
    {
    }

    public function reportBatches(string $from, string $to, array $statuses, bool $attributes): iterable
    {
        if ($statuses === []) {
            return;
        }
        $utc = new DateTimeZone('UTC');
        $start = (new DateTimeImmutable($from, $utc))->getTimestamp();
        $end = (new DateTimeImmutable($to, $utc))->getTimestamp() - 1;
        $page = 1;
        do {
            $filters = $this->channel !== '' && defined('WOOPANEL_BUNDLED_MODULES') ? \WooPanel\Orders::query($this->channel) : [];
            $orders = wc_get_orders([
                'type' => 'shop_order', 'status' => $statuses, 'limit' => 100, 'paged' => $page++,
                'orderby' => 'ID', 'order' => 'ASC', 'date_created' => "$start...$end",
            ] + $filters);
            if ($orders !== []) {
                yield array_map(fn(WC_Order $order): array => $this->mapOrder($order, $attributes), $orders);
            }
        } while (count($orders) === 100);
    }

    public function paymentOptions(): array
    {
        $methods = ['' => 'بدون درگاه (ثبت دستی)'];
        foreach (WC()->payment_gateways()->payment_gateways() as $gateway) {
            $methods[$gateway->id] = $gateway->get_title() ?: $gateway->id;
        }

        return $methods;
    }

    public function productOptions(): array
    {
        $names = [];
        $page = 1;
        do {
            $products = wc_get_products(['status' => ['publish','private','draft','pending'],
                'limit' => 200, 'page' => $page++, 'order' => 'ASC', 'orderby' => 'name']);
            foreach ($products as $product) {
                $names[$product->get_id()] = $product->get_name();
            }
        } while (count($products) === 200);

        return $names;
    }

    public function products(array $ids): array
    {
        $result = [];
        foreach (array_unique(array_filter($ids)) as $id) {
            $product = wc_get_product($id);
            if ($product) {
                $result[$id] = [
                    'title' => $product->get_name('edit'), 'price' => $product->get_regular_price('edit'),
                    'image' => $product->get_image_id(),
                ];
            }
        }

        return $result;
    }

    public function images(array $ids, string $size = 'woocommerce_thumbnail'): array
    {
        $urls = [];
        foreach (array_unique(array_filter($ids)) as $id) {
            $url = wp_get_attachment_image_url($id, $size);
            if ($url) {
                $urls[$id] = esc_url_raw($url, ['http', 'https']);
            }
        }

        return $urls;
    }

    private function mapOrder(WC_Order $order, bool $attributes): array
    {
        $lines = [];
        foreach ($order->get_items() as $item) {
            if ($item instanceof WC_Order_Item_Product) {
                $lines[] = [
                    'name' => $item->get_name('edit'), 'product' => $item->get_product_id('edit'),
                    'variation' => $item->get_variation_id('edit'), 'qty' => (int) $item->get_quantity('edit'),
                    'subtotal' => Text::decimal($item->get_subtotal('edit')),
                    'attributes' => $attributes ? $this->attributes($item) : '',
                ];
            }
        }
        $method = $order->get_payment_method('edit');
        $date = $order->get_date_created('edit');

        return [
            'id' => $order->get_id(), 'date_utc' => $date ? gmdate('Y-m-d H:i:s', $date->getTimestamp()) : '',
            'payment' => $method, 'payment_title' => $order->get_payment_method_title('edit') ?: ($method ?: 'بدون درگاه (ثبت دستی)'),
            'total' => $order->get_total('edit'), 'shipping_total' => $order->get_shipping_total('edit'),
            'tax' => $order->get_total_tax('edit'), 'discount' => $order->get_discount_total('edit'),
            'lines' => $lines,
        ];
    }

    private function attributes(WC_Order_Item_Product $item): string
    {
        $attributes = [];
        foreach ($item->get_formatted_meta_data() as $entry) {
            $key = html_entity_decode(wp_strip_all_tags($entry->display_key), ENT_QUOTES, 'UTF-8');
            $value = html_entity_decode(wp_strip_all_tags($entry->display_value), ENT_QUOTES, 'UTF-8');
            if ($key !== '' && $value !== '') {
                $attributes[] = "$key: $value";
            }
        }

        return implode('، ', $attributes);
    }
}
