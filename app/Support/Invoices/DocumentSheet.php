<?php

namespace App\Support\Invoices;

use App\Models\InvoiceItem;
use App\Models\SalesDocument;

/**
 * The whole calculation table (the seller's price … TOTAL PRICE RUR) on the proforma's and the commercial invoice's own
 * page. It belongs to the document: the seller's invoice is only where it starts from. Columns by the sheet's letters:
 * E quantity, G unit price, H total, I logistics, J unit+log, K commission, L unit CCL, M total CCL, N unit RUR,
 * O total RUR, P unit RUR rounded (the document's price), Q its total.
 * Worked out live in the browser (resources/js/doc-sheet.js); a line keeps its figures in `calc`: n — the figures,
 * t — the columns typed by hand, b — the figures this save changed, as they stood before it (for RevisionDetails). The document's `sheet`: auto, logistics, commission, rate, round (letter => digits), fx (where the rate comes from), advance and proforma_rate (commercial: what the buyer paid at the proforma's rate), base (what it started from).
 */
class DocumentSheet
{
    /** Letter => the invoice sheet's column. */
    public const COLUMNS = ['G' => 'unit_price', 'H' => 'total', 'I' => 'logistics', 'J' => 'unit_price_log', 'K' => 'fee', 'L' => 'unit_price_ccl_eur', 'M' => 'total_ccl_eur',
        'N' => 'unit_price_rur', 'O' => 'total_rur', 'P' => 'unit_price_rur_rounded', 'Q' => 'total_rur_rounded'];

    public static function available(SalesDocument $doc): bool
    {
        $inv = $doc->sourceInvoice;

        return in_array($doc->kind, ['proforma', 'commercial'], true) && $inv && $inv->type === 'supplier' && ! $inv->isManual() && $inv->rubReady();
    }

    /** What the page starts with; $oldLines / $oldSheet: the form as it was refused by the validation. */
    public static function config(SalesDocument $doc, ?array $oldLines = null, mixed $oldSheet = null): array
    {
        $inv = $doc->sourceInvoice->loadMissing('items');
        $inv->items->each->setRelation('invoice', $inv);
        $sheet = self::decode($oldSheet) ?? $doc->sheet;
        $rows = [];
        foreach (array_values($oldLines ?? $doc->lines ?? []) as $i => $l) {
            $calc = $sheet ? self::decode($l['calc'] ?? null) : null;
            $qty = parse_number($l['quantity'] ?? null);
            $rows[] = [
                'was' => $oldLines === null ? $i : ($l['was'] ?? ''),
                'description' => (string) ($l['description'] ?? ''), 'hs_code' => (string) ($l['hs_code'] ?? ''), 'uom' => (string) ($l['uom'] ?? ''),
                'E' => $qty, 'P' => parse_number($l['unit_price'] ?? null), 'Q' => parse_number($l['total'] ?? null),
            ] + (isset($calc['n']) ? ['n' => (object) $calc['n'], 't' => array_values((array) ($calc['t'] ?? []))]
                : self::fromItem(self::item($inv, $l, (int) ($l['n'] ?? $i + 1)), $qty, (string) ($l['uom'] ?? ''), $inv->logistics_method === 'per_item'));
        }

        return ['rows' => $rows, 'auto' => (bool) ($sheet['auto'] ?? true), 'round' => (object) ($sheet ? self::digits($sheet['round'] ?? null) : self::rounding($inv)),
            'from' => $inv->currency, 'to' => $doc->currency, 'fx' => self::fx($sheet['fx'] ?? null, $inv)]
            + array_map('floatval', array_intersect_key($sheet ?? [], array_flip(['logistics', 'commission', 'rate']))) + self::params($doc);
    }

    /**
     * The advance block of the commercial invoice: the part paid beforehand stays at the proforma's rate, only the rest is
     * converted at the invoice's own. A document not saved with its table yet starts from the buyer's payments; a saved one
     * keeps its figure and only shows what was paid. $pay: InvoicePayments::for($doc).
     */
    public static function advance(SalesDocument $doc, ?array $pay, mixed $oldSheet = null): array
    {
        if ($doc->kind !== 'commercial') {
            return ['withAdvance' => false];
        }
        $sheet = self::decode($oldSheet) ?? $doc->sheet;
        $paid = (float) ($pay['paid'][$doc->currency] ?? 0);
        $proforma = SalesDocument::where('source_invoice_id', $doc->source_invoice_id)->where('kind', 'proforma')->current()->first();
        $rate = (float) ($proforma?->sheet['rate'] ?? 0) ?: (float) $doc->sourceInvoice->fx_rate;

        return ['withAdvance' => true, 'paid' => $paid, 'advance' => (float) ($sheet ? $sheet['advance'] ?? 0 : $paid), 'proforma_rate' => (float) ($sheet['proforma_rate'] ?? 0) ?: $rate];
    }

    /** The invoice's own inputs of the calculation. @return array{logistics: float, commission: float, rate: float} */
    public static function params(SalesDocument $doc): array
    {
        $inv = $doc->sourceInvoice;

        return ['logistics' => (float) $inv->logistics_total, 'commission' => (float) $inv->commission_rate, 'rate' => (float) $inv->fx_rate];
    }

    /** Step 3 as the page shows it: the document's own, else the invoice's. @return array{source: string, date: string, base: string, target: string} */
    private static function fx(mixed $own, \App\Models\Invoice $inv): array
    {
        $own = is_array($own) ? $own : ['source' => $inv->fx_source, 'date' => $inv->fx_date?->toDateString(), 'base' => $inv->fx_base_azn, 'target' => $inv->fx_target_azn];
        $rate = fn ($v) => (float) $v > 0 ? rate_fmt($v) : '';

        return ['source' => ($own['source'] ?? null) === 'cbar' ? 'cbar' : 'forecast', 'date' => (string) ($own['date'] ?? ''), 'base' => $rate($own['base'] ?? 0), 'target' => $rate($own['target'] ?? 0)];
    }

