<?php

namespace App\Support\Invoices;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * A seller's invoice in any Excel layout: finds the header row on any sheet, matches the columns we
 * need by their header text (EN / RU / AZ / DE), and returns the data for a review screen where the
 * user sees what was taken from where, fills in what was not found and confirms. Never refuses a
 * file for its layout; a field that is not found is simply reported as missing.
 */
class AnyInvoiceSheet
{
    /** field => [label, required] in the order of the review table */
    public const FIELDS = [
        'proforma' => ['Proforma №', false],
        'line_no' => ['№', false],
        'product_code' => ['Product Code', false],
        'description' => ['Description', true],
        'hs_code' => ['HS Code', false],
        'quantity' => ['Quantity', true],
        'uom' => ['UOM', false],
        'unit_price' => ['Unit Price', true],
        'total' => ['Total', true],
    ];

    /** Header words per field (normalised: lower case, letters and digits only). Short ones match only exactly. */
    private const SYNONYMS = [
        'proforma' => ['proforma', 'proformano', 'proformanr', 'proformanumber', 'invoiceno', 'invoicenumber', 'orderno', 'ordernumber', 'auftrag', 'заказ', 'счет', 'счёт', 'инвойс', 'sifariş', 'faktura'],
        'line_no' => ['n', 'no', 'nr', 'nо', 'pos', 'position', 'item', 'itemno', 'line', 'lineno', 'sıra', 'sira', 'поз', 'пп', '№', 'npp'],
        'product_code' => ['productcode', 'code', 'article', 'articleno', 'artno', 'artnr', 'artikel', 'artikelnr', 'sku', 'partno', 'partnumber', 'material', 'materialno', 'reference', 'ref', 'refno', 'kod', 'артикул', 'код', 'кодтовара'],
        'description' => ['description', 'descriptionofgoods', 'product', 'productname', 'goods', 'name', 'itemdescription', 'designation', 'bezeichnung', 'beschreibung', 'наименование', 'описание', 'товар', 'məhsul', 'mehsul', 'malınadı', 'adı'],
        'hs_code' => ['hs', 'hscode', 'hts', 'htscode', 'customscode', 'customstariff', 'tariff', 'taric', 'cn', 'cncode', 'zolltarif', 'тнвэд', 'кодтнвэд', 'gtip', 'gömrükkodu'],
        'quantity' => ['quantity', 'qty', 'qnty', 'quant', 'menge', 'количество', 'колво', 'кол', 'miqdar', 'miqdarı', 'say'],
        'uom' => ['uom', 'unit', 'units', 'um', 'unitofmeasure', 'measure', 'einheit', 'me', 'едизм', 'ед', 'единица', 'vahid', 'ölçüvahidi', 'ölçü'],
        'unit_price' => ['unitprice', 'price', 'priceperunit', 'unitcost', 'rate', 'preis', 'einzelpreis', 'цена', 'ценазаед', 'qiymət', 'qiymet', 'vahidqiyməti'],
        'total' => ['total', 'amount', 'totalprice', 'totalamount', 'sum', 'value', 'linetotal', 'betrag', 'gesamt', 'gesamtpreis', 'сумма', 'стоимость', 'итого', 'məbləğ', 'mebleg', 'cəm'],
    ];

    private const TOTAL_WORDS = ['total', 'subtotal', 'grandtotal', 'итого', 'всего', 'cəmi', 'cemi', 'yekun', 'gesamt', 'summe', 'sum'];

    private const CURRENCIES = ['EUR' => ['eur', '€'], 'USD' => ['usd', '$'], 'RUB' => ['rub', 'rur', '₽', 'руб'], 'AZN' => ['azn', '₼'], 'GBP' => ['gbp', '£'], 'CNY' => ['cny', 'rmb', '¥'], 'TRY' => ['try', '₺']];

    private const MAX_ROWS = 2000;

    private const MAX_COLS = 40;

    /**
     * @return array{sheet: ?string, header_row: ?int, headers: list<string>, raw: list<array{r: int, c: list<mixed>}>,
     *               map: array<string, int>, number: ?string, currency: ?string}
     */
    public static function analyze(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);

