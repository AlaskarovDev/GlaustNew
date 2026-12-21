<?php

namespace App\Support\Invoices;

use App\Models\Deal;
use App\Models\SalesDocument;
use App\Services\Cbar\CurrencyRates;

/**
 * What the buyer has paid of a commercial invoice and what is left: read from the order's incoming payments each time it is
 * shown, so the invoice always follows them. Several commercial invoices on one order are paid off in the order of their dates.
 * A payment in another currency is kept in its own and counted at the CBAR rates of its day.
 */
class InvoicePayments
{
    /** @return ?array{paid: array<string, float>, value: ?float, due: ?float} null when nothing was paid; value and due are null when a rate is missing */
    public static function for(SalesDocument $doc): ?array
    {
        if ($doc->kind !== 'commercial' || ! ($deal = $doc->deal)) {
            return null;
        }
        $payments = $deal->payments()->reorder('transaction_date')->orderBy('id')->get();
        if ($payments->isEmpty()) {
            return null;
        }
        $docs = $deal->salesDocuments()->where('kind', 'commercial')->get()->sortBy(fn ($d) => [$d->doc_date->toDateString(), $d->id])->values();
        $left = $docs->mapWithKeys(fn ($d) => [$d->id => $d->grandTotal()])->all();
        $billedElsewhere = self::billedElsewhere($deal, $docs->pluck('source_invoice_id')->all());

        $paid = [];
        $value = 0.0;
        $known = true;
        $take = function (int $id, string $currency, float $amount, ?float $worth) use ($doc, &$paid, &$value, &$known) {
            if ($id !== $doc->id || $amount <= 0) {
                return;
            }
            $paid[$currency] = round(($paid[$currency] ?? 0) + $amount, 2);
            $known = $known && $worth !== null;
            $value += (float) $worth;
        };

        foreach ($payments as $p) {
            $amount = round((float) $p->amount, 2);
            // the invoices of the payment's own currency first
            $targets = $docs->sortBy(fn ($d) => $d->currency === $p->currency ? 0 : 1)->values();
            foreach ($targets as $d) {
                if ($amount <= 0) {
                    break;
                }
                if ($left[$d->id] <= 0) {
                    continue;
                }
                $worth = self::convert($amount, $p->currency, $d->currency, $p->transaction_date);
                if ($worth === null) {
                    $take($d->id, $p->currency, $amount, null);
                    $amount = 0;
                    break;
                }
                $part = min($worth, $left[$d->id]);
                $own = $part >= $worth ? $amount : round($amount * $part / $worth, 2);
                $take($d->id, $p->currency, $own, $part);
                $left[$d->id] = round($left[$d->id] - $part, 2);
                $amount = round($amount - $own, 2);
            }
            // paid more than all of them: it stays on the last one, unless something else on the order waits for the money
            if ($amount > 0 && ! $billedElsewhere && $targets->isNotEmpty()) {
                $last = $targets->where('currency', $p->currency)->last() ?? $targets->last();
                $take($last->id, $p->currency, $amount, self::convert($amount, $p->currency, $last->currency, $p->transaction_date));
            }
        }
        if (! $paid) {
            return null;
        }

        return ['paid' => $paid, 'value' => $known ? round($value, 2) : null, 'due' => $known ? max(0.0, round($doc->grandTotal() - $value, 2)) : null];
    }

    /** A proforma without its commercial invoice yet, or an amount entered without documents. */
    private static function billedElsewhere(Deal $deal, array $sources): bool
    {
        return $deal->salesDocuments()->where('kind', 'proforma')->whereNotIn('source_invoice_id', $sources)->exists()
            || $deal->invoices()->where('type', 'supplier')->where('status', '!=', 'cancelled')->get()->contains(fn ($i) => $i->saleTotal() !== null);
    }

    private static function convert(float $amount, string $from, string $to, \DateTimeInterface $date): ?float
    {
        if ($from === $to) {
            return $amount;
        }
        $rates = app(CurrencyRates::class);
        $a = $rates->tryRate($from, $date);
        $b = $a === null ? null : $rates->tryRate($to, $date);

        return $b ? round($amount * $a / $b, 2) : null;
    }
}
