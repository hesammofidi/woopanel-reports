<?php

declare(strict_types=1);

namespace WooPanel;

use DateTimeZone;
use WC_Order;
use WC_Order_Item_Product;
use WooPanelReports\Text;

final class Performance
{
    private const SCALE = 4;

    public static function screen(array $input, string $screen): array
    {
        $seller = Access::seller();
        $overview = $screen === 'overview';
        $channelOptions = $overview ? Orders::CHANNELS : array_diff_key(Orders::CHANNELS, [Orders::SITE => true]);
        $channel = Hub::field($input, 'channel');
        $channel = !$seller && isset($channelOptions[$channel]) ? $channel : '';
        $owner = $seller ? get_current_user_id() : ($overview ? 0 : max(0, (int) Hub::field($input, 'owner')));
        $zone = new DateTimeZone('Asia/Tehran');
        $today = Text::date(gmdate('Y-m-d H:i:s'), $zone, false);
        $month = substr($today, 0, 7) . '/01';
        $period = Hub::field($input, 'period', 'month');
        $from = match ($period) {
            'range' => Hub::field($input, 'from', $month),
            'day' => $today,
            default => $month,
        };
        $to = $period === 'range' ? Hub::field($input, 'to', $today) : $today;
        $error = '';
        $result = ['totals' => [], 'daily' => [], 'ranking' => [], 'products' => [], 'count' => 0, 'units' => 0];
        try {
            $start = Text::parseDate($from . ' 00:00', $zone)->getTimestamp();
            $end = Text::parseDate($to . ' 23:59', $zone)->getTimestamp() + 59;
            if ($end < $start) {
                throw new \InvalidArgumentException('تاریخ پایان باید بعد از شروع باشد.');
            }
            $result = self::summarize(
                Orders::query($channel, $owner, attributed: !$seller && !$overview)
                    + ['date_created' => "$start...$end"],
                $zone,
                !$seller,
            );
        } catch (\InvalidArgumentException $exception) {
            status_header(422);
            $error = $exception->getMessage();
        }
        $owners = [];
        if (!$seller && !$overview) {
            foreach (get_users(['role__in' => [Access::STORE, Access::INSTAGRAM, Access::MANAGER], 'orderby' => 'display_name']) as $user) {
                $owners[$user->ID] = $user->display_name;
            }
            foreach ($result['ranking'] as $group) {
                foreach ($group as $row) {
                    $owners[$row['id']] ??= self::ownerName($row['id']);
                }
            }
            if ($owner > 0) {
                $owners[$owner] ??= self::ownerName($owner);
            }
        }

        return compact('seller', 'overview', 'screen', 'from', 'to', 'today', 'channel', 'channelOptions', 'owner', 'owners', 'error') + $result;
    }

    public static function ownerName(int $id): string
    {
        $user = get_userdata($id);

        return $user ? $user->display_name : 'کاربر #' . $id;
    }

    private static function summarize(array $filters, DateTimeZone $zone, bool $rank): array
    {
        $args = $filters + [
            'type' => 'shop_order', 'status' => wc_get_is_paid_statuses(),
            'orderby' => 'ID', 'order' => 'ASC', 'limit' => 100, 'return' => 'objects',
        ];
        $totals = $daily = $ranking = $products = [];
        $count = $units = 0;
        $page = 1;
        do {
            $batch = wc_get_orders($args + ['paged' => $page++]);
            foreach ($batch as $order) {
                $date = $order->get_date_created();
                if (!$date) {
                    continue;
                }
                $currency = $order->get_currency();
                $day = Text::date(gmdate('Y-m-d H:i:s', $date->getTimestamp()), $zone, false);
                $amount = bcsub(Text::decimal($order->get_total()), Text::decimal($order->get_total_refunded()), self::SCALE);
                $quantity = self::collectProducts($order, $products);
                $count++;
                $units += $quantity;
                self::add($totals[$currency], $amount, $quantity);
                self::add($daily[$day][$currency], $amount, $quantity);
                $sellerId = $rank ? (int) $order->get_meta(Orders::OWNER) : 0;
                if ($sellerId > 0) {
                    self::add($ranking[$currency][$sellerId], $amount, $quantity);
                    $ranking[$currency][$sellerId]['id'] = $sellerId;
                }
            }
        } while (count($batch) === $args['limit']);

        krsort($daily);
        uasort($products, static fn(array $a, array $b): int => $b['quantity'] <=> $a['quantity'] ?: strnatcmp($a['name'], $b['name']));
        foreach ($ranking as &$group) {
            uasort($group, static fn(array $a, array $b): int => bccomp($b['amount'], $a['amount'], self::SCALE)
                ?: $b['count'] <=> $a['count'] ?: $a['id'] <=> $b['id']);
        }
        unset($group);

        return compact('totals', 'daily', 'ranking', 'products', 'count', 'units');
    }

    private static function collectProducts(WC_Order $order, array &$products): int
    {
        $units = 0;
        foreach ($order->get_items() as $item) {
            if (!$item instanceof WC_Order_Item_Product) {
                continue;
            }
            $quantity = max(0, (int) $item->get_quantity() + (int) $order->get_qty_refunded_for_item($item->get_id()));
            if ($quantity === 0) {
                continue;
            }
            $id = $item->get_product_id();
            $key = $id > 0 ? $id : $item->get_name();
            $products[$key] ??= ['id' => $id, 'name' => $item->get_name(), 'quantity' => 0];
            $products[$key]['quantity'] += $quantity;
            $units += $quantity;
        }

        return $units;
    }

    private static function add(?array &$row, string $amount, int $quantity): void
    {
        $row ??= ['amount' => '0', 'count' => 0, 'quantity' => 0];
        $row['amount'] = bcadd($row['amount'], $amount, self::SCALE);
        $row['count']++;
        $row['quantity'] += $quantity;
    }
}
