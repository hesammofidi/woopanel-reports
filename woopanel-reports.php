<?php
/**
 * Plugin Name: WooPanel Reports
 * Description: گزارش فروش و محصولات ووکامرس با تقویم شمسی
 * Version: 1.4.1
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 */

declare(strict_types=1);

namespace WooPanelReports;

defined('ABSPATH') || exit;

spl_autoload_register(static function (string $class): void {
    $prefix = __NAMESPACE__ . '\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/src/' . substr($class, strlen($prefix)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

register_activation_hook(__FILE__, [Access::class, 'installRole']);
Access::register();
(new Admin(__DIR__, plugin_dir_url(__FILE__)))->register();
