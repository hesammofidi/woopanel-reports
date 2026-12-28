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
        $fees = new GatewayFees();
        $totals['gateway_fees'] = $totals['gateway_fee_tax'] = '0';
        foreach ($gateways as $id => &$gateway) {
            $gateway += $fees->calculate((string) $id, $gateway['total']);
            $totals['gateway_fees'] = bcadd($totals['gateway_fees'], $gateway['fee'], 8);
            $totals['gateway_fee_tax'] = bcadd($totals['gateway_fee_tax'], $gateway['fee_tax'], 8);
        }
        unset($gateway);
        $totals['net_after_fees'] = bcsub(bcsub($totals['net'], $totals['gateway_fees'], 8), $totals['gateway_fee_tax'], 8);
        $totals['net_percent'] = GatewayFees::percentage($totals['net_after_fees'], $totals['total']);
        uasort($gateways, static fn(array $a, array $b): int => bccomp($b['total'], $a['total'], 8));

        return ['totals' => $totals, 'orders' => $orders, 'quantity' => $quantity, 'gateways' => $gateways, 'methods' => $availableMethods];
    }

    public function products(string $from, string $to, array $selected, string $sort, int $orderFrom = 0, int $orderTo = 0): array
    {
        $groups = $ids = [];
        $historicalNames = [];
        $latestNames = [];
        $selected = array_fill_keys($selected, true);
        foreach ($this->woo->reportBatches($from, $to, $this->statuses, true, $orderFrom, $orderTo) as $batch) {
            foreach ($batch as $order) {
                foreach ($order['lines'] as $line) {
                    $productId = $line['product'];
                    $variationId = $line['variation'];
                    $name = $line['name'] !== '' ? $line['name'] : 'محصول بدون نام';
                    if ($productId > 0) {
                        $historicalNames[$productId][$name] = true;
                    }
                    if ($selected !== [] && !isset($selected[$productId])) {
                        continue;
                    }
                    $productGroup = $productId > 0 ? (string) $productId : '0:' . $name;
                    if ($productId > 0 && $order['date_utc'] >= ($latestNames[$productId]['date'] ?? '')) {
                        $latestNames[$productId] = ['name' => $name, 'date' => $order['date_utc']];
                    }
                    $key = $variationId . ':' . $productGroup;
                    $group = $groups[$key] ?? ['qty' => 0, 'date' => ''];
                    $qty = $group['qty'] + $line['qty'];
                    if ($order['date_utc'] >= $group['date']) {
                        $group = [...$line, 'name' => $name, 'product_group' => $productGroup, 'date' => $order['date_utc']];
                    }
                    $group['qty'] = $qty;
                    $groups[$key] = $group;
                    $ids[$productId] = $productId;
                    $ids[$variationId] = $variationId;
                }
            }
        }
        $products = $this->woo->products($ids);
        $images = $this->woo->images(array_column($products, 'image'));
        foreach ($groups as &$group) {
            $productId = $group['product'];
            $group['name'] = $products[$productId]['title'] ?? $latestNames[$productId]['name'] ?? $group['name'];
            $variationImage = $products[$group['variation']]['image'] ?? 0;
            $group['image_id'] = isset($images[$variationImage]) ? $variationImage : ($products[$productId]['image'] ?? 0);
            $group['image'] = $images[$group['image_id']] ?? '';
        }
        unset($group);
        $totals = [];
        foreach ($groups as $group) {
            $key = $group['product_group'];
            $totals[$key] = ($totals[$key] ?? 0) + $group['qty'];
        }
        usort($groups, static fn(array $a, array $b): int => match ($sort) {
            'date' => [$b['date'], $b['qty']] <=> [$a['date'], $a['qty']],
            'product' => [-$totals[$a['product_group']], $a['name'], $a['product_group'], -$a['qty'], $a['variation']]
                <=> [-$totals[$b['product_group']], $b['name'], $b['product_group'], -$b['qty'], $b['variation']],
            default => [$b['qty'], $b['date']] <=> [$a['qty'], $a['date']],
        });

        return ['rows' => $groups, 'names' => $historicalNames, 'totals' => $totals];
    }
}
