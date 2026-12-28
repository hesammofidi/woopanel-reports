<?php

declare(strict_types=1);

namespace WooPanelInvoices;

use DateTimeZone;
use RuntimeException;
use ZipArchive;

final class OrderWorkbook
{
    public const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    public const HEADERS = [
        'چک', 'row count', ' مانتو', 'نام مشتری', 'مقصد', 'آدرس', 'ایمیل', ' تلفن', ' کد پستی',
        "توضیحات\n (سایز یا قد سفارشی)", 'قیمت', 'هزینه پست', 'تاریخ سفارش', 'شماره کارت', ' بسته بندی', 'تاریخ ارسال', 'غیره',
    ];
    private const HEADER_STYLES = [50, 51, 50, 52, 53, 54, 55, 56, 57, 54, 54, 50, 54, 58, 54, 54, 50];
    private const WIDTHS = [6, 12.89, 101.33, 46.44, 26.89, 156.66, 19.33, 21.66, 21.66, 18, 10, 9.55, 21, 10.66, 12, 12.11, 11];

    public static function render(string $root, array $orders, DateTimeZone $zone): string
    {
        $file = tempnam(sys_get_temp_dir(), 'woopanel-xlsx-');
        if ($file === false) {
            throw new RuntimeException('مسیر موقت تولید اکسل در دسترس نیست.');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($file, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('ساخت فایل اکسل ممکن نشد.');
            }
            try {
                $types = self::types();
                $workbook = '<workbook xmlns="' . self::NS . '" xmlns:r="' . self::REL . '">'
                    . '<sheets><sheet name="sefaresh" sheetId="1" r:id="rId1"/></sheets></workbook>';
                $parts = [
                    '[Content_Types].xml' => $types,
                    '_rels/.rels' => self::relationships(['officeDocument' => 'xl/workbook.xml']),
                    'xl/workbook.xml' => $workbook,
                    'xl/_rels/workbook.xml.rels' => self::relationships([
                        'worksheet' => 'worksheets/sheet1.xml', 'styles' => 'styles.xml', 'theme' => 'theme/theme1.xml',
                    ]),
                    'xl/worksheets/sheet1.xml' => self::sheet($orders, $zone),
                ];
                foreach ($parts as $name => $xml) {
                    if (!$zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8"?>' . $xml)) {
                        throw new RuntimeException('نوشتن شیت سفارش‌ها ممکن نشد.');
                    }
                }
                if (!$zip->addFile($root . '/assets/order-sheet-styles.xml', 'xl/styles.xml')
                    || !$zip->addFile($root . '/assets/order-sheet-theme.xml', 'xl/theme/theme1.xml')) {
                    throw new RuntimeException('قالب اکسل سفارش‌ها در دسترس نیست.');
                }
            } finally {
                $closed = $zip->close();
            }
            $data = $closed ? file_get_contents($file) : false;
            if ($data === false) {
                throw new RuntimeException('خروجی اکسل آماده نشد.');
            }

            return $data;
        } finally {
            unlink($file);
        }
    }

    private static function sheet(array $orders, DateTimeZone $zone): string
    {
        $lastRow = 1;
        foreach ($orders as $order) {
            $lastRow += max(1, count($order['lines']));
        }
        $xml = '<worksheet xmlns="' . self::NS . '"><dimension ref="A1:Q' . $lastRow . '"/>'
            . '<sheetViews><sheetView rightToLeft="1" workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="30"/><cols>';
        foreach (self::WIDTHS as $index => $width) {
            $column = $index + 1;
            $xml .= '<col min="' . $column . '" max="' . $column . '" width="' . $width . '" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData>' . self::row(1, self::HEADERS, self::HEADER_STYLES);
        return $xml . self::rows($orders, $zone, 2) . '</sheetData><autoFilter ref="A1:Q' . $lastRow . '"/></worksheet>';
    }

    public static function rows(iterable $orders, DateTimeZone $zone, int $row, ?array $styles = null): string
    {
        $xml = '';
        $styles ??= [45, 45, 89, 45, 45, 89, 45, 45, 45, 89, 45, 44, 9, 45, 45, 45, 45];
        foreach ($orders as $order) {
            $recipient = $order['recipient'];
            $number = (string) $order['number'];
            $shipping = $order['shipping_cost'];
            $channel = defined('WOOPANEL_BUNDLED_MODULES')
                ? (\WooPanel\Orders::CHANNELS[$order['channel'] ?? 'site'] ?? 'سایت') : 'سایت';
            $items = array_map(static fn(array $line): string => Text::line($line, true) . ' (' . $channel . ')',
                $order['lines']) ?: [''];
            $cells = [
                '', $number, '', Text::name($recipient), $recipient['state'] ?? '',
                self::join($recipient['city'] ?? '', $recipient['address_1'] ?? '', $recipient['address_2'] ?? ''),
                $order['email'], $order['phone'], $recipient['postcode'] ?? '', $order['note'],
                (float) wc_format_decimal((float) $order['total'] - $shipping, wc_get_price_decimals()) / 1000,
                (int) ($shipping > 0 && $order['paid']), Text::date($order['date_utc'], $zone, false), $number, '', '', '',
            ];
            foreach ($items as $item) {
                $cells[2] = $item;
                $xml .= self::row($row++, $cells, $styles);
            }
        }

        return $xml;
    }

    private static function join(string ...$parts): string
    {
        return implode('، ', array_filter($parts, static fn(string $part): bool => trim($part) !== ''));
    }

    private static function row(int $number, array $cells, array $styles): string
    {
        $row = '<row r="' . $number . '"' . ($number === 1 ? ' ht="97.5" customHeight="1"' : '') . '>';
        foreach ($cells as $index => $value) {
            $ref = chr(65 + $index) . $number;
            $row .= '<c r="' . $ref . '" s="' . $styles[$index] . '"';
            $row .= match (true) {
                is_int($value), is_float($value) => '><v>' . $value . '</v></c>',
                default => ' t="inlineStr"><is><t xml:space="preserve">'
                    . htmlspecialchars($value, ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8') . '</t></is></c>',
            };
        }

        return $row . '</row>';
    }

    private static function relationships(array $parts): string
    {
        $xml = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $id = 0;
        foreach ($parts as $type => $target) {
            $xml .= '<Relationship Id="rId' . ++$id . '" Type="' . self::REL . '/' . $type . '" Target="' . $target . '"/>';
        }

        return $xml . '</Relationships>';
    }

    private static function types(): string
    {
        $sheetType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
        return '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="' . $sheetType . 'sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $sheetType . 'worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="' . $sheetType . 'styles+xml"/>'
            . '<Override PartName="/xl/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
            . '</Types>';
    }
}
