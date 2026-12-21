<?php

namespace App\Support;

use App\Models\Deal;
use App\Support\Invoices\PlannedLogistics;

/** What a Trade still lacks, shown in red under its steps: a contract, the buyer's payment, the logistics payment. */
class DealGaps
{
    /**
     * @param  array  $obligations  DealObligations::for($deal)
     * @return array<string, string> tab => what is missing
     */
    public static function for(Deal $deal, array $obligations): array
    {
        if ($deal->status === 'cancelled') {
            return [];
        }
        $gaps = [];
        $sides = array_keys(array_filter([__('satıcı ilə') => ! $deal->purchaseContract, __('alıcı ilə') => ! $deal->saleContract]));
        if ($sides) {
            $gaps['contracts'] = __('Müqavilə əlavə edilməyib').': '.implode(', ', $sides);
        }
        if ($deal->payments->isEmpty()) {
            $gaps['income'] = __('Mədaxil olmayıb');
        }
        $due = $obligations['logistics']['due'];
        if ($due) {
            $gaps['logistics'] = ($obligations['logistics']['paid'] ? __('Logistika tam ödənilməyib, qalıq') : __('Logistika ödənilməyib')).': '
                .collect($due)->map(fn ($v, $c) => money($v, $c))->implode(' · ');
        } elseif ($deal->logisticsActs->isEmpty() && ! $obligations['delivered'] && self::awaited($deal)) {
            $gaps['logistics'] = __('Logistika ödənilməyib');
        }

        return $gaps;
    }

    /** No logistics is owed yet: is it still to come? Not when every invoice was calculated without any. */
    private static function awaited(Deal $deal): bool
    {
        $invoices = $deal->invoices->where('type', 'supplier')->where('status', '!=', 'cancelled');

        return $invoices->isEmpty() || $invoices->contains(fn ($i) => ! $i->hasLogistics() || (float) PlannedLogistics::for($i, $deal->salesDocuments)['amount'] > 0);
    }
}
