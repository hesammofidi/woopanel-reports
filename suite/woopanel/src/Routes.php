<?php

declare(strict_types=1);

namespace WooPanel;

final class Routes
{
    private const ACTIONS = ['woopanel', 'woopanel_reports', 'woopanel_invoices'];

    public static function register(): void
    {
        add_action('init', static function (): void {
            if (self::requestPath() === self::path('/login')) {
                $GLOBALS['pagenow'] = 'wp-login.php';
            }
        }, 0);
        add_action('parse_request', self::dispatch(...), 0);
        add_filter('login_url', static function (string $url, string $redirect, bool $reauth): string {
            return self::isPanelTarget($redirect) ? self::login($redirect, $reauth) : $url;
        }, 20, 3);
    }

    public static function panel(): string
    {
        return home_url('/Woopanel');
    }

    public static function path(string $suffix = ''): string
    {
        return (string) wp_parse_url(self::panel() . $suffix, PHP_URL_PATH);
    }

    public static function login(string $redirect = '', bool $reauth = false): string
    {
        $url = set_url_scheme(self::panel() . '/login', 'login');
        return add_query_arg(array_filter([
            'redirect_to' => $redirect === '' ? '' : rawurlencode($redirect), 'reauth' => $reauth ? '1' : '',
        ]), $url);
    }

    public static function isPanelTarget(string $target): bool
    {
        $target = wp_validate_redirect($target, '');
        $parts = wp_parse_url($target);
        if (!is_array($parts)) {
            return false;
        }
        parse_str($parts['query'] ?? '', $query);
        $path = $parts['path'] ?? '';
        if ($path === self::path()) {
            return in_array($query['action'] ?? 'woopanel', self::ACTIONS, true);
        }

        return $path === wp_parse_url(admin_url('admin-post.php'), PHP_URL_PATH)
            && in_array($query['action'] ?? '', self::ACTIONS, true);
    }

    public static function loginRequest(): bool
    {
        return self::requestPath() === self::path('/login');
    }

    public static function dispatch(): void
    {
        if (self::loginRequest()) {
            self::nativeLogin();
        }
        if (self::requestPath() !== self::path()) {
            return;
        }
        $action = Hub::field($_GET, 'action', 'woopanel');
        if (!in_array($action, self::ACTIONS, true)) {
            wp_die('این صفحه پیدا نشد.', '', ['response' => 404]);
        }
        require_once ABSPATH . 'wp-admin/includes/admin.php';
        $hook = (is_user_logged_in() ? 'admin_post_' : 'admin_post_nopriv_') . $action;
        if (!has_action($hook)) {
            wp_die('این صفحه پیدا نشد.', '', ['response' => 404]);
        }
        do_action($hook);
        exit;
    }

    private static function nativeLogin(): never
    {
        global $action, $error, $interim_login, $pagenow, $user_login;

        $pagenow = 'wp-login.php';
        $_GET['action'] = $_POST['action'] = $_REQUEST['action'] = 'login';
        $destination = Hub::field($_POST, 'redirect_to', Hub::field($_GET, 'redirect_to'));
        if (!self::isPanelTarget($destination)) {
            $destination = self::panel();
        }
        $_GET['redirect_to'] = $_POST['redirect_to'] = $_REQUEST['redirect_to'] = wp_slash($destination);
        add_filter('site_url', static fn(string $url, string $path, ?string $scheme): string =>
            $path === 'wp-login.php' && $scheme === 'login_post'
                ? set_url_scheme(self::panel() . '/login', 'login_post') : $url, 20, 3);
        add_filter('login_display_language_dropdown', '__return_false', PHP_INT_MAX);
        add_filter('option_users_can_register', '__return_false', PHP_INT_MAX);
        add_filter('lost_password_html_link', '__return_empty_string', PHP_INT_MAX);
        require ABSPATH . 'wp-login.php';
        exit;
    }

    private static function requestPath(): string
    {
        return rtrim((string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    }
}
