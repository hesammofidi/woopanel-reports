<?php

declare(strict_types=1);

namespace WooPanelInvoices;

use DateTimeZone;
use DOMDocument;
use DOMElement;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

final class WorkbookUpdate
{
    private const LIMIT = 10485760;
    private const OPTION = 'woopanel_latest_orders_xlsx';
    private const INVALID = 'ساختار فایل اکسل معتبر نیست. فایل اصلی سفارش‌ها یا خروجی WooPanel را انتخاب کنید.';

    public static function savedInfo(): ?string
    {
        global $wpdb;
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->options} WHERE option_name = %s", self::OPTION
        ));
        return $exists ? (string) get_option(self::OPTION . '_saved_at', '') : null;
    }

    public static function download(string $source, array $upload, WooRepository $woo, DateTimeZone $zone,
        int $from = 0, bool $print = false, bool $preview = false): array
    {
        global $wpdb;
        $lock = hash('sha256', $wpdb->options . self::OPTION);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) {
            throw new RuntimeException('فایل سفارش‌ها در حال به‌روزرسانی است. دوباره تلاش کنید.');
        }
        try {
            if (in_array($source, ['latest', 'saved'], true)) {
                $input = base64_decode((string) get_option(self::OPTION, ''), true);
                if (!$input) {
                    throw new InvalidArgumentException('فایل ذخیره‌شده‌ای وجود ندارد. ابتدا اکسل سفارش‌ها را بارگذاری کنید.');
                }
                if ($source === 'saved') {
                    return ['file' => $input, 'ids' => [], 'range' => ''];
                }
            } elseif ($source === 'upload' && ($upload['error'] ?? null) === UPLOAD_ERR_OK
                && is_string($upload['tmp_name'] ?? null) && is_uploaded_file($upload['tmp_name'])
                && is_string($upload['name'] ?? null) && strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)) === 'xlsx') {
                $input = file_get_contents($upload['tmp_name'], false, null, 0, self::LIMIT + 1);
            } else {
                throw new InvalidArgumentException('یک فایل اکسل با پسوند xlsx انتخاب کنید.');
            }
            if (!$input || strlen($input) > self::LIMIT) {
                throw new InvalidArgumentException('فایل اکسل باید سالم و حداکثر ۱۰ مگابایت باشد.');
            }
            $ids = [];
            $range = '';
            $output = self::append($input, $woo, $zone, $from, $print, $ids, $range, $preview);
            if ($preview) {
                return ['file' => $input, 'ids' => $ids, 'range' => ''];
            }
            if (strlen($output) > self::LIMIT) {
                throw new RuntimeException('حجم فایل نهایی از ۱۰ مگابایت بیشتر است.');
            }
            $encoded = base64_encode($output);
            if (!update_option(self::OPTION, $encoded, false) && get_option(self::OPTION) !== $encoded) {
                throw new RuntimeException('ذخیرهٔ آخرین اکسل انجام نشد.');
            }
            update_option(self::OPTION . '_saved_at', gmdate('Y-m-d H:i:s'), false);
            return ['file' => $output, 'ids' => $ids, 'range' => $range];
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    public static function append(string $input, WooRepository $woo, DateTimeZone $zone, int $from = 0,
        bool $print = false, array &$ids = [], string &$range = '', bool $preview = false): string
    {
        $file = tempnam(sys_get_temp_dir(), 'woopanel-update-');
        if ($file === false) {
            throw new RuntimeException('مسیر موقت اکسل در دسترس نیست.');
        }
        try {
            if (file_put_contents($file, $input) !== strlen($input)) {
                throw new RuntimeException('خواندن فایل اکسل ممکن نشد.');
            }
            $zip = new ZipArchive();
            if ($zip->open($file, ZipArchive::CHECKCONS) !== true) {
                throw new InvalidArgumentException(self::INVALID);
            }
            try {
                self::validateArchive($zip);
                $sheet = self::xml($zip, 'xl/worksheets/sheet1.xml');
                $strings = [];
                if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                    $shared = self::xml($zip, 'xl/sharedStrings.xml');
                    foreach ($shared->getElementsByTagNameNS(OrderWorkbook::NS, 'si') as $entry) {
                        $strings[] = $entry->textContent;
                    }
                    unset($shared);
                }
                $data = $sheet->getElementsByTagNameNS(OrderWorkbook::NS, 'sheetData')->item(0);
                if (!$data instanceof DOMElement) {
                    throw new InvalidArgumentException(self::INVALID);
                }
                [$last, $number, $styles, $remaining, $converted, $existingNumbers] = self::inspect($data, $strings);
                $first = $from ?: $number + 1;
                $orders = [];
                $numbers = [];
                foreach ($woo->processingFrom($first) as $order) {
                    if ($print) {
                        $ids[] = $order['id'];
                    }
                    $key = (int) Text::digits((string) $order['number']);
                    if (!$preview && !isset($existingNumbers[$key])) {
                        $orders[] = $order;
                        $numbers[] = $key;
                    }
                }
                if ($preview) {
                    return $input;
                }
                if ($numbers !== []) {
                    $range = min($numbers) . '-' . max($numbers);
                }
                $new = OrderWorkbook::rows($orders, $zone, $last + 1, $styles);
                if ($new === '' && !$converted) {
                    return $input;
                }
                $fragment = $sheet->createDocumentFragment();
                if ($new !== '' && !$fragment->appendXML($new)) {
                    throw new RuntimeException('افزودن سفارش‌ها به اکسل ممکن نشد.');
                }
                $count = $fragment->childNodes->length;
                if ($last + $count > 1048576) {
                    throw new InvalidArgumentException('تعداد ردیف‌ها از ظرفیت شیت اکسل بیشتر است.');
                }
                $next = reset($remaining);
                for ($index = $last + 1; $index <= $last + $count; $index++) {
                    $row = $fragment->firstChild;
                    $existing = $remaining[$index] ?? null;
                    if (!$existing) {
                        $data->insertBefore($row, $next ?: null);
                        continue;
                    }
                    foreach (iterator_to_array($existing->childNodes) as $cell) {
                        if ($cell instanceof DOMElement && preg_match('/^[A-Q]\d+$/D', $cell->getAttribute('r'))) {
                            $existing->removeChild($cell);
                        }
                    }
                    while ($row->lastChild) {
                        $existing->insertBefore($row->lastChild, $existing->firstChild);
                    }
                    $fragment->removeChild($row);
                    $next = next($remaining);
                }
                foreach (['dimension', 'autoFilter'] as $name) {
                    $element = $sheet->getElementsByTagNameNS(OrderWorkbook::NS, $name)->item(0);
                    if ($element && preg_match('/^(A1:[A-Z]+)(\d+)$/D', $element->getAttribute('ref'), $match)) {
                        $element->setAttribute('ref', $match[1] . max((int) $match[2], $last + $count));
                    }
                }
                if (!$zip->addFromString('xl/worksheets/sheet1.xml', $sheet->saveXML())) {
                    throw new RuntimeException('ذخیرهٔ شیت سفارش‌ها ممکن نشد.');
                }
            } finally {
                $closed = $zip->close();
            }
            $output = $closed ? file_get_contents($file) : false;
            if (!$output) {
                throw new RuntimeException('خروجی اکسل آماده نشد.');
            }
            return $output;
        } finally {
            unlink($file);
        }
    }

    private static function validateArchive(ZipArchive $zip): void
    {
        $size = 0;
        if ($zip->numFiles > 100) {
            throw new InvalidArgumentException(self::INVALID);
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $part = $zip->statIndex($i);
            $name = $part['name'];
            $size += $part['size'];
            if ($size > 33554432 || !preg_match('~^(?:[a-zA-Z0-9_./\[\]-]+\.(?:xml|rels)|xl/printerSettings/printerSettings[1-3]\.bin)$~D', $name)
                || str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, 'externalLinks')) {
                throw new InvalidArgumentException(self::INVALID);
            }
            if (str_ends_with($name, '.rels')) {
                foreach (self::xml($zip, $name)->getElementsByTagName('Relationship') as $link) {
                    if (strcasecmp($link->getAttribute('TargetMode'), 'External') !== 0) {
                        continue;
                    }
                    $type = basename($link->getAttribute('Type'));
                    $scheme = strtolower((string) parse_url($link->getAttribute('Target'), PHP_URL_SCHEME));
                    if (!(($type === 'hyperlink' && in_array($scheme, ['mailto', 'https'], true))
                        || ($type === 'externalLinkPath' && $scheme === 'https'))) {
                        throw new InvalidArgumentException(self::INVALID);
                    }
                }
            }
        }
        $book = self::xml($zip, 'xl/workbook.xml');
        $names = [];
        $links = [];
        foreach (self::xml($zip, 'xl/_rels/workbook.xml.rels')->getElementsByTagName('Relationship') as $link) {
            $links[$link->getAttribute('Id')] = $link->getAttribute('Target');
        }
        foreach ($book->getElementsByTagNameNS(OrderWorkbook::NS, 'sheet') as $sheet) {
            $names[] = $sheet->getAttribute('name');
            $id = $sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
            $path = 'worksheets/sheet' . count($names) . '.xml';
            if (!in_array($links[$id] ?? '', [$path, '/xl/' . $path], true) || $zip->locateName('xl/' . $path) === false) {
                throw new InvalidArgumentException(self::INVALID);
            }
        }
        if ($names !== ['sefaresh'] && $names !== ['sefaresh', 'پرینت', 'خیاط']) {
            throw new InvalidArgumentException('نام یا تعداد شیت‌های اکسل با قالب سفارش‌ها مطابقت ندارد.');
        }
    }

    private static function xml(ZipArchive $zip, string $name): DOMDocument
    {
        $xml = $zip->getFromName($name);
        $doc = new DOMDocument();
        if (!$xml || str_contains($xml, '<!DOCTYPE') || !$doc->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            || $doc->doctype) {
            throw new InvalidArgumentException(self::INVALID);
        }
        return $doc;
    }

    private static function inspect(DOMElement $data, array $strings): array
    {
        $last = 0;
        $number = '';
        $styles = array_fill(0, 17, 0);
        $remaining = [];
        $previous = 0;
        $converted = false;
        $numbers = [];
        foreach ($data->getElementsByTagNameNS(OrderWorkbook::NS, 'row') as $row) {
            $index = (int) $row->getAttribute('r');
            if ($index <= $previous || $index > 1048576) {
                throw new InvalidArgumentException(self::INVALID);
            }
            $previous = $index;
            $cells = [];
            $rowStyles = $styles;
            foreach ($row->getElementsByTagNameNS(OrderWorkbook::NS, 'c') as $cell) {
                $ref = $cell->getAttribute('r');
                if (!preg_match('/^([A-Z]+)' . $index . '$/D', $ref, $match)) {
                    throw new InvalidArgumentException(self::INVALID);
                }
                $col = $match[1];
                if ($index !== 1 && (strlen($col) !== 1 || $col > 'Q')) {
                    continue;
                }
                if ($index !== 1) {
                    $rowStyles[ord($col) - 65] = (int) $cell->getAttribute('s');
                }
                $value = $cell->getAttribute('t') === 'inlineStr' ? $cell->textContent
                    : ($cell->getElementsByTagNameNS(OrderWorkbook::NS, 'v')->item(0)?->textContent ?? '');
                if ($cell->getAttribute('t') === 's') {
                    $value = $strings[$value] ?? throw new InvalidArgumentException(self::INVALID);
                }
                if ($index > 1 && $col === 'L' && $cell->hasAttribute('t')
                    && in_array(strtolower(trim($value)), ['true', 'false', '1', '0'], true)) {
                    $value = in_array(strtolower(trim($value)), ['1', 'true'], true) ? '1' : '0';
                    $cell->removeAttribute('t');
                    $cell->textContent = '';
                    $cell->appendChild($data->ownerDocument->createElementNS(OrderWorkbook::NS, 'v', $value));
                    $converted = true;
                }
                if (trim($value) !== '') {
                    $cells[$col] = trim($value);
                }
            }
            if ($index === 1) {
                $headers = array_combine(range('A', 'Q'), array_map('trim', OrderWorkbook::HEADERS));
                $inventory = ['S' => 'نام کار', 'T' => 'موجودی کل', 'U' => 'تعداد سفارش', 'V' => 'باقی مانده'];
                if ($cells !== $headers && $cells !== $headers + $inventory) {
                    throw new InvalidArgumentException('ستون‌های اکسل با قالب سفارش‌ها مطابقت ندارند.');
                }
            } elseif ($cells !== []) {
                $last = $index;
                $number = Text::digits($cells['B'] ?? '');
                if (ctype_digit($number)) {
                    $numbers[(int) $number] = true;
                }
                $styles = $rowStyles;
                $remaining = [];
            } else {
                $remaining[$index] = $row;
            }
        }
        if ($last === 0 || !preg_match('/^\d+$/D', $number) || (int) $number <= 0
            || (string) (int) $number !== ltrim($number, '0')) {
            throw new InvalidArgumentException('شمارهٔ آخرین سفارش در ستون B معتبر نیست.');
        }
        return [$last, (int) $number, $styles, $remaining, $converted, $numbers];
    }
}
