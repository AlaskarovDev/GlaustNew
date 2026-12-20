<?php

namespace App\Support\Invoices;

use App\Models\Invoice;
use App\Models\SalesDocument;
use Illuminate\Support\Collection;

/**
 * The logistics planned for a seller invoice: as corrected in the calculation table of the Commercial Invoice, else of
 * the proforma, else the invoice's own. The invoice itself is not touched. A logistics cost entered on the invoice
 * after the document was saved is the newer word and stands until the document is saved again.
 */
class PlannedLogistics
{
    /**
     * @param  Collection<int, SalesDocument>  $docs  the Trade's (or the invoice's) documents
     * @return array{amount: ?float, currency: ?string, document: ?SalesDocument} amount in the invoice's logistics currency; document: where it was corrected
     */
    public static function for(Invoice $inv, Collection $docs): array
    {
        $own = ['amount' => $inv->logistics_amount !== null ? (float) $inv->logistics_amount : null, 'currency' => $inv->logistics_currency, 'document' => null];
        if (! $inv->hasLogistics() || $inv->isManual()) {
            return $own;
        }
        $mine = $docs->where('source_invoice_id', $inv->id);
        foreach (['commercial', 'proforma'] as $kind) {
            $doc = $mine->firstWhere('kind', $kind);
            if (! $doc?->sheet || ! self::current($doc, $inv)) {
                continue;
            }
            $total = self::inDocument($doc);   // in the invoice's currency
            if (abs($total - (float) $inv->logistics_total) < 0.005) {
                return $own;
            }
            $factor = match (true) {   // invoice currency per 1 of the logistics currency
                $inv->logistics_currency === $inv->currency => 1.0,
                (float) $inv->logistics_rate > 0 => (float) $inv->logistics_rate,
                (float) $inv->logistics_amount > 0 => (float) $inv->logistics_total / (float) $inv->logistics_amount,
                default => 0.0,
            };

            return $factor > 0 ? ['amount' => round($total / $factor, 2), 'document' => $doc] + $own : $own;
        }

        return $own;
    }

    /** Was the document saved with the logistics the invoice has now? */
    private static function current(SalesDocument $doc, Invoice $inv): bool
    {
        if (isset($doc->sheet['seller_logistics'])) {
            return abs((float) $doc->sheet['seller_logistics'] - (float) $inv->logistics_total) < 0.005;
        }

        return ! $inv->logistics_updated_at || ! $doc->updated_at || $inv->logistics_updated_at <= $doc->updated_at;   // saved before the figure was kept
    }

    /** The table's logistics: its total, or the sum of column I when lines were typed by hand. */
    private static function inDocument(SalesDocument $doc): float
    {
        $calc = collect($doc->lines ?? [])->map(fn ($l) => (array) ($l['calc'] ?? []));
        $typed = ! ($doc->sheet['auto'] ?? true) || $calc->contains(fn ($c) => in_array('I', (array) ($c['t'] ?? []), true));
        $total = (float) ($doc->sheet['logistics'] ?? 0);
        if (! $typed || ! $calc->every(fn ($c) => isset($c['n']['I']))) {
            return round($total, 2);
        }
        $sum = (float) $calc->sum(fn ($c) => (float) $c['n']['I']);

        return round(abs($sum - $total) <= 0.005 * $calc->count() + 0.001 ? $total : $sum, 2);   // the lines' rounding is not a change
    }
}
