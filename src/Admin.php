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

    public function register(bool $standalone = true): void
    {
        if ($standalone) {
            add_action('admin_menu', [$this, 'menu']);
            add_action('admin_enqueue_scripts', [$this, 'enqueueMenuScript']);
        }
        add_action('admin_post_' . self::ACTION, [$this, 'screen']);
        add_action('admin_post_nopriv_' . self::ACTION, [$this, 'screen']);
        add_action('woopanel_reports_gateway_fees', [$this, 'fees']);
    }

    public function menu(): void
    {
        if (Access::allowed()) {
            $hook = add_menu_page('گزارش‌های WooPanel', 'گزارش‌های WooPanel', 'read',
                'woopanel-reports', [$this, 'openWorkspace'], 'dashicons-chart-area', 56);
            if ($hook !== false) {
                add_action('load-' . $hook, [$this, 'openWorkspace']);
            }
        }
    }

    public function enqueueMenuScript(): void
    {
        if (Access::allowed()) {
            wp_enqueue_script('woopanel-reports-admin-menu', $this->assets . 'assets/admin-menu.js', [], Workspace::VERSION, true);
        }
    }

    public function openWorkspace(): void
    {
        Access::authorize(Workspace::url(self::ACTION));
        wp_safe_redirect(Workspace::url(self::ACTION));
        exit;
    }

    public function screen(): void
    {
        $query = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? wp_unslash($_GET) : [];
        if (defined('WOOPANEL_BUNDLED_MODULES')) {
            \WooPanel\Access::authorize(Workspace::url(self::ACTION, $query), \WooPanel\Access::manager());
        } else {
            Access::authorize(Workspace::url(self::ACTION, $query));
        }
        if (!function_exists('wc_get_orders') || !extension_loaded('intl') || !extension_loaded('bcmath')) {
            wp_die('برای اجرای گزارش‌های WooPanel، ووکامرس و افزونه‌های PHP با نام Intl و BCMath را فعال کنید.', '', ['response' => 503]);
        }
        nocache_headers();
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
        header('Content-Type: text/html; charset=utf-8');

        if (self::field('view') === 'fees') {
            do_action('woopanel_reports_gateway_fees');
            exit;
        }

        $route = self::field('view') === 'products' ? 'products' : 'sales';
        $zone = new DateTimeZone('Asia/Tehran');
        $now = new DateTimeImmutable('today', $zone);
        $utc = new DateTimeZone('UTC');
        $startOfDay = Text::date($now->setTimezone($utc)->format('Y-m-d H:i:s'), $zone);
        $today = substr($startOfDay, 0, 10);
        $from = self::field('from', $route === 'products' ? substr($today, 0, 8) . '01 00:00' : $startOfDay);
        $to = self::field('to', $today . ' 23:59');
        $orderFrom = $route === 'products' ? trim(Text::digits(self::field('order_from'))) : '';
        $orderTo = $route === 'products' ? trim(Text::digits(self::field('order_to'))) : '';
        if ($orderTo !== '' && $orderFrom === '') {
            $from = self::field('from');
            $to = self::field('to');
        }
        $export = $route === 'products' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['export_products']);
        if ($export) {
            check_admin_referer('woopanel_export_products');
        }
        $sort = self::field('sort', 'quantity');
        $channels = defined('WOOPANEL_BUNDLED_MODULES') ? \WooPanel\Orders::CHANNELS : [];
        $channel = self::field('channel');
        $channel = isset($channels[$channel]) ? $channel : '';
        $woo = new WooRepository($channel);
        $statuses = apply_filters('woopanel_reports_statuses', ['wc-processing']);
        $currency = html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8');
        $title = $route === 'sales' ? 'گزارش فروش' : 'فروش محصولات';
        $options = $route === 'sales' ? $woo->paymentOptions() : $woo->productOptions();
        $values = isset($_GET['filter']) && is_array($_GET['filter']) ? wp_unslash($_GET['filter']) : [];
        $selected = array_values(array_filter(array_slice($values, 0, 100), static fn(mixed $value): bool =>
            is_string($value) && strlen($value) <= 120
                && ($route === 'sales' || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false)));
        $result = null;
        $pagination = [];
        $dateError = '';
        try {
            foreach ([$orderFrom, $orderTo] as $number) {
                if ($number !== '' && (!ctype_digit($number) || (int) $number <= 0
                    || (string) (int) $number !== ltrim($number, '0'))) {
                    throw new \InvalidArgumentException('شمارهٔ سفارش باید یک عدد صحیح مثبت باشد.');
                }
            }
            if ($orderFrom !== '' && $orderTo !== '' && (int) $orderFrom > (int) $orderTo) {
                throw new \InvalidArgumentException('شمارهٔ «از سفارش» نباید بیشتر از «تا سفارش» باشد.');
            }
            $start = $end = '';
            if ($orderFrom === '') {
                if (trim($from) === '' || trim($to) === '') {
                    throw new \InvalidArgumentException('بدون «از سفارش»، هر دو تاریخ شروع و پایان الزامی هستند.');
                }
                $first = Text::parseDate($from, $zone);
                $last = Text::parseDate($to, $zone);
                if ($first >= $last) {
                    throw new \InvalidArgumentException('تاریخ و ساعت پایان باید بعد از شروع باشد.');
                }
                $start = $first->format('Y-m-d H:i:s');
                $end = $last->modify('+1 minute')->format('Y-m-d H:i:s');
            }
        } catch (\InvalidArgumentException $error) {
            status_header(422);
            $dateError = $error->getMessage();
        }
        if ($dateError === '') {
            $reports = new Reports($woo, $statuses);
            if ($route === 'sales') {
                $result = $reports->sales($start, $end, $selected);
                $options = $result['methods'] + $options;
            } else {
                $products = $reports->products($start, $end, array_map('intval', $selected), $sort, (int) $orderFrom, (int) $orderTo);
                $rows = $products['rows'];
                if ($export) {
                    ProductWorkbook::download($rows, $zone, $sort === 'product' ? $products['totals'] : []);
                }
                $size = 25;
                $total = count($rows);
                $pages = max(1, (int) ceil($total / $size));
                $page = max(1, min($pages, (int) self::field('p', '1')));
                $offset = ($page - 1) * $size;
                $quantities = $products['totals'];
                $units = array_sum($quantities);
                $links = ['view' => $route, 'from' => $from, 'to' => $to, 'sort' => $sort,
                    'channel' => $channel, 'filter' => $selected, 'order_from' => $orderFrom, 'order_to' => $orderTo];
                $pagination = compact('size', 'total', 'page', 'pages', 'offset', 'units', 'quantities', 'links');
                $result = array_slice($rows, $offset, $size);
                $largeImages = $woo->images(array_column($result, 'image_id'), 'large');
                foreach ($result as &$row) {
                    $row['large_image'] = $largeImages[$row['image_id']] ?? '';
                }
                unset($row);
                foreach ($products['names'] as $id => $names) {
                    if (isset($options[$id])) {
                        $names = [$options[$id] => true] + $names;
                    }
                    $options[$id] = implode(' / ', array_keys($names));
                }
            }
        }
        foreach ($selected as $value) {
            $options[$value] ??= $route === 'sales' ? $value : 'محصول شمارهٔ ' . $value;
        }

        $view = new View($this->root, $this->assets . 'assets/');
        echo $view->render('report', compact('route', 'title', 'zone', 'today', 'from', 'to', 'sort',
            'statuses', 'currency', 'options', 'selected', 'result', 'dateError', 'channels', 'channel', 'pagination',
            'orderFrom', 'orderTo'));
        exit;
    }

    public function fees(): void
    {
        if (defined('WOOPANEL_BUNDLED_MODULES')) {
            \WooPanel\Access::authorize(Workspace::url(self::ACTION, ['view' => 'fees']), \WooPanel\Access::manager());
        } else {
            Access::authorize(Workspace::url(self::ACTION, ['view' => 'fees']));
        }
        $options = (new WooRepository())->paymentOptions();
        unset($options['']);
        $fees = new GatewayFees();
        $rates = [];
        foreach (array_keys($options) as $id) {
            $rates[$id] = $fees->rates((string) $id);
        }
        $selected = self::field('gateway');
        if (!isset($options[$selected])) {
            $selected = (string) (array_key_first($options) ?? '');
        }
        $values = $rates[$selected] ?? $fees->rates('');
        $error = '';
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($method === 'POST') {
            check_admin_referer('woopanel_reports_save_fee');
            $selected = self::field('gateway', '', $_POST);
            $values = ['fee' => self::field('fee', '', $_POST), 'tax' => self::field('tax', '', $_POST),
                'discount' => self::field('discount', (string) $fees->rates($selected)['discount'], $_POST)];
            try {
                if (!isset($options[$selected])) {
                    throw new \InvalidArgumentException('یک درگاه موجود را انتخاب کنید.');
                }
                $fees->save($selected, $values['fee'], $values['tax'], defined('WOOPANEL_BUNDLED_MODULES') ? $values['discount'] : null);
                wp_safe_redirect(Workspace::url(self::ACTION, ['view' => 'fees', 'gateway' => $selected, 'saved' => '1']), 303);
                exit;
            } catch (\InvalidArgumentException|\RuntimeException $exception) {
                status_header($exception instanceof \InvalidArgumentException ? 422 : 500);
                $error = $exception->getMessage();
            }
        } elseif ($method !== 'GET') {
            wp_die('روش درخواست معتبر نیست.', '', ['response' => 405]);
        }
        $title = 'کارمزد درگاه‌ها';
        $route = 'fees';
        $saved = $method === 'GET' && self::field('saved') === '1' && isset($rates[$selected]);
        $nonce = wp_create_nonce('woopanel_reports_save_fee');
        $view = new View($this->root, $this->assets . 'assets/');
        echo $view->render('fees', compact('title', 'route', 'options', 'rates', 'selected', 'values', 'error', 'saved', 'nonce'));
    }

    private static function field(string $key, string $default = '', ?array $source = null): string
    {
        $source ??= $_GET;

        return is_string($source[$key] ?? null) ? wp_unslash($source[$key]) : $default;
    }
}
