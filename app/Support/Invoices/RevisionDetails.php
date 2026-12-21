<?php

namespace App\Support\Invoices;

use App\Models\AuditLog;
use App\Models\SalesDocument;
use Illuminate\Support\Collection;

/**
 * What exactly changed behind a revision of a buyer's document (a change of its total): the lines' figures before and
 * after, freight and insurance, the document's own calculation inputs, and what changed in the seller's invoice
 * calculation since the document's previous version. Read from the audit journal, so it works for old changes too.
 */
class RevisionDetails
{
    /** The invoice's inputs of the calculation, in the order they are applied. */
    private const INPUTS = ['total', 'freight_amount', 'discount_percent', 'discount_amount', 'logistics_amount', 'commission_rate', 'fx_rate'];

    /**
     * @param  Collection<int, \App\Models\SalesDocumentRevision>  $revisions  with their documents
     * @return array<int, array{lines: list<array>, inputs: list<array>, source: list<array>, invoice: ?string}> by revision id; a revision whose journal entry is not found has no entry
     */
    public static function for(Collection $revisions): array
    {
        if ($revisions->isEmpty()) {
            return [];
        }
        $logs = AuditLog::where('auditable_type', 'sales_document')->whereIn('auditable_id', $revisions->pluck('sales_document_id')->unique())
            ->where('action', 'updated')->orderBy('id')->get()->groupBy('auditable_id');
        $docs = $revisions->pluck('document')->filter()->unique('id');
        (new \Illuminate\Database\Eloquent\Collection($docs->all()))->loadMissing('sourceInvoice');
        $invoiceLogs = AuditLog::where('auditable_type', 'invoice')->whereIn('auditable_id', $docs->pluck('source_invoice_id')->filter()->unique())
            ->where('action', 'updated')->orderBy('id')->get()->groupBy('auditable_id');
        $out = [];
        foreach ($revisions as $rv) {
            $same = fn ($a, $b) => $a !== null && abs((float) $a - (float) $b) < 0.005;
            $log = ($logs[$rv->sales_document_id] ?? collect())
                ->filter(fn ($l) => $same($l->new_values['total'] ?? null, $rv->total_after) && $same($l->old_values['total'] ?? null, $rv->total_before))
                ->sortBy(fn ($l) => abs($l->created_at->diffInSeconds($rv->created_at)))->first();
            if (! $log || ! $rv->document) {
                continue;
            }
            $old = $log->old_values ?? [];
            $new = $log->new_values ?? [];
            $sheet = self::decode($new['sheet'] ?? null);
            $previous = $revisions->where('sales_document_id', $rv->sales_document_id)->where('id', '<', $rv->id)->sortByDesc('id')->first();
            $out[$rv->id] = [
                'lines' => isset($new['lines']) ? self::lines(self::decode($old['lines'] ?? null) ?? [], self::decode($new['lines']) ?? [], $rv->currency) : [],
                'inputs' => self::inputs($old, $new, $sheet, $rv->document, $rv->currency),
                // figures typed on the document itself do not come from the seller's invoice
                'source' => $sheet ? [] : self::source($invoiceLogs[$rv->document->source_invoice_id] ?? collect(), $previous?->created_at ?? $rv->document->created_at, $log->created_at, $rv->document),
                'invoice' => $rv->document->sourceInvoice?->number,
            ];
        }

        return $out;
    }

    /** @return list<array{n: int, description: string, state: string, changes: list<array{label: string, before: ?string, after: ?string}>}> */
    private static function lines(array $old, array $new, string $currency): array
    {
        $left = array_values($old);
        $pairs = [];
        // the same product first (a removed line moves the numbers of those after it), then the same number
        foreach ([fn ($a, $b) => trim((string) ($a['description'] ?? '')) === trim((string) ($b['description'] ?? '')) && ($a['n'] ?? 0) == ($b['n'] ?? 0),
            fn ($a, $b) => trim((string) ($a['description'] ?? '')) === trim((string) ($b['description'] ?? '')),
            fn ($a, $b) => ($a['n'] ?? 0) == ($b['n'] ?? 0)] as $match) {
            foreach ($new as $i => $l) {
                if (isset($pairs[$i])) {
                    continue;
                }
                foreach ($left as $j => $o) {
                    if ($match($o, $l)) {
                        $pairs[$i] = $o;
                        unset($left[$j]);
                        break;
                    }
                }
            }
        }
        $out = [];
        foreach ($new as $i => $l) {
            $o = $pairs[$i] ?? null;
            $changes = $o ? self::line($o, $l, $currency) : [self::row(__('Cəmi').' '.$currency, null, num($l['total'] ?? 0))];
            if ($changes) {
                $out[] = ['n' => (int) ($l['n'] ?? $i + 1), 'description' => (string) ($l['description'] ?? ''), 'state' => $o ? 'changed' : 'added', 'changes' => $changes];
            }
        }
        foreach ($left as $o) {
            $out[] = ['n' => (int) ($o['n'] ?? 0), 'description' => (string) ($o['description'] ?? ''), 'state' => 'removed', 'changes' => [self::row(__('Cəmi').' '.$currency, num($o['total'] ?? 0), null)]];
        }

        return $out;
    }

