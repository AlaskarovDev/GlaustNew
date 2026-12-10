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
