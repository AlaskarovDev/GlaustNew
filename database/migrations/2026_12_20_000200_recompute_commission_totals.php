<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The invoice's commission = its Total × %, rounded once (it was the sum of every line rounded to cents).
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('invoices')->whereNotNull('commission_rate')->get(['id', 'commission_rate', 'commission_total']) as $inv) {
            $sum = 0.0;
            foreach (DB::table('invoice_items')->where('invoice_id', $inv->id)->get(['total', 'commission', 'overrides']) as $it) {
                $typed = (json_decode((string) $it->overrides, true) ?: [])['fee'] ?? null;
                $sum += $typed !== null && $typed !== '' ? (float) $typed : ($it->commission === null ? 0.0 : (float) $it->total * (float) $inv->commission_rate / 100);
            }
            if (abs(round($sum, 2) - (float) $inv->commission_total) >= 0.005) {
                DB::table('invoices')->where('id', $inv->id)->update(['commission_total' => round($sum, 2)]);
            }
        }
    }

    public function down(): void {}
};
