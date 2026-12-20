<?php

namespace App\Support\Invoices;

use App\Models\Invoice;
use App\Models\InvoiceAdjustment;
use App\Models\SalesDocument;

/**
 * What we owe the seller follows the purchase side of the proforma and the commercial invoice: when a quantity or a
 * purchase price is corrected there, the seller's invoice gets a correction of the same difference, in its currency.
 * A change of our own price alone (rate, commission, rounding) is not the seller's and moves nothing.
 * The two documents are one goods: the same correction made on the second of them is not counted twice.
 */
class SellerDebt
{
    /** The purchase amount of the document's lines (column H), in the seller's currency; null — cannot be told. */
    public static function goods(SalesDocument $doc): ?float
    {
        if (! DocumentSheet::available($doc)) {
            return null;
        }
        $cfg = DocumentSheet::config($doc);
        $sum = 0.0;
        foreach ($cfg['rows'] as $r) {
            $n = (array) $r['n'];
            if (isset($n['H']) && (in_array('H', $r['t'], true) || ! $cfg['auto'])) {
                $sum += round((float) $n['H'], 2);
            } elseif (isset($n['G'])) {
                $sum += round((float) $n['G'] * (float) $r['E'], 2);
            } else {
                return null;   // a line whose purchase price is not known
            }
        }

        return round($sum, 2);
    }

    /** After the document went from $before to $after: the correction written, or null. */
    public static function follow(SalesDocument $doc, ?float $before, ?float $after): ?InvoiceAdjustment
    {
        if ($before === null || $after === null || abs($after - $before) < 0.005) {
            return null;
        }
        $inv = Invoice::with('items', 'adjustments')->findOrFail($doc->source_invoice_id);
        $known = round((float) $inv->items->sum('total') + (float) $inv->adjustments->whereNotNull('sales_document_id')->sum('amount'), 2);
        // corrected in the old way too (by the share of our price): only this change is added
        $byShare = $inv->adjustments->contains(fn ($a) => $a->sales_document_revision_id !== null && $a->sales_document_id === null);
        $from = $byShare ? $before : $known;
        $amount = round($after - $from, 2);
        if (abs($amount) < 0.005) {
            return null;
        }

        return InvoiceAdjustment::create([
            'invoice_id' => $inv->id, 'deal_id' => $inv->deal_id, 'sales_document_id' => $doc->id, 'adjustment_date' => today(), 'currency' => $inv->currency, 'amount' => $amount,
            'reason' => mb_substr($doc->title().' '.$doc->number.': '.__('alış məbləği').' '.num($from).' → '.num($after), 0, 255), 'created_by' => auth()->id(),
        ]);
    }
}