    private static function line(array $o, array $l, string $currency): array
    {
        $rows = [];
        foreach (['description' => 'Description', 'hs_code' => 'Custom Code', 'uom' => 'UOM'] as $k => $label) {
            if (trim((string) ($o[$k] ?? '')) !== trim((string) ($l[$k] ?? ''))) {
                $rows[] = self::row($label, (string) ($o[$k] ?? ''), (string) ($l[$k] ?? ''));
            }
        }
        $number = function (string $k, string $label, int $max) use ($o, $l, &$rows) {
            $a = (float) ($o[$k] ?? 0);
            $b = (float) ($l[$k] ?? 0);
            if (abs($a - $b) >= 0.00005) {
                $rows[] = self::row($label, self::figure($a, $max), self::figure($b, $max), $b - $a);
            }
        };
        $number('quantity', 'Quantity', 3);
        foreach (DocumentSheet::COLUMNS as $letter => $key) {   // the calculation's own columns, as they stood when the page was opened
            if (isset($l['calc']['b'][$letter], $l['calc']['n'][$letter])) {
                $a = (float) $l['calc']['b'][$letter];
                $b = (float) $l['calc']['n'][$letter];
                $rows[] = self::row(SupplierInvoiceSheet::COLUMNS[$key][0], self::figure($a, 4), self::figure($b, 4), $b - $a);
            }
        }
        $number('unit_price', 'Unit Price '.$currency, 4);
        $number('total', 'Total Price '.$currency, 2);

        return $rows;
    }

    /** The document's own inputs: logistics, commission and rate of its sheet, freight and insurance. */
    private static function inputs(array $old, array $new, ?array $sheet, SalesDocument $doc, string $currency): array
    {
        $rows = [];
        if ($sheet) {
            foreach (['logistics' => __('Logistika xərci').' ('.$doc->sourceInvoice?->currency.')', 'commission' => __('Komissiya faizi').' (%)', 'rate' => __('Məzənnə'), 'advance' => __('Avans').' ('.$currency.')'] as $k => $label) {
                $a = $sheet['base'][$k] ?? null;
                $b = (float) ($sheet[$k] ?? 0);
                if ($a !== null && abs((float) $a - $b) >= 0.000001) {
                    $rows[] = self::row($label, self::figure((float) $a, $k === 'rate' ? 8 : 4), self::figure($b, $k === 'rate' ? 8 : 4), $b - (float) $a);
                }
            }
        }
        foreach (['freight' => __('Freight'), 'insurance' => __('Insurance')] as $k => $label) {
            if (array_key_exists($k, $new) && abs((float) ($old[$k] ?? 0) - (float) $new[$k]) >= 0.005) {
                $rows[] = self::row($label.' ('.$currency.')', num($old[$k] ?? 0), num($new[$k] ?? 0), (float) $new[$k] - (float) ($old[$k] ?? 0));
            }
        }

        if (array_key_exists('extra_rows', $new)) {   // the added rows of the totals, by their names
            $sums = function ($v) {
                $out = [];
                foreach (self::decode($v) ?? [] as $x) {
                    $out[$x['label']] = ($out[$x['label']] ?? 0) + (float) $x['amount'];
                }

                return $out;
            };
            [$a, $b] = [$sums($old['extra_rows'] ?? null), $sums($new['extra_rows'])];
            foreach (array_keys($a + $b) as $label) {
                if (abs(($a[$label] ?? 0) - ($b[$label] ?? 0)) >= 0.005) {
                    $rows[] = self::row($label.' ('.$currency.')', num($a[$label] ?? 0), num($b[$label] ?? 0), ($b[$label] ?? 0) - ($a[$label] ?? 0));
                }
            }
        }

        return $rows;
    }

    /** What changed in the seller's invoice calculation after the document's previous version and before this one. */
    private static function source(Collection $logs, $from, $to, SalesDocument $doc): array
    {
        $before = $after = [];
        foreach ($logs->filter(fn ($l) => $l->created_at->gt($from) && $l->created_at->lte($to)) as $l) {
            foreach (array_intersect_key($l->new_values ?? [], array_flip(self::INPUTS)) as $k => $v) {
                $before += [$k => $l->old_values[$k] ?? null];
                $after[$k] = $v;
            }
        }
        $cur = $doc->sourceInvoice?->currency;
        $labels = ['total' => __('Satıcının fakturası').' ('.$cur.')', 'freight_amount' => __('Freight'), 'discount_percent' => __('Endirim').' (%)', 'discount_amount' => __('Endirim'),
            'logistics_amount' => __('Logistika xərci').' ('.($doc->sourceInvoice?->logistics_currency ?: $cur).')', 'commission_rate' => __('Komissiya faizi').' (%)', 'fx_rate' => __('Məzənnə').' ('.$cur.' → '.$doc->currency.')'];
        $rows = [];
        foreach (self::INPUTS as $k) {
            if (array_key_exists($k, $after) && abs((float) $before[$k] - (float) $after[$k]) >= 0.000001) {
                $max = $k === 'fx_rate' ? 8 : 4;
                $rows[] = self::row($labels[$k], $before[$k] === null ? null : self::figure((float) $before[$k], $max), $after[$k] === null ? null : self::figure((float) $after[$k], $max),
                    $before[$k] === null || $after[$k] === null ? null : (float) $after[$k] - (float) $before[$k]);
            }
        }

        return $rows;
    }

    private static function row(string $label, ?string $before, ?string $after, ?float $diff = null): array
    {
        return ['label' => $label, 'before' => $before, 'after' => $after, 'diff' => $diff === null ? null : ($diff > 0 ? '+' : '−').self::figure(abs($diff), 4)];
    }

    /** At least two decimals, up to $max when the figure has them. */
    private static function figure(float $v, int $max): string
    {
        [$int, $frac] = explode(',', num($v, $max)) + [1 => ''];
        $frac = str_pad(rtrim($frac, '0'), 2, '0');

        return $int.','.$frac;
    }

    /** The journal keeps the old value as an array and the new one as the stored JSON text. */
    private static function decode(mixed $v): ?array
    {
        $v = is_string($v) ? json_decode($v, true) : $v;

        return is_array($v) ? $v : null;
    }
}
