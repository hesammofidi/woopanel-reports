<?php

declare(strict_types=1);

namespace WooPanel;

final class RequestStore
{
    private const LOCK = 'woopanel_sales_module_locked';

    public static function install(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        dbDelta("CREATE TABLE $table (
            request_id varchar(64) NOT NULL,
            order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (request_id),
            KEY order_id (order_id)
        ) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';');
    }

    public static function locked(): bool
    {
        return (bool) get_option(self::LOCK, false);
    }

    public function claim(string $request): bool
    {
        global $wpdb;
        $result = $wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (request_id) VALUES (%s)', self::table(), $request));
        if ($result === false) {
            throw new \RuntimeException('ثبت درخواست سفارش ممکن نشد.');
        }

        return $result === 1;
    }

    public function existing(string $request): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT order_id FROM %i WHERE request_id = %s', self::table(), $request));
    }

    public function finish(string $request, int $order): void
    {
        global $wpdb;
        update_option(self::LOCK, true, false);
        if ($wpdb->update(self::table(), ['order_id' => $order], ['request_id' => $request], ['%d'], ['%s']) === false) {
            throw new \RuntimeException('سفارش ذخیره شد اما ثبت شناسهٔ درخواست کامل نشد. سفارش‌ها را بررسی کنید.');
        }
    }

    public function release(string $request): void
    {
        global $wpdb;
        $wpdb->delete(self::table(), ['request_id' => $request, 'order_id' => 0], ['%s', '%d']);
    }

    private static function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'woopanel_order_requests';
    }
}
