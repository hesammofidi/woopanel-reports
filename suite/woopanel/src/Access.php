<?php

declare(strict_types=1);

namespace WooPanel;

use WP_User;

final class Access
{
    public const MANAGER = 'woopanel_sales_manager';
    public const STORE = 'woopanel_store_seller';
    public const INSTAGRAM = 'woopanel_instagram_admin';

    public static function installRoles(): void
    {
        add_role(self::MANAGER, 'مدیر فروش', ['read' => true]);
        add_role(self::STORE, 'فروشنده فروشگاه', ['read' => true]);
        add_role(self::INSTAGRAM, 'ادمین اینستاگرام', ['read' => true]);
    }

    public static function register(): void
    {
        add_action('init', self::installRoles(...));
        add_action('admin_init', self::restrictAdmin(...), 1);
        add_filter('login_redirect', self::loginRedirect(...), 20, 3);
        add_filter('user_has_cap', static fn(array $caps, array $required, array $args, WP_User $user): array =>
            self::restricted($user) ? ['read' => true, 'exist' => true] : $caps, PHP_INT_MAX, 4);
        add_filter('rest_pre_dispatch', static fn(mixed $result): mixed => self::restricted(wp_get_current_user())
            ? new \WP_Error('woopanel_restricted', 'این حساب فقط به WooPanel دسترسی مدیریتی دارد.', ['status' => 403]) : $result);
        add_filter('show_admin_bar', static fn(bool $show): bool => $show && !self::restricted(wp_get_current_user()));
        add_action('admin_bar_menu', self::restrictToolbar(...), 999);
    }

    public static function administrator(?WP_User $user = null): bool
    {
        $user ??= wp_get_current_user();

        return $user->exists() && (in_array('administrator', $user->roles, true) || (is_multisite() && is_super_admin($user->ID)));
    }

    public static function manager(?WP_User $user = null): bool
    {
        $user ??= wp_get_current_user();

        return self::administrator($user) || in_array(self::MANAGER, $user->roles, true);
    }

    public static function seller(?WP_User $user = null): bool
    {
        $user ??= wp_get_current_user();

        return !self::manager($user) && self::sellerChannel($user) !== '';
    }

    public static function sellerChannel(?WP_User $user = null): string
    {
        $roles = ($user ?? wp_get_current_user())->roles;

        return in_array(self::INSTAGRAM, $roles, true) ? Orders::INSTAGRAM : (in_array(self::STORE, $roles, true) ? Orders::STORE : '');
    }

    public static function authorize(string $destination, bool $allowed): void
    {
        if (!is_user_logged_in()) {
            wp_safe_redirect(wp_login_url($destination));
            exit;
        }
        if (!$allowed) {
            wp_die('حساب شما به این بخش دسترسی ندارد.', '', ['response' => 403]);
        }
    }

    public static function restrictAdmin(): void
    {
        if (!self::restricted(wp_get_current_user())) {
            return;
        }
        global $pagenow;
        if ($pagenow === 'admin-post.php' && self::actionAllowed($_REQUEST['action'] ?? null)) {
            return;
        }
        if ($pagenow === 'index.php' || ($pagenow === 'admin.php' && ($_GET['page'] ?? '') === 'woopanel')) {
            wp_safe_redirect(Hub::home());
            exit;
        }
        wp_die('این حساب فقط به WooPanel دسترسی مدیریتی دارد.', '', ['response' => 403]);
    }

    public static function loginRedirect(string $redirect, string $requested, WP_User|\WP_Error $user): string
    {
        if (!$user instanceof WP_User || !self::restricted($user)) {
            return $redirect;
        }
        $target = wp_validate_redirect($requested, '');
        $parts = wp_parse_url($target);
        if (is_array($parts) && ($parts['path'] ?? '') === wp_parse_url(admin_url('admin-post.php'), PHP_URL_PATH)) {
            parse_str($parts['query'] ?? '', $query);
            if (self::actionAllowed($query['action'] ?? null)) {
                return $target;
            }
        }

        return Hub::home();
    }

    public static function restrictToolbar(\WP_Admin_Bar $bar): void
    {
        if (!self::restricted(wp_get_current_user())) {
            return;
        }
        foreach ($bar->get_nodes() ?: [] as $node) {
            if (!in_array($node->id, ['top-secondary', 'my-account', 'user-actions', 'logout'], true)) {
                $bar->remove_node($node->id);
            }
        }
        $bar->add_node(['id' => 'my-account', 'href' => Hub::home()]);
    }

    private static function restricted(WP_User $user): bool
    {
        return !self::administrator($user) && (self::manager($user) || self::seller($user));
    }

    private static function actionAllowed(mixed $action): bool
    {
        return in_array($action, ['woopanel', 'woopanel_invoices', 'woopanel_reports'], true)
            && has_action('admin_post_' . $action);
    }
}
