<?php

declare(strict_types=1);

namespace WooPanel;

use Automattic\WooCommerce\Utilities\OrderUtil;
use WC_Order;

final class Orders
{
    public const SITE = 'site';
    public const STORE = 'store';
    public const INSTAGRAM = 'instagram';
    public const CHANNEL = '_woopanel_purchase_channel';
    public const OWNER = '_woopanel_seller_id';
    public const REQUEST = '_woopanel_request_id';
    public const CHANNELS = [self::SITE => 'سایت', self::STORE => 'حضوری', self::INSTAGRAM => 'اینستاگرام'];

    public static function register(): void
    {
        add_action('woocommerce_admin_order_data_after_order_details', static function (WC_Order $order): void {
            $channel = self::channel($order);
            $ownerId = (int) $order->get_meta(self::OWNER, true, 'edit');
            $owner = $ownerId > 0 ? get_userdata($ownerId) : false;
            echo '<p><strong>نوع خرید:</strong> ' . esc_html(self::CHANNELS[$channel]) . '</p>';
            if ($ownerId > 0) {
                echo '<p><strong>ثبت‌کننده:</strong> ' . esc_html($owner ? $owner->display_name : '#' . $ownerId) . '</p>';
            }
        });
        if (class_exists(OrderUtil::class) && OrderUtil::custom_orders_table_usage_is_enabled()) {
            add_filter('woocommerce_order_query_args', static fn(array $args): array => self::applyQuery($args, $args));
        } else {
            add_filter('woocommerce_order_data_store_cpt_get_orders_query', self::applyQuery(...), 10, 2);
        }
    }

    public static function query(string $channel = '', int $owner = 0, string $request = '', bool $attributed = false): array
    {
        return array_filter(['woopanel_channel' => $channel, 'woopanel_owner' => $owner, 'woopanel_request' => $request,
            'woopanel_attributed' => $attributed]);
    }

    public static function applyQuery(array $query, array $source): array
    {
        $filters = [];
        $channel = $source['woopanel_channel'] ?? '';
        if ($channel === self::SITE) {
            $filters[] = ['relation' => 'OR', ['key' => self::CHANNEL, 'compare' => 'NOT EXISTS'],
                ['key' => self::CHANNEL, 'value' => [self::STORE, self::INSTAGRAM], 'compare' => 'NOT IN']];
        } elseif (in_array($channel, [self::STORE, self::INSTAGRAM], true)) {
            $filters[] = ['key' => self::CHANNEL, 'value' => $channel];
        }
        if (!empty($source['woopanel_owner'])) {
            $filters[] = ['key' => self::OWNER, 'value' => (int) $source['woopanel_owner'], 'type' => 'UNSIGNED'];
        } elseif (!empty($source['woopanel_attributed'])) {
            $filters[] = ['key' => self::OWNER, 'value' => 0, 'compare' => '>', 'type' => 'UNSIGNED'];
        }
        if (!empty($source['woopanel_request'])) {
            $filters[] = ['key' => self::REQUEST, 'value' => (string) $source['woopanel_request']];
        }
        if ($filters !== []) {
            $existing = $query['meta_query'] ?? [];
            $query['meta_query'] = ['relation' => 'AND', ...($existing === [] ? [] : [$existing]), ...$filters];
        }
        unset($query['woopanel_channel'], $query['woopanel_owner'], $query['woopanel_request'], $query['woopanel_attributed']);

        return $query;
    }

    public static function channel(WC_Order $order): string
    {
        $channel = $order->get_meta(self::CHANNEL, true, 'edit');

        return isset(self::CHANNELS[$channel]) ? $channel : self::SITE;
    }
}
