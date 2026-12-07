<?php

declare(strict_types=1);

namespace WooPanel;

use WC_Cart;
use WC_Order;
use WP_REST_Request;
use WooPanelReports\GatewayFees;

final class GatewayDiscount
{
    private const CODE = 'woopanel-gateway-discount';
    private const LABEL = 'تخفیف درگاه پرداخت';
    private const SESSION = 'woopanel_block_payment_method';
    private const ORDER_META = '_woopanel_discount_gateway';
    private ?WP_REST_Request $storeRequest = null;
    private string $activeRate = '0';

    public function register(): void
    {
        add_filter('rest_request_before_callbacks', $this->captureRequest(...), 10, 3);
        $registerBlocks = static function (): void {
            woocommerce_store_api_register_update_callback([
                'namespace' => self::CODE,
                'callback' => static function (array $data): void {
                    $method = $data['method'] ?? '';
                    WC()->session->set(self::SESSION, is_string($method) ? sanitize_text_field($method) : '');
                },
            ]);
        };
        if (did_action('woocommerce_blocks_loaded')) {
            $registerBlocks();
        } else {
            add_action('woocommerce_blocks_loaded', $registerBlocks);
        }
        add_action('woocommerce_before_calculate_totals', $this->apply(...), 99);
        add_filter('woocommerce_get_shop_coupon_data', $this->coupon(...), 10, 2);
        add_filter('woocommerce_cart_totals_coupon_label', static fn(string $label, \WC_Coupon $coupon): string =>
            $coupon->get_code() === self::CODE ? self::LABEL : $label, 10, 2);
        add_filter('woocommerce_cart_totals_coupon_html', static fn(string $html, \WC_Coupon $coupon, string $amount): string =>
            $coupon->get_code() === self::CODE ? $amount : $html, 10, 3);
        add_filter('woocommerce_gateway_title', $this->title(...), 10, 2);
        add_action('wp_enqueue_scripts', $this->enqueue(...), 30);
        add_action('woocommerce_checkout_create_order', $this->record(...));
        add_action('woocommerce_store_api_checkout_update_order_from_request', $this->record(...));
        add_action('woocommerce_before_pay_action', static fn(WC_Order $order) =>
            add_filter('woocommerce_available_payment_gateways', static fn(array $gateways): array => self::matchedGateways($gateways, $order)));
        add_filter('woocommerce_available_payment_gateways', static function (array $gateways): array {
            if (!is_wc_endpoint_url('order-pay')) {
                return $gateways;
            }
            $order = wc_get_order(absint(get_query_var('order-pay')));
            return $order instanceof WC_Order ? self::matchedGateways($gateways, $order) : $gateways;
        });
    }

    public function captureRequest(mixed $response, array $handler, WP_REST_Request $request): mixed
    {
        if (preg_match('~^/wc/store/v[0-9]+/(?:cart|checkout)(?:/|$)~', $request->get_route())) {
            $this->storeRequest = $request;
        }

        return $response;
    }

    public function apply(WC_Cart $cart): void
    {
        $codes = array_values(array_diff($cart->get_applied_coupons(), [self::CODE]));
        $this->activeRate = '0';
        $method = $this->chosenMethod();
        $rate = $this->rate($method);
        if ((float) $rate > 0) {
            $gateway = WC()->payment_gateways()->payment_gateways()[$method] ?? null;
            if ($gateway && $gateway->enabled === 'yes' && $gateway->is_available()) {
                $this->activeRate = $rate;
            }
        }
        if ((float) $this->activeRate > 0) {
            foreach ($codes as $code) {
                if ((new \WC_Coupon($code))->get_individual_use()) {
                    $this->activeRate = '0';
                    break;
                }
            }
        }
        if ((float) $this->activeRate > 0) {
            $codes[] = self::CODE;
        }
        if ($cart->get_applied_coupons() !== $codes) {
            $cart->set_applied_coupons($codes);
        }
    }

    public function coupon(mixed $data, mixed $code): mixed
    {
        if ($data || $code !== self::CODE || (float) $this->activeRate <= 0) {
            return $data;
        }

        return ['discount_type' => 'percent', 'amount' => $this->activeRate, 'virtual' => true];
    }

    public function title(string $title, string $method): string
    {
        $ajax = $_GET['wc-ajax'] ?? '';
        if ($ajax !== 'update_order_review' && ($ajax !== '' || !is_checkout() || is_wc_endpoint_url())) {
            return $title;
        }
        $rate = $this->rate($method);

        return (float) $rate > 0 ? $title . ' — ' . esc_html($rate . '٪ تخفیف') : $title;
    }

    public function enqueue(): void
    {
        if (!is_checkout() || is_wc_endpoint_url()) {
            return;
        }
        $offers = [];
        foreach (WC()->payment_gateways()->payment_gateways() as $id => $gateway) {
            $rate = $this->rate($id);
            if ($gateway->enabled === 'yes' && (float) $rate > 0) {
                $offers[$id] = wp_strip_all_tags($gateway->get_title()) . ' — ' . $rate . '٪ تخفیف';
            }
        }
        if (wp_script_is('wc-checkout', 'enqueued')) {
            wp_enqueue_script('woopanel-gateway-discount-classic', Hub::assets() . 'gateway-discount-classic.js',
                ['wc-checkout'], Hub::VERSION, true);
        }
        add_action('wp_footer', static function () use ($offers): void {
            if (wp_script_is('wc-blocks-checkout', 'registered') && wp_script_is('wc-blocks-data-store', 'registered')) {
                $handle = 'woopanel-gateway-discount-block';
                wp_enqueue_script($handle, Hub::assets() . 'gateway-discount-block.js',
                    ['wp-data', 'wc-blocks-data-store', 'wc-blocks-checkout'], Hub::VERSION, true);
                wp_localize_script($handle, 'wooPanelGatewayDiscount', ['code' => self::CODE, 'label' => self::LABEL, 'offers' => $offers]);
            }
        }, 5);
    }

    public function record(WC_Order $order): void
    {
        if (in_array(self::CODE, $order->get_coupon_codes(), true)) {
            $order->update_meta_data(self::ORDER_META, $order->get_payment_method());
        } else {
            $order->delete_meta_data(self::ORDER_META);
        }
    }

    private function chosenMethod(): string
    {
        if (!WC()->session) {
            return '';
        }
        if ($this->storeRequest) {
            if (str_ends_with($this->storeRequest->get_route(), '/checkout')) {
                $method = $this->storeRequest->get_param('payment_method');
                if (is_string($method) && $this->storeRequest->get_method() !== 'GET') {
                    return $method;
                }
            }

            return (string) WC()->session->get(self::SESSION, '');
        }
        if ((is_checkout() && !is_wc_endpoint_url()) || in_array($_GET['wc-ajax'] ?? '', ['update_order_review', 'checkout'], true)) {
            return (string) WC()->session->get('chosen_payment_method', '');
        }

        return '';
    }

    private function rate(string $method): string
    {
        return (new GatewayFees())->rates($method)['discount'];
    }

    private static function matchedGateways(array $gateways, WC_Order $order): array
    {
        $method = (string) $order->get_meta(self::ORDER_META);

        return $method === '' ? $gateways : array_intersect_key($gateways, [$method => true]);
    }
}
