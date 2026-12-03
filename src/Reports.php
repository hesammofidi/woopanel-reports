<?php

declare(strict_types=1);

namespace WooPanelReports;

final readonly class Reports
{
    public function __construct(private WooRepository $woo, private array $statuses)
    {
    }

    public function sales(string $from, string $to, array $methods): array
    {
        $totals = array_fill_keys(['total', 'shipping_total', 'tax', 'discount', 'sale_discount'], '0');
        $orders = $quantity = 0;
        $gateways = [];
        $availableMethods = [];
        foreach ($this->woo->reportBatches($from, $to, $this->statuses, false) as $batch) {
            foreach ($batch as $order) {
                $availableMethods[$order['payment']] = $order['payment_title'];
            }
            $batch = array_filter($batch, static fn(array $order): bool => $methods === [] || in_array($order['payment'], $methods, true));
            $products = [];
            foreach ($batch as $order) {
                foreach ($order['lines'] as $line) {
                    $id = $line['variation'] ?: $line['product'];
                    $products[$id] = $id;
                }
            }
            $products = $this->woo->products($products);
            foreach ($batch as $order) {
                $orders++;
                foreach (['total', 'shipping_total', 'tax', 'discount'] as $key) {
                    $totals[$key] = bcadd($totals[$key], Text::decimal($order[$key] ?? null), 8);
                }
                $id = $order['payment'];
                $gateway = $gateways[$id] ?? ['count' => 0, 'total' => '0'];
                $gateway['title'] = $order['payment_title'];
                $gateway['count']++;
                $gateway['total'] = bcadd($gateway['total'], Text::decimal($order['total'] ?? null), 8);
                $gateways[$id] = $gateway;
                foreach ($order['lines'] as $line) {
                    $quantity += $line['qty'];
                    $price = Text::decimal($products[$line['variation'] ?: $line['product']]['price'] ?? null);
                    if (bccomp($price, '0', 8) > 0) {
                        $discount = bcsub(bcmul($price, (string) $line['qty'], 8), $line['subtotal'], 8);
                        if (bccomp($discount, '0', 8) > 0) {
                            $totals['sale_discount'] = bcadd($totals['sale_discount'], $discount, 8);
                        }
                    }
                }
            }
        }
        $totals['net'] = bcsub(bcsub($totals['total'], $totals['shipping_total'], 8), $totals['tax'], 8);
        uasort($gateways, static fn(array $a, array $b): int => bccomp($b['total'], $a['total'], 8));

        return ['totals' => $totals, 'orders' => $orders, 'quantity' => $quantity, 'gateways' => $gateways, 'methods' => $availableMethods];
    }

    public function products(string $from, string $to, array $selected, string $sort): array
    {
        $groups = $ids = [];
        $selected = array_fill_keys($selected, true);
        foreach ($this->woo->reportBatches($from, $to, $this->statuses, true) as $batch) {
            foreach ($batch as $order) {
                foreach ($order['lines'] as $line) {
                    if ($selected !== [] && !isset($selected[$line['product']])) {
                        continue;
                    }
                    $key = $line['product'] . ':' . $line['variation'];
                    $group = $groups[$key] ?? ['qty' => 0, 'date' => ''];
                    $qty = $group['qty'] + $line['qty'];
                    if ($order['date_utc'] >= $group['date']) {
                        $group = [...$line, 'date' => $order['date_utc']];
                    }
                    $group['qty'] = $qty;
                    $groups[$key] = $group;
                    $ids[$line['product']] = $line['product'];
                    $ids[$line['variation']] = $line['variation'];
                }
            }
        }
        $products = $this->woo->products($ids);
        $images = $this->woo->images(array_column($products, 'image'));
        foreach ($groups as &$group) {
            $product = $products[$group['product']] ?? [];
            $group['name'] = $product['title'] ?? $group['name'];
            $image = $images[$products[$group['variation']]['image'] ?? 0] ?? $images[$product['image'] ?? 0] ?? null;
            $group['image'] = $image ?? '';
        }
        unset($group);
        usort($groups, static fn(array $a, array $b): int => match ($sort) {
            'date' => [$b['date'], $b['qty']] <=> [$a['date'], $a['qty']],
            'product' => [$a['name'], $a['product'], -$a['qty']] <=> [$b['name'], $b['product'], -$b['qty']],
            default => [$b['qty'], $b['date']] <=> [$a['qty'], $a['date']],
        });

        return $groups;
    }
}
