<?php

declare(strict_types=1);

namespace WooPanelInvoices;

use WC_Order;
use WC_Order_Item_Product;

final class WooRepository
{
    public function search(string $status, string $search, string $printed, array $printedIds, int $page, int $size, array $filters = []): array
    {
        $statuses = array_keys(wc_get_order_statuses());
        if ($status !== '' && !in_array($status, $statuses, true)) {
            return [[], 0];
        }
        $args = ['type' => 'shop_order', 'status' => $status === '' ? $statuses : [$status],
            'orderby' => 'date', 'order' => 'DESC'] + $filters;
        $term = self::searchText($search);
        $tokens = preg_split('/\s+/u', $term, 20, PREG_SPLIT_NO_EMPTY) ?: [];
        $phone = preg_match('/^\+?[\d\s()\-]+$/D', $term) ? self::phoneDigits($term) : '';
        if ($tokens === [] && ($printed === '' || ($printed === 'no' && $printedIds === []))) {
            $result = wc_get_orders($args + ['limit' => $size, 'paged' => $page, 'paginate' => true]);
            $total = (int) $result->total;
            $visible = count($result->orders);
            $offset = ($page - 1) * $size;
            // Some order filters report the current batch size instead of the full count.
            if ($visible > 0 && $total <= $visible && ($visible === $size || $page > 1)) {
                $total = $offset + $visible;
                if ($visible === $size) {
                    $ids = wc_get_orders($args + ['return' => 'ids', 'limit' => -1]);
                    $total = max($total, count($ids));
                }
            }
            return [array_map($this->mapOrder(...), $result->orders), $total];
        }
        if ($printed === 'yes' && $printedIds === []) {
            return [[], 0];
        }
        $marked = array_fill_keys($printedIds, true);
        $found = [];
        $total = 0;
        $chunk = 1;
        $skip = ($page - 1) * $size;
        do {
            $orders = wc_get_orders($args + ['limit' => 100, 'paged' => $chunk++]);
            foreach ($orders as $order) {
                $id = $order->get_id();
                if ($printed !== '' && isset($marked[$id]) !== ($printed === 'yes')) {
                    continue;
                }
                if (!$this->matches($order, $tokens, $phone)) {
                    continue;
                }
                if ($total >= $skip && count($found) < $size) {
                    $found[] = $this->mapOrder($order);
                }
                $total++;
            }
        } while (count($orders) === 100);

        return [$found, $total];
    }

    public function processingFrom(int $first, string $dateRange = ''): iterable
    {
        $args = ['type' => 'shop_order', 'status' => 'wc-processing', 'return' => 'ids',
            'orderby' => 'ID', 'order' => 'ASC', 'limit' => -1];
        if ($dateRange !== '') {
            $args['date_created'] = $dateRange;
        }
        $ids = wc_get_orders($args);
        $customNumbers = has_filter('woocommerce_order_number');
        foreach ($ids as $id) {
            if (!$customNumbers && (int) $id < $first) {
                continue;
            }
            $order = wc_get_order($id);
            if ($order instanceof WC_Order && $order->has_status('processing')
                && ($first === 0 || (int) Text::digits((string) $order->get_order_number()) >= $first)) {
                yield $this->mapOrder($order);
            }
        }
    }

    public function orders(array $ids): array
    {
        $orders = [];
        foreach ($ids as $id) {
            $order = wc_get_order($id);
            if ($order && $order->get_type() === 'shop_order' && isset(wc_get_order_statuses()['wc-' . $order->get_status()])) {
                $orders[] = $this->mapOrder($order);
            }
        }

        return $orders;
    }

    private function matches(WC_Order $order, array $tokens, string $phone): bool
    {
        if ($tokens === []) {
            return true;
        }
        $phones = array_map(self::phoneDigits(...), [$order->get_billing_phone(), $order->get_shipping_phone()]);
        if ($phone !== '' && array_filter($phones, static fn(string $number): bool => str_contains($number, $phone))) {
            return true;
        }
        $person = self::searchText(implode(' ', [
            $order->get_billing_first_name(), $order->get_billing_last_name(),
            $order->get_shipping_first_name(), $order->get_shipping_last_name(), ...$phones,
        ]));
        $number = self::searchText((string) $order->get_order_number());
        $remaining = [];
        foreach ($tokens as $token) {
            if ($token !== (string) $order->get_id() && $token !== ltrim($number, '#') && !str_contains($person, $token)) {
                $remaining[] = $token;
            }
        }
        if ($remaining === []) {
            return true;
        }

        $names = [];
        foreach ($order->get_items() as $item) {
            if (!$item instanceof WC_Order_Item_Product) {
                continue;
            }
            $names[] = $item->get_name();
            $product = $item->get_product();
            if ($product) {
                $names[] = $product->get_name();
            }
        }
        $products = self::searchText(implode(' ', $names));

        foreach ($remaining as $token) {
            if (!str_contains($products, $token)) {
                return false;
            }
        }

        return true;
    }