        $best = null;
        $first = null;
        foreach ($book->getWorksheetIterator() as $ws) {
            $grid = self::grid($ws);
            if (! $grid) {
                continue;
            }
            $first ??= ['ws' => $ws->getTitle(), 'grid' => $grid];
            foreach (array_slice($grid, 0, 40, true) as $r => $row) {
                $map = self::mapHeader($row);
                $score = count($map) + (isset($map['description']) ? 2 : 0) + (isset($map['quantity']) ? 1 : 0) + (isset($map['total']) || isset($map['unit_price']) ? 1 : 0);
                if (count($map) >= 2 && (! $best || $score > $best['score'])) {
                    $best = ['score' => $score, 'ws' => $ws->getTitle(), 'grid' => $grid, 'row' => $r, 'map' => $map];
                }
            }
        }
        $book->disconnectWorksheets();

        if (! $best && ! $first) {
            return ['sheet' => null, 'header_row' => null, 'headers' => [], 'raw' => [], 'map' => [], 'number' => null, 'currency' => null];
        }

        // no header recognised: every non-empty row of the first sheet, columns chosen by hand
        $grid = $best['grid'] ?? $first['grid'];
        $headerRow = $best['row'] ?? null;
        $map = $best['map'] ?? [];
        $width = 0;
        foreach ($grid as $row) {
            $width = max($width, $row ? max(array_keys($row)) + 1 : 0);
        }
        $width = min($width, self::MAX_COLS);
        $headers = [];
        for ($c = 0; $c < $width; $c++) {
            $label = $headerRow ? trim(self::text($grid[$headerRow][$c] ?? '')) : '';
            $headers[] = Coordinate::stringFromColumnIndex($c + 1).($label !== '' ? ' · '.mb_substr($label, 0, 40) : '');
        }

        $raw = [];
        foreach ($grid as $r => $row) {
            if ($headerRow && $r <= $headerRow) {
                continue;
            }
            $cells = [];
            for ($c = 0; $c < $width; $c++) {
                $cells[] = $row[$c] ?? null;
            }
            if (self::isTotalRow($cells)) {
                continue;
            }
            $raw[] = ['r' => $r, 'c' => $cells];
            if (count($raw) >= 1000) {
                break;
            }
        }

