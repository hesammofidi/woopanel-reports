<?php

declare(strict_types=1);

namespace WooPanelInvoices;

final class Access
{
    private const ROLE = 'woopanel_sales_manager';
    private const PAGES = ['woopanel-reports' => 'woopanel_reports', 'woopanel-invoices' => 'woopanel_invoices'];

    public static function register(): void
    {
        add_action('init', self::installRole(...));
        add_action('admin_init', self::restrictAdmin(...), 1);
        add_filter('login_redirect', self::loginRedirect(...), 20, 3);
        add_filter('user_has_cap', self::restrictCapabilities(...), PHP_INT_MAX, 4);
        add_filter('rest_pre_dispatch', self::restrictRest(...), 10, 1);
        add_filter('show_admin_bar', static fn(bool $show): bool => $show && !self::salesManager(wp_get_current_user()));
        add_action('admin_bar_menu', self::restrictToolbar(...), 999);
    }

    public static function installRole(): void
    {
        if (!get_role(self::ROLE)) {
            add_role(self::ROLE, 'مدیر فروش', ['read' => true]);
        }
    }

    public static function allowed(): bool
    {
        $user = wp_get_current_user();

        return $user->exists() && (self::administrator($user) || self::salesManager($user));
    }

    public static function authorize(string $destination): void
    {
        if (!is_user_logged_in()) {
            wp_safe_redirect(wp_login_url($destination));
            exit;
        }
        if (!self::allowed()) {
            wp_die('این بخش فقط برای مدیران وردپرس و مدیران فروش در دسترس است.', '', ['response' => 403]);
        }
    }

    public static function restrictAdmin(): void
    {
        if (!self::salesManager(wp_get_current_user())) {
            return;
        }

        global $pagenow;
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($pagenow === 'admin.php' && self::allowedAdminPage($pagenow, $_GET)) {
            wp_safe_redirect(Workspace::url(self::PAGES[$_GET['page']]));
            exit;
        }
        if ($pagenow === 'admin-post.php' && self::allowedAdminPage($pagenow, $_REQUEST)) {
            return;
        }
        if ($pagenow === 'index.php' && $method === 'GET') {
            wp_safe_redirect(self::home());
            exit;
        }
        wp_die('مدیر فروش فقط به WooPanel دسترسی دارد.', '', ['response' => 403]);
    }

    public static function loginRedirect(string $redirect, string $requested, \WP_User|\WP_Error $user): string
    {
        if (!$user instanceof \WP_User || !self::salesManager($user)) {
            return $redirect;
        }
        $target = wp_validate_redirect($requested, '');
        $parts = wp_parse_url($target);
        if (is_array($parts)) {
            parse_str($parts['query'] ?? '', $query);
            foreach (['admin.php', 'admin-post.php'] as $page) {
                if (($parts['path'] ?? '') === wp_parse_url(admin_url($page), PHP_URL_PATH)
                    && self::allowedAdminPage($page, $query)) {
                    return $target;
                }
            }
        }

        return self::home();
    }

    public static function restrictCapabilities(array $capabilities, array $required, array $args, \WP_User $user): array
    {
        return self::salesManager($user) ? ['read' => true, 'exist' => true, self::ROLE => true] : $capabilities;
    }

    public static function restrictRest(mixed $result): mixed
    {
        if (self::salesManager(wp_get_current_user())) {
            return new \WP_Error('woopanel_restricted', 'مدیر فروش فقط به WooPanel دسترسی دارد.', ['status' => 403]);
        }

        return $result;
    }

    public static function restrictToolbar(\WP_Admin_Bar $bar): void
    {
        if (!self::salesManager(wp_get_current_user())) {
            return;
        }
        foreach ($bar->get_nodes() ?: [] as $node) {
            if (!in_array($node->id, ['top-secondary', 'my-account', 'user-actions', 'logout'], true)) {
                $bar->remove_node($node->id);
            }
        }
        $bar->add_node(['id' => 'my-account', 'href' => self::home()]);
    }

    private static function administrator(\WP_User $user): bool
    {
        return in_array('administrator', $user->roles, true) || (is_multisite() && is_super_admin($user->ID));
    }

    private static function salesManager(\WP_User $user): bool
    {
        return in_array(self::ROLE, $user->roles, true) && !self::administrator($user);
    }

    private static function allowedAdminPage(string $page, array $query): bool
    {
        $value = $query[$page === 'admin.php' ? 'page' : 'action'] ?? null;
        if (!is_string($value)) {
            return false;
        }
        $action = $page === 'admin.php' ? self::PAGES[$value] ?? '' : $value;

        return in_array($action, self::PAGES, true) && has_action('admin_post_' . $action);
    }

    private static function home(): string
    {
        $action = has_action('admin_post_woopanel_reports') ? 'woopanel_reports' : 'woopanel_invoices';

        return Workspace::url($action);
    }
}
