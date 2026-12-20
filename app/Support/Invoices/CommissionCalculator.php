<?php

namespace App\Support\Invoices;

use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * Our commission on a seller's invoice: line commission = line Total × rate / 100 (the sheet's
 * =H*0.035, with the rate chosen per invoice instead of a fixed 3.5%). The line keeps it rounded to
 * cents; the invoice's commission is the sum of the unrounded ones, rounded once: Total × %.
 */
class CommissionCalculator
{
    public function apply(Invoice $invoice, float $rate): void
    {
        DB::transaction(function () use ($invoice, $rate) {
            $sum = 0.0;
            $digits = $invoice->roundingOf('fee');
            foreach ($invoice->items()->get() as $item) {
                $fee = round((float) $item->total * $rate / 100, 2);
                $item->update(['commission' => $fee]);
                $exact = (float) $item->total * $rate / 100;
                $sum += $item->setRelation('invoice', $invoice)->override('fee') ?? ($digits === null ? $exact : round($exact, $digits));   // a commission typed on the line stands
            }
            $invoice->update(['commission_rate' => $rate, 'commission_total' => round($sum, 2), 'commission_updated_at' => now()]);
        });
    }

    public function clear(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice->items()->update(['commission' => null]);
            $invoice->update(['commission_rate' => null, 'commission_total' => null, 'commission_updated_at' => null]);
        });
    }
}