        return [
            'sheet' => $best['ws'] ?? $first['ws'],
            'header_row' => $headerRow,
            'headers' => $headers,
            'raw' => $raw,
            'map' => $map,
            'number' => self::findNumber($grid, $headerRow),
            'currency' => self::findCurrency($grid, $headerRow, $map),
        ];
    }

    /**
     * The review table's rows from the raw cells and the chosen columns (the same rule the screen applies
     * in the browser when a column is changed).
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(array $raw, array $map): array
    {
        $out = [];
        foreach ($raw as $row) {
            $get = fn (string $f) => isset($map[$f]) && $map[$f] !== null && $map[$f] !== '' ? ($row['c'][(int) $map[$f]] ?? null) : null;
            $line = ['row' => $row['r']];
            foreach (array_keys(self::FIELDS) as $f) {
                $v = $get($f);
                $line[$f] = in_array($f, ['proforma', 'product_code', 'hs_code', 'line_no'], true) ? SupplierInvoiceSheet::code($v) : (is_string($v) ? trim($v) : ($v ?? ''));
            }
            if (trim((string) $line['description']) === '' && trim((string) $line['quantity']) === '') {
                continue;   // a heading, a note or the totals at the bottom
            }
            $out[] = $line;
        }

        return $out;
    }

    /**
     * Confirmed rows -> invoices by number. Missing totals or prices are derived; what cannot be is reported
     * per row (keyed by the Excel row number, or the position when the row was added by hand).
     *
     * @return array{invoices: array<string, list<array>>, errors: array<int, string>}
     */
    public static function finalize(array $rows, ?string $defaultNumber): array
    {
        $invoices = [];
        $errors = [];
        foreach (array_values($rows) as $i => $r) {
            if (! is_array($r)) {
                continue;
            }
            $key = (int) ($r['row'] ?? 0) ?: $i + 1;
            $description = trim((string) ($r['description'] ?? ''));
            $qty = parse_number($r['quantity'] ?? null);
            $price = parse_number($r['unit_price'] ?? null);
            $total = parse_number($r['total'] ?? null);
            if ($description === '' && $qty === null && $price === null && $total === null) {
                continue;
            }
            if ($total === null && $qty !== null && $price !== null) {
                $total = round($qty * $price, 2);
            }
            if ($price === null && $total !== null && $qty) {
                $price = round($total / $qty, 4);
            }
            $number = trim((string) ($r['proforma'] ?? '')) ?: trim((string) $defaultNumber);

            $problems = [];
            if ($number === '') {
                $problems[] = __('Proforma nömrəsi yoxdur — yuxarıda yazın');
            }
            if ($description === '') {
                $problems[] = __('Description boşdur');
            }
            if ($qty === null || $qty <= 0) {
                $problems[] = __('Quantity müsbət rəqəm olmalıdır');
            }
            if ($price === null || $price < 0) {
                $problems[] = __('Unit Price rəqəm olmalıdır');
            }
            if ($total === null) {
                $problems[] = __('Total boşdur');
            } elseif ($qty !== null && $price !== null && abs($qty * $price - $total) > max(0.05, abs($total) * 0.005)) {
                $problems[] = 'Total ('.num($total).') Quantity × Unit Price ('.num($qty * $price).__(') ilə uyğun gəlmir');
            }
            if ($problems) {
                $errors[$key] = implode('; ', $problems);

                continue;
            }
            $invoices[$number][] = [
                'line_no' => (int) (parse_number($r['line_no'] ?? null) ?: count($invoices[$number] ?? []) + 1),
                'product_code' => mb_substr(trim((string) ($r['product_code'] ?? '')), 0, 64) ?: null,
                'description' => mb_substr($description, 0, 255),
                'hs_code' => mb_substr(trim((string) ($r['hs_code'] ?? '')), 0, 20) ?: null,
                'quantity' => round($qty, 3),
                'uom' => mb_substr(trim((string) ($r['uom'] ?? '')), 0, 16) ?: null,
                'unit_price' => round($price, 4),
                'total' => round($total, 2),
            ];
        }
        if (! $invoices && ! $errors) {
            $errors[0] = __('Heç bir məhsul sətri yoxdur.');
        }

        return ['invoices' => $invoices, 'errors' => $errors];
    }

    /** @return array<int, array<int, mixed>> row number => [column index => value], empty cells left out */
    private static function grid(Worksheet $ws): array
    {
        $grid = [];
        $maxRow = min($ws->getHighestDataRow(), self::MAX_ROWS);
        $maxCol = min(Coordinate::columnIndexFromString($ws->getHighestDataColumn()), self::MAX_COLS);
        for ($r = 1; $r <= $maxRow; $r++) {
            for ($c = 1; $c <= $maxCol; $c++) {
                if (! $ws->cellExists([$c, $r])) {
                    continue;
                }
                $cell = $ws->getCell([$c, $r]);
                $v = $cell->getValue();
                if ($cell->isFormula()) {
                    try {
                        $v = $cell->getCalculatedValue();
                    } catch (\Throwable) {
                        $v = $cell->getOldCalculatedValue();   // e.g. a link to another workbook: the value Excel saved
                    }
                }
                if ($v instanceof RichText) {
                    $v = $v->getPlainText();
                }
                if (is_string($v)) {
                    $v = trim($v);
                    if (str_starts_with($v, '#')) {
                        $v = '';   // #REF!, #N/A
                    }
                }
                if ($v === null || $v === '') {
                    continue;
                }
                $grid[$r][$c - 1] = is_bool($v) ? ($v ? 1 : 0) : $v;
            }
        }

        return $grid;
    }

    /** @return array<string, int> field => column index; the leftmost column wins */
    private static function mapHeader(array $row): array
    {
        $map = [];
        ksort($row);
        foreach ($row as $col => $value) {
            if (! is_string($value)) {
                continue;
            }
            $n = self::norm($value);
            if ($n === '' || mb_strlen($n) > 40) {
                continue;
            }
            $bestField = null;
            $bestScore = 0;
            foreach (self::SYNONYMS as $field => $words) {
                foreach ($words as $w) {
                    $score = $n === $w ? 100 + mb_strlen($w) : (mb_strlen($w) >= 4 && str_contains($n, $w) ? mb_strlen($w) : 0);
                    if ($score > $bestScore) {
                        [$bestScore, $bestField] = [$score, $field];
                    }
                }
            }
            if ($bestField && ! isset($map[$bestField])) {
                $map[$bestField] = $col;
            }
        }

        return $map;
    }

    private static function isTotalRow(array $cells): bool
    {
        foreach ($cells as $v) {
            if (is_string($v) && trim($v) !== '') {
                $n = self::norm($v);
                foreach (self::TOTAL_WORDS as $w) {
                    if (str_starts_with($n, $w)) {
                        return true;
                    }
                }

                return false;   // only the first text cell decides
            }
        }

        return false;
    }

    /** "Proforma No: 10040", or a label cell followed by the number, above the table. */
    private static function findNumber(array $grid, ?int $headerRow): ?string
    {
        $labels = ['proforma', 'invoice', 'rechnung', 'счет', 'счёт', 'инвойс', 'faktura', 'order', 'auftrag'];
        foreach ($grid as $r => $row) {
            if (($headerRow && $r >= $headerRow) || $r > 25) {
                break;
            }
            ksort($row);
            $cols = array_keys($row);
            foreach ($cols as $k => $c) {
                $v = $row[$c];
                if (! is_string($v)) {
                    continue;
                }
                $n = self::norm($v);
                $hit = false;
                foreach ($labels as $l) {
                    if (str_starts_with($n, $l)) {
                        $hit = true;
                        break;
                    }
                }
                if (! $hit || str_contains($n, 'date') || str_contains($n, 'дата') || str_contains($n, 'tarix') || str_contains($n, 'datum')) {
                    continue;
                }
                if (preg_match('/(?:no|nr|number|№|#)\.?\s*:?\s*([A-Za-z0-9][A-Za-z0-9\/\-_.]{1,40})\s*$/iu', $v, $m)) {
                    return $m[1];
                }
                $next = $cols[$k + 1] ?? null;
                if ($next !== null && $next - $c <= 3) {
                    $value = SupplierInvoiceSheet::code($row[$next]);
                    if ($value !== '' && mb_strlen($value) <= 40 && ! preg_match('/^\d{1,2}[.\/-]\d{1,2}[.\/-]\d{2,4}$/', $value)) {
                        return $value;
                    }
                }
            }
        }

        return null;
    }

    private static function findCurrency(array $grid, ?int $headerRow, array $map): ?string
    {
        $texts = [];
        if ($headerRow) {
            foreach (['total', 'unit_price'] as $f) {
                if (isset($map[$f])) {
                    $texts[] = (string) ($grid[$headerRow][$map[$f]] ?? '');
                }
            }
        }
        foreach ($grid as $r => $row) {
            if ($r > ($headerRow ?? 0) + 200) {
                break;
            }
            foreach ($row as $v) {
                if (is_string($v) && mb_strlen($v) <= 60) {
                    $texts[] = $v;
                }
            }
        }
        foreach ($texts as $t) {
            $low = mb_strtolower($t);
            foreach (self::CURRENCIES as $code => $marks) {
                foreach ($marks as $m) {
                    if (mb_strlen($m) === 1 ? str_contains($low, $m) : preg_match('/(?<![a-zа-я])'.preg_quote($m, '/').'(?![a-zа-я])/u', $low)) {
                        return $code;
                    }
                }
            }
        }

        return null;
    }

    private static function norm(string $s): string
    {
        return preg_replace('/[^\p{L}\p{N}%№]/u', '', mb_strtolower($s));
    }

    private static function text(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }
}
