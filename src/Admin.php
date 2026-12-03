<?php

declare(strict_types=1);

namespace WooPanelReports;

use DateTimeImmutable;
use DateTimeZone;

final readonly class Admin
{
    public const ACTION = 'woopanel_reports';

    public function __construct(private string $root, private string $assets)
    {
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_post_' . self::ACTION, [$this, 'screen']);
        add_action('admin_post_nopriv_' . self::ACTION, [$this, 'screen']);
    }

    public function menu(): void
    {
        if ($this->allowed()) {
            add_menu_page('گزارش‌های WooPanel', 'گزارش‌های WooPanel', 'manage_options',
                'woopanel-reports', [$this, 'frame'], 'dashicons-chart-area', 56);
        }
    }

    public function frame(): void
    {
        $this->authorize();
        $src = add_query_arg('action', self::ACTION, admin_url('admin-post.php'));
        echo '<iframe src="' . esc_url($src) . '" title="گزارش‌های WooPanel" style="display:block;width:100%;height:calc(100vh - 65px);border:0"></iframe>';
    }

    public function screen(): void
    {
        $this->authorize();
        if (!function_exists('wc_get_orders') || !extension_loaded('intl') || !extension_loaded('bcmath')) {
            wp_die('برای اجرای گزارش‌های WooPanel، ووکامرس و افزونه‌های PHP با نام Intl و BCMath را فعال کنید.', '', ['response' => 503]);
        }
        nocache_headers();
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' https:; frame-ancestors 'self'; base-uri 'none'; form-action 'self'");
        header('Content-Type: text/html; charset=utf-8');

        $route = self::field('view') === 'products' ? 'products' : 'sales';
        $zone = new DateTimeZone('Asia/Tehran');
        $now = new DateTimeImmutable('today', $zone);
        $utc = new DateTimeZone('UTC');
        $startOfDay = Text::date($now->setTimezone($utc)->format('Y-m-d H:i:s'), $zone);
        $today = substr($startOfDay, 0, 10);
        $from = self::field('from', $route === 'products' ? substr($today, 0, 8) . '01 00:00' : $startOfDay);
        $to = self::field('to', $today . ' 23:59');
        $sort = self::field('sort', 'quantity');
        $woo = new WooRepository();
        $statuses = apply_filters('woopanel_reports_statuses', ['wc-processing']);
        $currency = html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8');
        $title = $route === 'sales' ? 'گزارش فروش' : 'فروش محصولات';
        $options = $route === 'sales' ? $woo->paymentOptions() : $woo->productOptions();
        $values = isset($_GET['filter']) && is_array($_GET['filter']) ? wp_unslash($_GET['filter']) : [];
        $selected = array_values(array_filter(array_slice($values, 0, 100), static fn(mixed $value): bool =>
            is_string($value) && strlen($value) <= 120 && ($route === 'sales' || array_key_exists($value, $options))));
        $result = null;
        $dateError = '';
        try {
            $start = Text::parseDate($from, $zone);
            $end = Text::parseDate($to, $zone);
            if ($start >= $end) {
                throw new \InvalidArgumentException('تاریخ و ساعت پایان باید بعد از شروع باشد.');
            }
        } catch (\InvalidArgumentException $error) {
            status_header(422);
            $dateError = $error->getMessage();
        }
        if ($dateError === '') {
            $reports = new Reports($woo, $statuses);
            $start = $start->format('Y-m-d H:i:s');
            $end = $end->modify('+1 minute')->format('Y-m-d H:i:s');
            $result = $route === 'sales' ? $reports->sales($start, $end, $selected)
                : $reports->products($start, $end, array_map('intval', $selected), $sort);
            if ($route === 'sales') {
                $options = $result['methods'] + $options;
            }
        }
        if ($route === 'sales') {
            foreach ($selected as $method) {
                $options[$method] ??= $method;
            }
        }

        $view = new View($this->root, $this->assets . 'assets/');
        echo $view->render('report', compact('route', 'title', 'zone', 'today', 'from', 'to', 'sort',
            'statuses', 'currency', 'options', 'selected', 'result', 'dateError'));
        exit;
    }

    private function allowed(): bool
    {
        return is_user_logged_in() && current_user_can('manage_options')
            && (in_array('administrator', wp_get_current_user()->roles, true) || (is_multisite() && is_super_admin()));
    }

    private function authorize(): void
    {
        if (!$this->allowed()) {
            wp_die('این بخش فقط برای مدیران وردپرس در دسترس است.', '', ['response' => 403]);
        }
    }

    private static function field(string $key, string $default = ''): string
    {
        return is_string($_GET[$key] ?? null) ? wp_unslash($_GET[$key]) : $default;
    }
}
