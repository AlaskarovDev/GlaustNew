<?php

namespace App\Support\Invoices;

use App\Models\Deal;
use App\Models\Invoice;
use App\Models\InvoiceInstalment;
use Illuminate\Validation\ValidationException;

/**
 * The parts a seller invoice is paid in. A percent follows the invoice's amount (corrections included). Payments to the
 * seller belong to the Trade, not to an invoice: they cover the invoices by date, and each invoice's parts in order.
 */
class PaymentPlan
{
    /**
     * Rows typed or read by AI → rows to store. Empty rows are dropped; a percent wins over an amount.
     *
     * @return list<array{sort: int, percent: ?float, amount: ?float, note: ?string, due_date: ?string}>
     */
    public static function clean(array $rows, float $total): array
    {
        $fail = fn (string $m) => throw ValidationException::withMessages(['plan' => $m]);
        $out = [];
        $sum = 0.0;
        foreach (array_slice(array_values($rows), 0, 24) as $r) {
            $r = array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', is_array($r) ? $r : []);
            [$p, $a, $note, $due] = [$r['percent'] ?? '', $r['amount'] ?? '', $r['note'] ?? '', $r['due_date'] ?? ''];
            if ($p === '' && $a === '' && $note === '' && $due === '') {
                continue;
            }
            $n = count($out) + 1;
            $percent = $p === '' ? null : parse_number(str_replace('%', '', $p));
            $amount = $p !== '' || $a === '' ? null : parse_number($a);
            if (($percent ?? $amount ?? 0) <= 0 || ($percent ?? 0) > 100) {
                $fail(__('Ödəniş şərtləri, :n-ci hissə: faiz (0–100) və ya məbləğ yazın.', ['n' => $n]));
            }
            if ($due !== '' && self::date($due) === null) {
                $fail(__('Ödəniş şərtləri, :n-ci hissə: tarix düzgün deyil.', ['n' => $n]));
            }
            $sum += $percent !== null ? $total * $percent / 100 : $amount;
            $out[] = ['sort' => $n, 'percent' => $percent === null ? null : round($percent, 4), 'amount' => $amount === null ? null : round($amount, 2),
                'note' => $note === '' ? null : mb_substr($note, 0, 190), 'due_date' => self::date($due)];
        }
        if ($sum > $total + 0.05) {
            $fail(__('Ödəniş hissələrinin cəmi fakturanın məbləğindən çoxdur.'));
        }

        return $out;
    }

    /** What AI read, made safe for the review: unreadable values are left empty for the person to fill. */
    public static function fromAi(mixed $rows): array
    {
        $out = [];
        foreach (array_slice(is_array($rows) ? array_values($rows) : [], 0, 24) as $r) {
            $num = function ($v) {
                $n = parse_number(preg_replace('/[^0-9.,]/', '', (string) $v));

                return $n !== null && $n > 0 ? (string) $n : '';
            };
            $percent = $num($r['percent'] ?? '');
            $row = ['percent' => $percent !== '' && (float) $percent <= 100 ? $percent : '', 'amount' => $num($r['amount'] ?? ''),
                'note' => mb_substr(trim((string) ($r['note'] ?? '')), 0, 190), 'due_date' => self::date(trim((string) ($r['due_date'] ?? ''))) ?? ''];
            if ($row['percent'] !== '') {
                $row['amount'] = '';
            }
            if ($row['percent'] !== '' || $row['amount'] !== '') {
                $out[] = $row;
            }
        }

        return $out;
    }

    public static function store(Invoice $invoice, array $clean): void
    {
        $invoice->instalments()->delete();
        $invoice->instalments()->createMany($clean);
        $invoice->unsetRelation('instalments');
    }

    /** @return array<int, float> instalment id → its amount now; parts that make up 100 % end exactly on the total */
    public static function amounts(Invoice $invoice): array
    {
        $total = $invoice->adjustedTotal();
        $rows = $invoice->instalments;
        $out = $rows->mapWithKeys(fn ($r) => [$r->id => round($r->percent !== null ? $total * (float) $r->percent / 100 : (float) $r->amount, 2)])->all();
        if ($rows->isNotEmpty() && $rows->every(fn ($r) => $r->percent !== null) && abs($rows->sum(fn ($r) => (float) $r->percent) - 100) < 0.001) {
            $last = $rows->last()->id;
            $out[$last] = round($total - (array_sum($out) - $out[$last]), 2);
        }

        return $out;
    }

    /** @return array<int, list<array{row: InvoiceInstalment, amount: float, left: float}>> by invoice id */
    public static function forDeal(Deal $deal): array
    {
        $deal->loadMissing(['invoices.instalments', 'invoices.adjustments', 'supplierPayments']);
        $pool = $deal->supplierPayments->groupBy('currency')->map(fn ($g) => round((float) $g->sum('amount'), 2))->all();
        $take = function (string $cur, float $amount) use (&$pool): float {   // what stays unpaid
            $used = min(max($pool[$cur] ?? 0, 0), max($amount, 0));
            $pool[$cur] = round(($pool[$cur] ?? 0) - $used, 2);

            return round($amount - $used, 2);
        };
        $out = [];
        $invoices = $deal->invoices->where('type', 'supplier')->where('status', '!=', 'cancelled')
            ->sortBy(fn ($i) => [$i->invoice_date?->toDateString(), $i->id]);
        foreach ($invoices as $inv) {
            $amounts = self::amounts($inv);
            $out[$inv->id] = [];
            foreach ($inv->instalments as $row) {
                $left = $take($inv->currency, $amounts[$row->id]);
                $out[$inv->id][] = ['row' => $row, 'amount' => $amounts[$row->id], 'left' => $inv->status === 'paid' ? 0.0 : $left];
            }
            $take($inv->currency, round($inv->adjustedTotal() - array_sum($amounts), 2));   // the part no term names
        }

        return $out;
    }

    private static function date(string $v): ?string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : null;
    }
}
