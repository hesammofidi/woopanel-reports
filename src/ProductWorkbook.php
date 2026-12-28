<?php

declare(strict_types=1);

namespace WooPanelReports;

use DateTimeZone;
use RuntimeException;
use ZipArchive;

final class ProductWorkbook
{
    public static function download(array $rows, DateTimeZone $zone, array $totals = []): never
    {
        if (!class_exists(ZipArchive::class)) {
            wp_die('برای خروجی اکسل، افزونهٔ PHP با نام Zip لازم است.', '', ['response' => 503]);
        }
        $file = tempnam(sys_get_temp_dir(), 'woopanel-products-');
        if ($file === false) {
            throw new RuntimeException('مسیر موقت اکسل در دسترس نیست.');
        }
        try {
            $zip = new ZipArchive();
            if ($zip->open($file, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('ساخت فایل اکسل ممکن نشد.');
            }
            $sheet = self::sheet($rows, $zone, $totals);
            $parts = [
                '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                    . '<Default Extension="xml" ContentType="application/xml"/>'
                    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                    . '</Types>',
                '_rels/.rels' => self::relationship('officeDocument', 'xl/workbook.xml'),
                'xl/_rels/workbook.xml.rels' => self::relationship('worksheet', 'worksheets/sheet1.xml'),
                'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
                    . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                    . '<sheets><sheet name="فروش محصولات" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/worksheets/sheet1.xml' => $sheet,
            ];
            foreach ($parts as $name => $xml) {
                if (!$zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8"?>' . $xml)) {
                    throw new RuntimeException('نوشتن گزارش اکسل ممکن نشد.');
                }
            }
            if (!$zip->close()) {
                throw new RuntimeException('ذخیرهٔ گزارش اکسل ممکن نشد.');
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="product-sales-' . gmdate('Ymd-His') . '.xlsx"');
            readfile($file);
        } finally {
            unlink($file);
        }
        exit;
    }

    private static function relationship(string $type, string $target): string
    {
        return '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/'
            . $type . '" Target="' . $target . '"/></Relationships>';
    }

    private static function sheet(array $rows, DateTimeZone $zone, array $totals): string
    {
        $headers = ['محصول', 'رنگ / سایز', 'تعداد فروش', 'آخرین فروش'];
        $grouped = $totals !== [];
        if ($grouped) {
            $headers[] = 'جمع فروش نوع محصول';
        }
        $xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView rightToLeft="1" workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<cols><col min="1" max="2" width="48" customWidth="1"/><col min="3" max="5" width="26" customWidth="1"/></cols>'
            . '<sheetData>' . self::row(1, $headers);
        foreach ($rows as $index => $row) {
            $cells = [$row['name'], $row['attributes'], $row['qty'], Text::date($row['date'], $zone)];
            if ($grouped) {
                $key = $row['product_group'];
                $cells[] = $totals[$key] ?? '';
                unset($totals[$key]);
            }
            $xml .= self::row($index + 2, $cells);
        }
        $end = count($headers) === 5 ? 'E' : 'D';
        return $xml . '</sheetData><autoFilter ref="A1:' . $end . (count($rows) + 1) . '"/></worksheet>';
    }

    private static function row(int $number, array $cells): string
    {
        $xml = '<row r="' . $number . '">';
        foreach ($cells as $index => $cell) {
            $xml .= '<c r="' . chr(65 + $index) . $number . '"';
            $xml .= is_int($cell) ? '><v>' . $cell . '</v></c>' : ' t="inlineStr"><is><t xml:space="preserve">'
                . htmlspecialchars($cell, ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8') . '</t></is></c>';
        }
        return $xml . '</row>';
    }
}
