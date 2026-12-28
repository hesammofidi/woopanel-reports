<?php

declare(strict_types=1);

namespace WooPanel;

use WooPanelInvoices\View;

final readonly class Hub
{
    public const VERSION = '2.5.0';
    private const MODULES = 'woopanel_modules';
    public const LABELS = ['orders' => 'سفارش‌ها و چاپ فاکتور', 'reports' => 'گزارش‌های فروش', 'sales' => 'پنل فروشندگان و ثبت سفارش'];

    public function __construct(private string $root, private string $assets)
    {
    }

    public function register(): void
    {
        Access::register();
        Routes::register();
        App::register();
        if (class_exists(\WooCommerce::class)) {
            (new GatewayDiscount())->register();
        }
        add_action('woocommerce_init', Orders::register(...));
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_enqueue_scripts', [$this, 'menuScript']);
        add_action('admin_post_woopanel', [$this, 'screen']);
        add_action('admin_post_nopriv_woopanel', [$this, 'screen']);
        if (self::enabled('orders')) {
            add_action('admin_post_woopanel_invoices', [new \WooPanelInvoices\Admin(
                $this->root . '/modules/woopanel-invoices', $this->assets . 'modules/woopanel-invoices/'
            ), 'screen']);
            add_action('admin_post_nopriv_woopanel_invoices', static fn() => Access::authorize(self::ordersUrl(), false));
        }
        if (self::enabled('reports')) {
            (new \WooPanelReports\Admin($this->root . '/modules/woopanel-reports', $this->assets . 'modules/woopanel-reports/'))->register(false);
        }
    }

    public function menu(): void
    {
        if (self::allowed()) {
            $hook = add_menu_page('WooPanel', 'WooPanel', 'read', 'woopanel', [$this, 'open'], 'dashicons-store', 56);
            add_action('load-' . $hook, [$this, 'open']);
        }
    }

    public function menuScript(): void
    {
        if (self::allowed()) {
            wp_enqueue_script('woopanel-menu', $this->assets . 'assets/menu.js', [], self::VERSION, true);
        }
    }

    public function open(): void
    {
        Access::authorize(self::home(), self::allowed());
        wp_safe_redirect(self::home());
        exit;
    }

    public function screen(): void
    {
        $screen = self::field($_GET, 'view');
        if (in_array($screen, ['manifest', 'worker'], true)) {
            App::serve($screen);
        }
        $authorized = match ($screen) {
            'modules' => Access::administrator(),
            'users' => Access::manager() && self::enabled('sales'),
            'new', 'lookup' => self::enabled('sales') && self::allowed(),
            'performance' => self::performanceAllowed(),
            default => self::allowed(),
        };
        Access::authorize($screen === '' ? self::home() : self::url($screen), $authorized);
        $screen = $screen === '' ? 'overview' : $screen;
        if (!in_array($screen, ['overview', 'performance', 'modules', 'users', 'new', 'lookup'], true)) {
            wp_die('این صفحه پیدا نشد.', '', ['response' => 404]);
        }
        if (!function_exists('wc_get_orders') || !extension_loaded('intl') || !extension_loaded('mbstring')
            || (in_array($screen, ['overview', 'performance'], true) && !extension_loaded('bcmath'))) {
            wp_die('WooPanel به ووکامرس و افزونه‌های Intl، Mbstring و BCMath نیاز دارد.', '', ['response' => 503]);
        }
        nocache_headers();
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
        header('Content-Type: text/html; charset=utf-8');
        if ($screen === 'lookup') {
            wp_send_json(Sales::lookup(self::field($_GET, 'q')));
        }

        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if ($post) {
            if (in_array($screen, ['overview', 'performance'], true)) {
                wp_die('روش درخواست معتبر نیست.', '', ['response' => 405]);
            }
            check_admin_referer('woopanel_' . $screen);
        }
        $error = '';
        $data = [];
        try {
            if ($post && $screen === 'modules') {
                $this->saveModules();
            } elseif ($post && $screen === 'users') {
                Users::save($_POST);
            } elseif ($post) {
                $orderId = (new Sales())->create($_POST);
                wp_safe_redirect(add_query_arg('created', $orderId, self::ordersUrl()), 303);
                exit;
            }
            if ($post) {
                wp_safe_redirect(add_query_arg('saved', '1', self::url($screen)), 303);
                exit;
            }
        } catch (\InvalidArgumentException|\RuntimeException|\WC_Data_Exception $exception) {
            status_header(422);
            $error = $exception->getMessage();
        }
        $data = match ($screen) {
            'overview', 'performance' => Performance::screen($_GET, $screen),
            'modules' => ['settings' => self::modules(), 'locked' => RequestStore::locked()],
            'users' => Users::screen($_GET),
            'new' => Sales::screen($post ? $_POST : []),
        };
        $title = [
            'overview' => 'نمای کلی', 'performance' => Access::seller() ? 'گزارش عملکرد من' : 'عملکرد فروشندگان',
            'modules' => 'ماژول‌های WooPanel', 'users' => 'مدیریت کاربران', 'new' => 'ثبت سفارش',
        ][$screen];
        $data += [
            'title' => $title, 'workspaceSection' => $screen, 'hubViews' => $this->root . '/views',
            'hubAssets' => $this->assets . 'assets/', 'error' => $error,
            'saved' => !$post && self::field($_GET, 'saved') === '1', 'nonce' => wp_create_nonce('woopanel_' . $screen),
        ];
        $view = new View($this->root . '/modules/woopanel-invoices', $this->assets . 'modules/woopanel-invoices/assets/');
        echo $view->render('hub', $data);
        exit;
    }

    public static function allowed(): bool
    {
        return Access::manager() || (self::enabled('sales') && Access::seller());
    }

    public static function legacyActive(): bool
    {
        $active = array_merge((array) get_option('active_plugins', []), array_keys((array) get_site_option('active_sitewide_plugins', [])));

        return array_intersect(['woopanel-reports/woopanel-reports.php', 'woopanel-invoices/woopanel-invoices.php'], $active) !== []
            || has_action('admin_post_woopanel_invoices') || has_action('admin_post_woopanel_reports');
    }

    public static function enabled(string $module): bool
    {
        return self::modules()[$module] ?? false;
    }

    public static function home(): string
    {
        return Routes::panel();
    }

    public static function ordersUrl(): string
    {
        return self::url('orders', 'woopanel_invoices');
    }

    public static function assets(): string
    {
        return plugin_dir_url(dirname(__DIR__) . '/woopanel.php') . 'assets/';
    }

    public static function reportsAssets(): string
    {
        return plugin_dir_url(dirname(__DIR__) . '/woopanel.php') . 'modules/woopanel-reports/assets/';
    }

    public static function url(string $view = '', string $action = 'woopanel'): string
    {
        return add_query_arg(array_filter(['action' => $action, 'view' => $view]), Routes::panel());
    }

    public static function navigation(): array
    {
        $items = ['overview' => ['نمای کلی', self::home()]];
        if (self::enabled('orders') && self::allowed()) {
            $items['orders'] = [Access::seller() ? 'سفارش‌های من' : 'سفارش‌ها', self::ordersUrl()];
        }
        if (self::enabled('sales') && self::allowed()) {
            $items['new'] = ['ثبت سفارش', self::url('new')];
        }
        if (self::performanceAllowed()) {
            $items['performance'] = [Access::seller() ? 'عملکرد من' : 'عملکرد فروشندگان', self::url('performance')];
        }
        if (Access::manager()) {
            if (self::enabled('reports')) {
                $items['sales'] = ['گزارش فروش', self::url('sales', 'woopanel_reports')];
                $items['products'] = ['فروش محصولات', self::url('products', 'woopanel_reports')];
                $items['fees'] = ['کارمزد و تخفیف درگاه‌ها', self::url('fees', 'woopanel_reports')];
            }
            if (self::enabled('sales')) {
                $items['users'] = ['کاربران', self::url('users')];
            }
            if (Access::administrator()) {
                $items['modules'] = ['ماژول‌ها', self::url('modules')];
            }
        }

        return $items;
    }

    public static function performanceAllowed(): bool
    {
        return Access::seller() ? self::enabled('sales') : (Access::manager() && self::enabled('reports'));
    }

    public static function field(array $source, string $key, string $default = ''): string
    {
        return is_string($source[$key] ?? null) ? trim(wp_unslash($source[$key])) : $default;
    }

    private static function modules(): array
    {
        $settings = (array) get_option(self::MODULES, []) + ['orders' => true, 'reports' => true, 'sales' => true];
        if (RequestStore::locked()) {
            $settings['sales'] = true;
        }
        if ($settings['sales']) {
            $settings['orders'] = true;
        }

        return $settings;
    }

    private function saveModules(): void
    {
        $settings = array_fill_keys(array_keys(self::LABELS), false);
        foreach ($settings as $key => &$enabled) {
            $enabled = isset($_POST['modules'][$key]) && $_POST['modules'][$key] === '1';
        }
        unset($enabled);
        if (!$settings['sales'] && RequestStore::locked()) {
            throw new \InvalidArgumentException('پس از ثبت اولین سفارش دستی، غیرفعال‌کردن پنل فروشندگان ممکن نیست.');
        }
        if ($settings['sales'] && !$settings['orders']) {
            throw new \InvalidArgumentException('پنل فروشندگان برای نمایش سفارش‌ها به ماژول سفارش‌ها نیاز دارد.');
        }
        update_option(self::MODULES, $settings, false);
    }
}
