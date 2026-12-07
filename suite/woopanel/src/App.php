<?php

declare(strict_types=1);

namespace WooPanel;

final class App
{
    public static function register(): void
    {
        add_action('login_enqueue_scripts', static function (): void {
            if (self::panelLogin()) {
                wp_enqueue_style('woopanel-login', Hub::assets() . 'login.css', ['login'], Hub::VERSION);
            }
        });
        add_filter('login_body_class', static function (array $classes): array {
            return self::panelLogin() ? [...$classes, 'woopanel-login'] : $classes;
        });
        add_filter('login_headerurl', static fn(string $url): string => self::panelLogin() ? Hub::home() : $url);
        add_filter('login_headertext', static fn(string $text): string => self::panelLogin() ? 'پنل مدیریت فروش' : $text);
        add_filter('login_title', static fn(string $title): string => self::panelLogin() ? 'ورود به پنل مدیریت فروش' : $title);
        add_filter('login_message', static function (string $message): string {
            if (!self::panelLogin()) {
                return $message;
            }
            return '<div class="woopanel-login-brand" dir="rtl"><strong>پنل مدیریت فروش</strong>'
                . '<p>سفارش‌ها، فاکتورها و گزارش‌های فروش در یک پنل</p>'
                . '<div class="woopanel-login-art" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div></div>'
                . '<div class="woopanel-login-title" dir="rtl"><h2>ورود به پنل</h2></div>' . $message;
        });
    }

    private static function panelLogin(): bool
    {
        $target = wp_validate_redirect(Hub::field($_POST, 'redirect_to', Hub::field($_GET, 'redirect_to')), '');
        $parts = wp_parse_url($target);
        if (!is_array($parts) || ($parts['path'] ?? '') !== self::scope()) {
            return false;
        }
        parse_str($parts['query'] ?? '', $query);

        return in_array($query['action'] ?? '', ['woopanel', 'woopanel_invoices', 'woopanel_reports'], true);
    }

    public static function head(): void
    {
        ?>
        <link rel="manifest" href="<?= esc_url(Hub::url('manifest')) ?>">
        <link rel="apple-touch-icon" href="<?= esc_url(Hub::assets() . 'icon-192.png') ?>">
        <meta name="theme-color" content="#38216f">
        <script defer src="<?= esc_url(Hub::assets() . 'install.js?ver=' . Hub::VERSION) ?>"
            data-worker="<?= esc_url(Hub::url('worker')) ?>" data-scope="<?= esc_attr(self::scope()) ?>"></script>
        <?php
    }

    public static function controls(): void
    {
        ?>
        <div class="hub-app-controls">
            <button type="button" class="btn btn-sm btn-light" data-woopanel-install hidden>نصب WooPanel</button>
            <p data-woopanel-install-help hidden role="status">در آیفون از منوی اشتراک‌گذاری Safari، گزینهٔ «Add to Home Screen» را بزنید. در سایر دستگاه‌ها گزینهٔ نصب برنامه یا افزودن به صفحهٔ اصلی را از منوی مرورگر انتخاب کنید.</p>
            <a href="<?= esc_url(wp_logout_url(Hub::home())) ?>">خروج</a>
        </div>
        <?php
    }

    public static function serve(string $view): never
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            wp_die('روش درخواست معتبر نیست.', '', ['response' => 405]);
        }
        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        if ($view === 'worker') {
            header('Content-Type: text/javascript; charset=utf-8');
            header('Service-Worker-Allowed: ' . self::scope());
            readfile(dirname(__DIR__) . '/assets/worker.js');
            exit;
        }
        header('Content-Type: application/manifest+json; charset=utf-8');
        echo wp_json_encode([
            'id' => Hub::url(), 'start_url' => Hub::home(), 'scope' => self::scope(),
            'name' => 'WooPanel', 'short_name' => 'WooPanel', 'lang' => 'fa', 'dir' => 'rtl',
            'display' => 'standalone', 'background_color' => '#f6f5fb', 'theme_color' => '#38216f',
            'icons' => array_map(static fn(int $size): array => [
                'src' => Hub::assets() . "icon-$size.png", 'sizes' => "{$size}x{$size}",
                'type' => 'image/png', 'purpose' => 'any maskable',
            ], [192, 512]),
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    private static function scope(): string
    {
        return (string) wp_parse_url(admin_url('admin-post.php'), PHP_URL_PATH);
    }
}
