<?php

declare(strict_types=1);

namespace WooPanelInvoices;

final class Workspace
{
    public const VERSION = '1.4.0';

    public static function url(string $action, array $query = []): string
    {
        return (defined('WOOPANEL_BUNDLED_MODULES') ? \WooPanel\Routes::panel() : admin_url('admin-post.php')) . '?'
            . http_build_query(['action' => $action] + $query, '', '&', PHP_QUERY_RFC3986);
    }

    public static function navigation(): array
    {
        if (defined('WOOPANEL_BUNDLED_MODULES')) {
            return \WooPanel\Hub::navigation();
        }
        $items = [];
        if (has_action('admin_post_woopanel_invoices')) {
            $items['orders'] = ['سفارش‌ها', self::url('woopanel_invoices', ['view' => 'orders'])];
        }
        if (has_action('admin_post_woopanel_reports')) {
            $items['sales'] = ['گزارش فروش', self::url('woopanel_reports', ['view' => 'sales'])];
            $items['products'] = ['فروش محصولات', self::url('woopanel_reports', ['view' => 'products'])];
            if (has_action('woopanel_reports_gateway_fees')) {
                $items['fees'] = ['کارمزد درگاه‌ها', self::url('woopanel_reports', ['view' => 'fees'])];
            }
        }

        return $items;
    }

    public static function prepareToolbar(): void
    {
        global $wp_admin_bar;
        if (!get_current_screen()) {
            set_current_screen('woopanel');
        }
        if (!$wp_admin_bar instanceof \WP_Admin_Bar) {
            require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
            $wp_admin_bar = new \WP_Admin_Bar();
            $wp_admin_bar->initialize();
            $wp_admin_bar->add_menus();
        }
    }
}
