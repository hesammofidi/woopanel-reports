<?php
/**
 * Plugin Name: WooPanel
 * Description: ثبت سفارش، چاپ و گزارش فروش چندکانالهٔ ووکامرس
 * Version: 2.3.0
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 */

declare(strict_types=1);

namespace WooPanel;

defined('ABSPATH') || exit;

spl_autoload_register(static function (string $class): void {
    $paths = ['WooPanel\\' => '/src/', 'WooPanelInvoices\\' => '/modules/woopanel-invoices/src/',
        'WooPanelReports\\' => '/modules/woopanel-reports/src/'];
    foreach ($paths as $prefix => $path) {
        if (str_starts_with($class, $prefix)) {
            if ($prefix !== 'WooPanel\\' && !defined('WOOPANEL_BUNDLED_MODULES')) {
                return;
            }
            $file = __DIR__ . $path . substr($class, strlen($prefix)) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

register_activation_hook(__FILE__, static function (): void {
    if (Hub::legacyActive()) {
        wp_die('ابتدا افزونه‌های مستقل گزارش‌ها و چاپ فاکتور WooPanel را غیرفعال کنید و سپس WooPanel را فعال کنید.');
    }
    Access::installRoles();
    RequestStore::install();
});

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

add_action('plugins_loaded', static function (): void {
    if (Hub::legacyActive()) {
        add_action('admin_notices', static function (): void {
            if (current_user_can('activate_plugins')) {
                echo '<div class="notice notice-error"><p>برای اجرای WooPanel، دو افزونهٔ مستقل گزارش‌ها و چاپ فاکتور را غیرفعال کنید.</p></div>';
            }
        });
        return;
    }
    define('WOOPANEL_BUNDLED_MODULES', true);
    (new Hub(__DIR__, plugin_dir_url(__FILE__)))->register();
});
