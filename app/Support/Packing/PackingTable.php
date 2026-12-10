<?php

namespace App\Support\Packing;

/**
 * A packing list as a table of its own columns (the manufacturer's kept, mapped onto ours by role) — what the AI makes
 * and the user edits. Everything is a string, as written; only the totals are read as numbers.
 */
class PackingTable
{
    public const ROLES = ['no', 'description', 'hs_code', 'quantity', 'uom', 'net', 'gross', 'pallets', 'packages', 'other'];

    public const KINDS = ['item', 'subtotal', 'note'];

    public const TOTALS = ['quantity', 'uom', 'net', 'gross', 'pallets', 'packages'];

    /** Our PL sheet's columns: No | Description | HS Code | QTY | UOM | Netto (kg) | Brutto (kg) | N of Pallets. */
    public const STANDARD = [['No', 'no'], ['Description', 'description'], ['HS Code', 'hs_code'], ['QTY', 'quantity'], ['UOM', 'uom'],
        ['Netto (kg)', 'net'], ['Brutto (kg)', 'gross'], ['N of Pallets', 'pallets']];

    private const MAX_COLS = 30;

    private const MAX_ROWS = 3000;

    /** Cleans what came from the AI or the editor: known roles and kinds, cells as many as the columns. */
    public static function normalize(array $t): array
    {
        $str = fn ($v) => mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, 500);
        $cols = [];
        foreach (array_slice(array_values((array) ($t['columns'] ?? [])), 0, self::MAX_COLS) as $c) {
            $role = in_array($c['role'] ?? null, self::ROLES, true) ? $c['role'] : 'other';
            $cols[] = ['label' => mb_substr($str($c['label'] ?? ''), 0, 80) ?: '—', 'role' => $role];
        }
        $n = count($cols);
        $rows = [];
        foreach (array_slice(array_values((array) ($t['rows'] ?? [])), 0, self::MAX_ROWS) as $r) {
            $cells = array_map($str, array_slice(array_values((array) ($r['cells'] ?? [])), 0, $n));
            $cells = array_pad($cells, $n, '');
            if (implode('', $cells) === '') {
                continue;
            }
            $rows[] = ['kind' => in_array($r['kind'] ?? null, self::KINDS, true) ? $r['kind'] : 'item', 'cells' => $cells];
        }
        $totals = [];
        foreach (self::TOTALS as $k) {
            $totals[$k] = $str($t['totals'][$k] ?? '');
        }

        return ['columns' => $cols, 'rows' => $rows, 'totals' => $totals,
            'warnings' => array_values(array_filter(array_map($str, (array) ($t['warnings'] ?? [])))),
            'sources' => array_values(array_map($str, (array) ($t['sources'] ?? [])))];
    }

    /** Our form with the proforma's products, one row each; the weights and pallets are filled in. */
    public static function standard(array $proformaLines): array
    {
        $rows = [];
        foreach (array_values($proformaLines) as $i => $l) {
            $rows[] = ['kind' => 'item', 'cells' => [(string) ($i + 1), (string) ($l['description'] ?? ''), (string) ($l['hs_code'] ?? ''),
                self::text($l['quantity'] ?? null), self::unit((string) ($l['uom'] ?? '')), '', '', '']];
        }

        return self::normalize(['columns' => array_map(fn ($c) => ['label' => $c[0], 'role' => $c[1]], self::STANDARD), 'rows' => $rows]);
    }

    /** A packing list kept the old way (pallets with their products) in our form: a row per product. */
    public static function fromPallets(array $pallets, array $proformaLines): array
    {
        $hs = [];
        foreach ($proformaLines as $l) {
            $hs[mb_strtolower(trim((string) ($l['description'] ?? '')))] = (string) ($l['hs_code'] ?? '');
        }
        $rows = [];
        $gross = 0.0;
        foreach ($pallets as $p) {
            $gross += (float) ($p['weight'] ?? 0);
            foreach ((array) ($p['items'] ?? []) as $it) {
                $d = (string) ($it['description'] ?? '');
                $rows[] = ['kind' => 'item', 'cells' => [(string) (count($rows) + 1), $d, $hs[mb_strtolower(trim($d))] ?? '',
                    self::text($it['total'] ?? null), self::unit((string) ($it['total_unit'] ?? '')), self::text($it['weight'] ?? null), '', '']];
            }
        }
        $t = self::normalize(['columns' => array_map(fn ($c) => ['label' => $c[0], 'role' => $c[1]], self::STANDARD), 'rows' => $rows,
            'totals' => ['pallets' => $pallets ? (string) count($pallets) : '', 'gross' => $gross ? self::text($gross) : '']]);

        return $t;
    }

    private static function text(mixed $v): string
    {
        return $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    }

    private static function unit(string $u): string
    {
        return ['кг' => 'kg', 'м2' => 'm2', 'м²' => 'm2', 'шт' => 'pcs', 'м' => 'm', 'л' => 'l'][mb_strtolower(trim($u))] ?? trim($u);
    }

    /** «19 212,63» → 19212.63; null when it is not a number. */
    public static function number(?string $v): ?float
    {
        $v = str_replace([' ', "\u{00A0}"], '', (string) $v);
        if ($v === '') {
            return null;
        }
        if (str_contains($v, ',') && ! str_contains($v, '.')) {
            $v = str_replace(',', '.', $v);
        }
        $v = str_replace(',', '', $v);

        return is_numeric($v) ? (float) $v : null;
    }

    /** The totals as numbers: written ones first, else the sum of the item rows of that column. */
    public static function totals(array $t): array
    {
        $sum = function (string $role) use ($t) {
            $i = array_search($role, array_column($t['columns'] ?? [], 'role'), true);
            if ($i === false) {
                return null;
            }
            $s = 0.0;
            foreach ($t['rows'] ?? [] as $r) {
                if ($r['kind'] === 'item') {
                    $s += self::number($r['cells'][$i] ?? '') ?? 0;
                }
            }

            return round($s, 3);
        };
        $get = fn ($k) => self::number($t['totals'][$k] ?? '') ?? $sum($k);

        return ['pallets' => (int) ($get('pallets') ?? 0), 'weight' => (float) ($get('gross') ?? 0), 'packed' => (float) ($get('net') ?? 0),
            'quantity' => $get('quantity'), 'uom' => $t['totals']['uom'] ?? '', 'packages' => $get('packages')];
    }
}