    /** The posted step 3, checked; null when the page did not send it. */
    private static function postedFx(mixed $fx): ?array
    {
        if (! is_array($fx)) {
            return null;
        }
        $rate = fn ($k) => is_numeric($fx[$k] ?? null) && $fx[$k] > 0 && $fx[$k] < 1e6 ? round((float) $fx[$k], 8) : 0.0;

        return ['source' => ($fx['source'] ?? null) === 'cbar' ? 'cbar' : 'forecast', 'base' => $rate('base'), 'target' => $rate('target'),
            'date' => is_string($fx['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fx['date']) ? $fx['date'] : ''];
    }

    /** «Round» of the invoice's columns by letter. @return array<string, int> */
    private static function rounding(\App\Models\Invoice $inv): array
    {
        return self::digits(array_filter(array_map(fn ($key) => $inv->roundingOf($key), self::COLUMNS), fn ($d) => $d !== null));
    }

    /** @return array<string, int> */
    private static function digits(mixed $round): array
    {
        return array_map('intval', array_filter(array_intersect_key((array) $round, self::COLUMNS), fn ($d) => is_numeric($d) && $d >= 0 && $d <= 4));
    }

    /** The seller's line a document line came from: the same goods — its number too when several are the same — else the number. */
    private static function item(\App\Models\Invoice $inv, array $l, int $n): ?InvoiceItem
    {
        $name = fn ($v) => trim((string) $v);
        $same = $inv->items->filter(fn ($it) => $name($it->description) !== '' && $name($it->description) === $name($l['description'] ?? ''));
        $qty = $same->filter(fn ($it) => abs((float) $it->quantity - (float) parse_number($l['quantity'] ?? null)) < 0.0005);
        $from = $qty->isNotEmpty() ? $qty : ($same->isNotEmpty() ? $same : $inv->items);

        return $from->first(fn ($it) => (int) $it->line_no === $n) ?? ($same->isNotEmpty() ? $from->first() : null);
    }

    private static function fromItem(?InvoiceItem $it, ?float $qty, string $uom, bool $perItem): array
    {
        if (! $it) {
            return ['n' => (object) [], 't' => []];
        }
        $unit = fn (string $u) => app(SalesDocumentBuilder::class)->ruUnit($u);
        $n = ['G' => (float) $it->unit_price];
        $t = [];
        if ($unit($uom) !== $unit((string) $it->uom) && $qty > 0) {   // sold in another unit: the same goods, their price per that unit
            $n = ['G' => (float) $it->total / $qty, 'H' => (float) $it->total];
            $t[] = 'H';
        } elseif (abs((float) $qty - (float) $it->quantity) < 0.0005 && abs((float) $it->total - round($n['G'] * (float) $qty, 2)) >= 0.005) {
            $n['H'] = (float) $it->total;   // the seller's own total
            $t[] = 'H';
        }
        if ($perItem) {
            $n['I'] = (float) $it->logisticsExact();
            $t[] = 'I';
        }
        foreach (self::COLUMNS as $letter => $key) {
            if (in_array($key, InvoiceItem::OVERRIDABLE, true) && ($v = $it->override($key)) !== null) {
                $n[$letter] = $v;
                $t[] = $letter;
            }
        }

        return ['n' => (object) $n, 't' => array_values(array_unique($t))];
    }

    /** The posted `sheet`, checked; null: the form came without the table. */
    public static function posted(SalesDocument $doc, mixed $raw): ?array
    {
        $s = self::decode($raw);
        if (! $s || ! self::available($doc)) {
            return null;
        }
        $num = fn ($k) => is_numeric($s[$k] ?? null) && $s[$k] >= 0 && $s[$k] < 1e12 ? (float) $s[$k] : 0.0;

        return ['auto' => (bool) ($s['auto'] ?? true), 'logistics' => $num('logistics'), 'commission' => $num('commission'), 'rate' => $num('rate')]
            + ($doc->kind === 'commercial' ? ['advance' => $num('advance'), 'proforma_rate' => $num('proforma_rate')] : []) + ['round' => self::digits($s['round'] ?? null), 'fx' => self::postedFx($s['fx'] ?? null),
            'seller_logistics' => (float) $doc->sourceInvoice->logistics_total,   // see PlannedLogistics
            'base' => array_intersect_key($doc->sheet ?? self::params($doc), array_flip(['logistics', 'commission', 'rate', 'advance'])) + ($doc->kind === 'commercial' ? ['advance' => 0.0] : [])];
    }

    /** A posted line's `calc`, checked. @return array{n: array<string, float>, t: list<string>, b?: array<string, float>} */
    public static function postedCalc(mixed $raw): array
    {
        $c = self::decode($raw) ?? [];
        $figures = fn ($k) => array_map(fn ($v) => round((float) $v, 8), array_filter(
            array_intersect_key((array) ($c[$k] ?? []), array_diff_key(self::COLUMNS, ['P' => 1, 'Q' => 1])), fn ($v) => is_numeric($v) && abs((float) $v) < 1e13));

        return array_filter(['b' => $figures('b')]) + ['n' => $figures('n'), 't' => array_values(array_intersect(array_keys(self::COLUMNS), array_filter((array) ($c['t'] ?? []), 'is_string')))];
    }

    private static function decode(mixed $v): ?array
    {
        $v = is_string($v) ? json_decode($v, true) : $v;

        return is_array($v) ? $v : null;
    }
}