    private static function searchText(string $value): string
    {
        return mb_strtolower(strtr(Text::digits(trim($value)), ['ي' => 'ی', 'ك' => 'ک', "\u{200C}" => ' ', '#' => '']));
    }

    private static function phoneDigits(string $value): string
    {
        $digits = preg_replace('/\D/', '', Text::digits($value)) ?? '';

        return preg_replace('/^(?:0098|98|0)(?=9\d{9}$)/D', '', $digits) ?? $digits;
    }

    private function mapOrder(WC_Order $order): array
    {
        $billing = $order->get_address('billing');
        $shipping = $order->get_address('shipping');
        $useShipping = trim((string) ($shipping['first_name'] ?? '')) !== '' || trim((string) ($shipping['address_1'] ?? '')) !== '';
        $recipient = $useShipping ? $shipping : $billing;
        $recipient['state'] = $this->location((string) ($recipient['state'] ?? ''), true);
        $recipient['city'] = $this->location((string) ($recipient['city'] ?? ''), false);
        $phone = $useShipping ? $order->get_shipping_phone() : $order->get_billing_phone();
        $lines = [];
        foreach ($order->get_items() as $item) {
            if (!$item instanceof WC_Order_Item_Product) {
                continue;
            }
            $attributes = [];
            foreach ($item->get_formatted_meta_data() as $entry) {
                $key = html_entity_decode(wp_strip_all_tags($entry->display_key), ENT_QUOTES, 'UTF-8');
                $value = html_entity_decode(wp_strip_all_tags($entry->display_value), ENT_QUOTES, 'UTF-8');
                if ($key !== '' && $value !== '') {
                    $attributes[] = "$key: $value";
                }
            }
            $lines[] = ['name' => $item->get_name(), 'qty' => (int) $item->get_quantity(), 'attributes' => implode('، ', $attributes)];
        }
        $date = $order->get_date_created('edit');
        $method = $order->get_payment_method('edit');

        $channel = defined('WOOPANEL_BUNDLED_MODULES') ? \WooPanel\Orders::channel($order) : '';
        $ownerId = $channel !== '' ? (int) $order->get_meta(\WooPanel\Orders::OWNER, true, 'edit') : 0;
        $owner = $ownerId > 0 ? get_userdata($ownerId) : false;

        return [
            'id' => $order->get_id(), 'number' => $order->get_order_number(), 'recipient' => $recipient,
            'phone' => $phone !== '' ? $phone : $order->get_billing_phone(),
            'email' => $order->get_billing_email(),
            'shipping_cost' => (float) $order->get_shipping_total() + (float) $order->get_shipping_tax(),
            'paid' => $order->is_paid(),
            'status' => 'wc-' . $order->get_status(), 'date_utc' => $date ? gmdate('Y-m-d H:i:s', $date->getTimestamp()) : '',
            'total' => $order->get_total('edit'), 'lines' => $lines, 'note' => $order->get_customer_note('edit'),
            'channel' => $channel, 'owner' => $owner ? $owner->display_name : ($ownerId > 0 ? '#' . $ownerId : ''),
            'methods' => implode('، ', array_unique(array_map(static fn($item): string => $item->get_name(), $order->get_items('shipping')))),
            'payment_title' => $order->get_payment_method_title('edit') ?: ($method ?: 'بدون درگاه (ثبت دستی)'),
        ];
    }

    private function location(string $value, bool $state): string
    {
        if (ctype_digit($value) && (int) $value > 0) {
            $term = get_term((int) $value);
            if ($term instanceof \WP_Term) {
                return $term->name;
            }
        }

        return $state ? Text::state($value) : $value;
    }
}
