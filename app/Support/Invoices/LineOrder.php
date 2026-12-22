<?php

namespace App\Support\Invoices;

use App\Models\Invoice;
use App\Models\SalesDocument;

/**
 * The goods were dragged into another order on one document (or on the seller's invoice) and the user wants the same order
 * on the others: the seller's invoice, the proforma, the specification, the Commercial Invoice and a packing list that has
 * one row a product. Only the order and the line numbers change, no figure.
 */
class LineOrder
{
    /**
     * @param  list<array{description?: mixed, quantity?: mixed}>  $before  the lines as they stood
     * @param  list<int>  $order  their indexes in the new order (a removed line is missing)
     * @param  Invoice|SalesDocument  $from  where they were dragged: it is not touched here
     * @return list<string> what was put in order, for the message
     */
    public static function follow(Invoice $invoice, array $before, array $order, Invoice|SalesDocument $from): array
    {
        $done = [];
        if (! $from instanceof Invoice && $invoice->type === 'supplier' && ! $invoice->isManual() && $invoice->status !== 'cancelled') {
            $items = $invoice->items()->get()->values();
            $new = self::arrange($items->map(fn ($it) => ['description' => $it->description, 'quantity' => $it->quantity])->all(), $before, $order);
            if ($new) {
                foreach ($new as $n => $i) {
                    $items[$i]->update(['line_no' => $n + 1]);
                }
                $done[] = __('satıcının fakturası').' '.$invoice->number;
            }
        }
        foreach (SalesDocument::where('source_invoice_id', $invoice->id)->current()->get() as $doc) {   // an earlier proforma version stays as it was
            if ($from instanceof SalesDocument && $from->is($doc)) {
                continue;
            }
            if ($doc->isPacking() ? self::packing($doc, $before, $order) : self::lines($doc, $before, $order)) {
                $done[] = $doc->title().' '.$doc->number;
            }
        }

        return $done;
    }

    private static function lines(SalesDocument $doc, array $before, array $order): bool
    {
        $lines = array_values($doc->lines ?? []);
        $new = self::arrange($lines, $before, $order);
        if (! $new) {
            return false;
        }

        return $doc->update(['lines' => array_map(fn ($i, $n) => ['n' => $n + 1] + $lines[$i], $new, array_keys($new)), 'updated_by' => auth()->id()]);
    }

    /** Only a table with one row a product: the rows of one with pallets, subtotals or notes belong together. */
    private static function packing(SalesDocument $doc, array $before, array $order): bool
    {
        $table = $doc->packing_table;
        $rows = array_values($table['rows'] ?? []);
        $roles = array_column($table['columns'] ?? [], 'role');
        $d = array_search('description', $roles, true);
        if ($d === false || count($rows) !== count($before) || array_filter($rows, fn ($r) => ($r['kind'] ?? 'item') !== 'item')) {
            return false;
        }
        $q = array_search('quantity', $roles, true);
        $new = self::arrange(array_map(fn ($r) => ['description' => $r['cells'][$d] ?? '', 'quantity' => $q === false ? null : ($r['cells'][$q] ?? null)], $rows), $before, $order);
        if (! $new) {
            return false;
        }
        $no = array_search('no', $roles, true);
        $counted = $no !== false && array_map(fn ($r) => trim((string) ($r['cells'][$no] ?? '')), $rows) === array_map('strval', range(1, count($rows)));
        $table['rows'] = array_map(function ($i, $n) use ($rows, $no, $counted) {
            $row = $rows[$i];
            if ($counted) {
                $row['cells'][$no] = (string) ($n + 1);
            }

            return $row;
        }, $new, array_keys($new));

        return $doc->update(['packing_table' => $table, 'updated_by' => auth()->id()]);
    }

    /**
     * The new order of $lines, as indexes; null: nothing to move. A line is found by its goods and quantity, then by its goods,
     * then — the same number of lines on both — by its place. One found nowhere stays after the others.
     */
    public static function arrange(array $lines, array $before, array $order): ?array
    {
        $name = fn ($l) => mb_strtolower(trim((string) ($l['description'] ?? '')));
        $qty = fn ($l) => round((float) parse_number($l['quantity'] ?? null), 3);
        $lines = array_values($lines);
        $free = $before = array_values($before);
        $source = [];
        $same = count($lines) === count($before);
        foreach ([fn ($l, $b) => $name($l) !== '' && $name($l) === $name($b) && $qty($l) === $qty($b),
            fn ($l, $b) => $name($l) !== '' && $name($l) === $name($b),
            fn ($l, $b, $i, $j) => $same && $i === $j] as $match) {
            foreach ($lines as $i => $l) {
                foreach (isset($source[$i]) ? [] : $free as $j => $b) {
                    if ($match($l, $b, $i, $j)) {
                        $source[$i] = $j;
                        unset($free[$j]);
                        break;
                    }
                }
            }
        }
        $place = array_flip(array_values($order));
        $new = array_keys($lines);
        $rank = fn ($i) => isset($source[$i]) ? ($place[$source[$i]] ?? PHP_INT_MAX) : PHP_INT_MAX;
        usort($new, fn ($a, $b) => [$rank($a), $a] <=> [$rank($b), $b]);

        return $new === array_keys($lines) ? null : $new;
    }
}
