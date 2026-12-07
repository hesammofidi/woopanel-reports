<?php

declare(strict_types=1);

namespace WooPanelReports;

final class GatewayFees
{
    private const DEFAULTS = ['fee' => '0', 'tax' => '0', 'discount' => '0'];

    public function rates(string $gateway): array
    {
        return $gateway === '' ? self::DEFAULTS : (array) get_option(self::key($gateway), []) + self::DEFAULTS;
    }

    public function save(string $gateway, string $fee, string $tax, ?string $discount = null): void
    {
        $rates = ['fee' => self::validate($fee), 'tax' => self::validate($tax)];
        $rates['discount'] = $discount === null ? $this->rates($gateway)['discount'] : self::validate($discount, true);
        $key = self::key($gateway);
        if (!update_option($key, $rates, false) && get_option($key) !== $rates) {
            throw new \RuntimeException('ذخیرهٔ کارمزد درگاه ممکن نشد.');
        }
    }

    public function calculate(string $gateway, string $gross): array
    {
        $rates = $this->rates($gateway);
        $fee = bcdiv(bcmul($gross, $rates['fee'], 12), '100', 8);
        $tax = bcdiv(bcmul($fee, $rates['tax'], 12), '100', 8);
        $net = bcsub(bcsub($gross, $fee, 8), $tax, 8);
        return ['fee_rate' => $rates['fee'], 'fee_tax_rate' => $rates['tax'], 'fee' => $fee,
            'fee_tax' => $tax, 'net_after_fees' => $net, 'net_percent' => self::percentage($net, $gross)];
    }

    public static function percentage(string $part, string $total): string
    {
        return bccomp($total, '0', 8) === 0 ? '0.00' : Text::round(bcdiv(bcmul($part, '100', 8), $total, 6), 2);
    }

    private static function validate(string $value, bool $isDiscount = false): string
    {
        $value = str_replace('٫', '.', Text::digits(trim($value)));
        if (!preg_match('/^\d{1,3}(?:\.\d{1,4})?$/D', $value) || bccomp($value, '100', 4) > ($isDiscount ? -1 : 0)) {
            throw new \InvalidArgumentException($isDiscount
                ? 'درصد تخفیف باید از صفر تا کمتر از ۱۰۰ و حداکثر چهار رقم اعشار باشد.'
                : 'درصد کارمزد و مالیات باید بین صفر و ۱۰۰ و حداکثر چهار رقم اعشار باشد.');
        }
        $value = bcadd($value, '0', 4);

        return rtrim(rtrim($value, '0'), '.');
    }

    private static function key(string $gateway): string
    {
        return 'woopanel_reports_fee_' . hash('sha256', $gateway);
    }
}
