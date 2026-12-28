<?php

declare(strict_types=1);

namespace WooPanelInvoices;

use DateTimeZone;
use RuntimeException;

final readonly class Admin
{
    public const ACTION = 'woopanel_invoices';
    private const NONCE = 'woopanel_invoices_write';

    public function __construct(private string $root, private string $assets)
    {
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueMenuScript']);
        add_action('admin_post_' . self::ACTION, [$this, 'screen']);
        add_action('admin_post_nopriv_' . self::ACTION, [$this, 'screen']);
    }

    public function menu(): void
    {
        if (Access::allowed()) {
            $hook = add_menu_page('چاپ فاکتور WooPanel', 'چاپ فاکتور WooPanel', 'read',
                'woopanel-invoices', [$this, 'openWorkspace'], 'dashicons-printer', 57);
            if ($hook !== false) {
                add_action('load-' . $hook, [$this, 'openWorkspace']);
            }
        }
    }

    public function enqueueMenuScript(): void
    {
        if (Access::allowed()) {
            wp_enqueue_script('woopanel-invoices-admin-menu', $this->assets . 'assets/admin-menu.js', [], Workspace::VERSION, true);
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
        $route = self::field($_GET, 'view', 'orders');
        $seller = defined('WOOPANEL_BUNDLED_MODULES') && \WooPanel\Access::seller();
        if (defined('WOOPANEL_BUNDLED_MODULES')) {
            \WooPanel\Access::authorize(Workspace::url(self::ACTION, $query), \WooPanel\Access::manager()
                || ($seller && $route === 'orders' && \WooPanel\Hub::enabled('sales')));
        } else {
            Access::authorize(Workspace::url(self::ACTION, $query));
        }
        if (!function_exists('wc_get_orders') || !extension_loaded('intl') || !extension_loaded('mbstring')) {
            wp_die('برای نمایش فاکتورها، ووکامرس و افزونه‌های PHP با نام Intl و Mbstring را فعال کنید.', '', ['response' => 503]);
        }
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET', 'POST'], true)) {
            wp_die('روش درخواست معتبر نیست.', '', ['response' => 405]);
        }
        if ($method === 'POST' && !wp_verify_nonce(self::field($_POST, 'csrf'), self::NONCE)) {
            wp_die('درخواست معتبر نیست. صفحه را دوباره باز کنید.', '', ['response' => 403]);
        }
        if (!in_array($route, ['orders', 'invoice', 'pdf', 'xlsx', 'mark', 'unmark', 'print'], true)) {
            wp_die('صفحه پیدا نشد.', '', ['response' => 404]);
        }
        if (in_array($route, ['pdf', 'xlsx', 'mark', 'unmark', 'print'], true) && $method !== 'POST') {
            wp_die('این عملیات از فرم سفارش‌ها انجام می‌شود.', '', ['response' => 405]);
        }
        nocache_headers();
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
        header('Content-Type: text/html; charset=utf-8');

        try {
            global $wpdb;
            $view = new View($this->root, $this->assets . 'assets/');
            $woo = new WooRepository();
            $store = new PrintStore($wpdb);
            $zone = new DateTimeZone('Asia/Tehran');
            $csrf = wp_create_nonce(self::NONCE);
            $data = compact('zone', 'csrf');
            if ($route === 'orders') {
                $data['savedWorkbook'] = $seller ? null : WorkbookUpdate::savedInfo();
                echo $view->render('orders', ['title' => $seller ? 'سفارش‌های من' : 'سفارش‌ها'] + $this->orderList($woo, $store, $zone, $seller) + $data);
            } elseif ($route === 'xlsx') {
                if (!class_exists(\ZipArchive::class) || !class_exists(\DOMDocument::class)) {
                    wp_die('برای خروجی اکسل، افزونه‌های PHP با نام Zip و DOM لازم هستند.', '', ['response' => 503]);
                }
                $source = self::field($_POST, 'source');
                $print = $source !== 'saved' && isset($_POST['print_invoices']);
                $export = WorkbookUpdate::download($source, $_FILES['workbook'] ?? [], $woo, $zone,
                    $this->orderFrom(), $print);
                if ($print && $export['ids'] !== []) {
                    $token = wp_generate_uuid4();
                    if (!set_transient($this->batchKey($token), $export['ids'], 300)) {
                        throw new RuntimeException('آماده‌سازی فاکتورها ممکن نشد.');
                    }
                    header('X-WooPanel-Print-Batch: ' . $token);
                }
                if ($source !== 'saved') {
                    header('X-WooPanel-Saved-At: ' . Text::date(WorkbookUpdate::savedInfo(), $zone));
                }
                $name = 'orders' . ($export['range'] !== '' ? '-' . $export['range'] : '');
                $this->download($export['file'], 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $name, 'xlsx');
            } else {
                $this->invoices($route, $method === 'POST', $woo, $store, $view, $data);
            }
        } catch (\InvalidArgumentException $error) {
            wp_die(esc_html($error->getMessage()), '', ['response' => 422, 'back_link' => true]);
        } catch (RuntimeException $error) {
            wp_die(esc_html($error->getMessage()), '', ['response' => 500]);
        } catch (\Throwable $error) {
            error_log('WooPanel Invoices: ' . $error::class . ' in ' . basename($error->getFile()) . ':' . $error->getLine());
            wp_die('اجرای عملیات چاپ یا دریافت خروجی با خطا روبه‌رو شد.', '', ['response' => 500]);
        }
        exit;
    }

    public static function url(array $query = []): string
    {
        return Workspace::url(self::ACTION, $query);
    }

    private function orderList(WooRepository $woo, PrintStore $store, DateTimeZone $zone, bool $seller): array
    {
        $page = max(1, min(1_000_000, (int) self::field($_GET, 'order_page', self::field($_GET, 'page', '1'))));
        $size = (int) self::field($_GET, 'size', '20');
        $size = in_array($size, [20, 50, 100], true) ? $size : 20;
        $status = self::field($_GET, 'status');
        $search = mb_substr(trim(self::field($_GET, 'q')), 0, 200);
        $printed = self::field($_GET, 'printed');
        $printed = in_array($printed, ['yes', 'no'], true) ? $printed : '';
        if ($seller) {
            $printed = '';
        }
        $channels = defined('WOOPANEL_BUNDLED_MODULES') ? \WooPanel\Orders::CHANNELS : [];
        $channel = self::field($_GET, 'channel');
        $channel = !$seller && isset($channels[$channel]) ? $channel : '';
        $from = $channels !== [] ? self::field($_GET, 'from') : '';
        $to = $channels !== [] ? self::field($_GET, 'to') : '';
        $today = substr(Text::date(gmdate('Y-m-d H:i:s'), $zone), 0, 10);
        $filters = $channels === [] ? [] : \WooPanel\Orders::query($channel, $seller ? get_current_user_id() : 0);
        $dateError = '';
        try {
            $start = $from === '' ? null : Text::parseDate($from, $zone)->getTimestamp();
            $end = $to === '' ? null : Text::parseDate($to, $zone)->getTimestamp() + 59;
            if ($start !== null && $end !== null && $start > $end) {
                throw new \InvalidArgumentException('تاریخ پایان باید بعد از شروع باشد.');
            }
            if ($start !== null || $end !== null) {
                $filters['date_created'] = $start === null ? '<=' . $end : ($end === null ? '>=' . $start : "$start...$end");
            }
        } catch (\InvalidArgumentException $exception) {
            status_header(422);
            $dateError = $exception->getMessage();
        }
        [$orders, $total] = $dateError === '' ? $woo->search($status, $search, $printed,
            $printed === '' ? [] : $store->ids(), $page, $size, $filters) : [[], 0];
        $tracking = $seller ? [] : $store->forOrders(array_column($orders, 'id'));
        $statuses = wc_get_order_statuses();
        $created = (int) self::field($_GET, 'created', '0');
        $created = in_array($created, array_map('intval', array_column($orders, 'id')), true) ? $created : 0;

        return compact('orders', 'total', 'page', 'size', 'status', 'search', 'printed', 'tracking', 'statuses',
            'seller', 'channels', 'channel', 'from', 'to', 'today', 'dateError', 'created');
    }

    private function orderFrom(): int
    {
        $number = trim(Text::digits(self::field($_POST, 'order_from')));
        if ($number === '') {
            return 0;
        }
        if (!ctype_digit($number) || (int) $number <= 0 || (string) (int) $number !== ltrim($number, '0')) {
            throw new \InvalidArgumentException('شمارهٔ شروع سفارش باید یک عدد صحیح مثبت باشد.');
        }
        return (int) $number;
    }

    private function batchKey(string $token): string
    {
        return 'woopanel_print_' . get_current_user_id() . '_' . $token;
    }

    private function printRange(WooRepository $woo, DateTimeZone $zone): array
    {
        $token = self::field($_POST, 'batch');
        if ($token !== '') {
            if (!wp_is_uuid($token, 4)) {
                throw new \InvalidArgumentException('شناسهٔ چاپ معتبر نیست.');
            }
            $key = $this->batchKey($token);
            $ids = get_transient($key);
            if (!is_array($ids)) {
                throw new \InvalidArgumentException('مهلت چاپ تمام شده است. دوباره خروجی بگیرید.');
            }
            delete_transient($key);
            return $woo->orders($ids);
        }
        $filter = self::field($_POST, 'print_filter', 'order');
        if ($filter === 'date') {
            $from = trim(self::field($_POST, 'print_from'));
            $to = trim(self::field($_POST, 'print_to'));
            if ($from === '' || $to === '') {
                throw new \InvalidArgumentException('برای چاپ، تاریخ شروع و پایان را وارد کنید.');
            }
            $start = Text::parseDate($from . ' 00:00', $zone)->getTimestamp();
            $end = Text::parseDate($to . ' 23:59', $zone)->getTimestamp() + 59;
            if ($start > $end) {
                throw new \InvalidArgumentException('تاریخ شروع نباید بعد از تاریخ پایان باشد.');
            }
            return iterator_to_array($woo->processingFrom(0, "$start...$end"), false);
        }
        $from = $this->orderFrom();
        if ($filter !== 'order' || $from === 0) {
            throw new \InvalidArgumentException('برای چاپ فاکتور، شمارهٔ شروع سفارش یا بازهٔ تاریخ را وارد کنید.');
        }
        return iterator_to_array($woo->processingFrom($from), false);
    }

    private function selectedOrders(string $route, array $source, WooRepository $woo): array
    {
        $ids = is_array($source['ids'] ?? null) ? $source['ids'] : explode(',', self::field($source, 'ids'));
        if ($route === 'print' && isset($_POST['single_id'])) {
            $ids = [self::field($_POST, 'single_id')];
        }
        $ids = array_values(array_unique(array_filter(array_map(
            static fn(mixed $id): int => is_scalar($id) ? (int) filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0,
            $ids,
        ))));
        if ($ids === [] || count($ids) > 100) {
            wp_die('بین یک تا صد سفارش انتخاب کنید.', '', ['response' => 422]);
        }
        sort($ids, SORT_NUMERIC);
        return $woo->orders($ids);
    }

    private function invoices(string $route, bool $post, WooRepository $woo, PrintStore $store, View $view, array $data): void
    {
        $source = $post ? $_POST : $_GET;
        $route = $route === 'pdf' ? 'print' : $route;
        $range = $route === 'print' && isset($_POST['print_range']);
        $orders = $range ? $this->printRange($woo, $data['zone']) : $this->selectedOrders($route, $source, $woo);
        if ($orders === []) {
            wp_die('سفارشی پیدا نشد.', '', ['response' => 404]);
        }
        $ids = array_column($orders, 'id');
        $invoice = apply_filters('woopanel_invoices_sender', [
            'title' => 'B E N I C O', 'subtitle' => 'BY  BEHNAZ  &  BAHAR',
            'sender' => 'مزون BENICO', 'postbox' => '14875/139',
        ]);
        $data += compact('orders', 'invoice') + ['title' => 'فاکتورها'];
        if ($range) {
            $store->update($ids, true);
        } elseif (in_array($route, ['mark', 'unmark', 'print'], true)) {
            $store->update($ids, $route !== 'unmark');
            $target = $route === 'print' || self::field($source, 'return') === 'invoice'
                ? ['view' => 'invoice', 'ids' => implode(',', $ids)] : ['view' => 'orders'];
            if ($route === 'print') {
                $target['print'] = '1';
            }
            wp_safe_redirect(self::url($target), 303, 'WooPanel Invoices');
            return;
        }
        $tracking = $store->forOrders($ids);
        $autoPrint = $range || (!$post && self::field($_GET, 'print') === '1');
        echo $view->render('invoices', $data + compact('tracking', 'autoPrint', 'range'));
    }

    private function download(string $content, string $mime, string $name, string $extension): void
    {
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $name . '-' . gmdate('Ymd-His') . '.' . $extension . '"');
        echo $content;
    }

    private static function field(array $source, string $key, string $default = ''): string
    {
        return is_string($source[$key] ?? null) ? wp_unslash($source[$key]) : $default;
    }
}
