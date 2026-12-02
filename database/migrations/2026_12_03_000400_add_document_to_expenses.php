<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An expense is entered as its document (Alınan xidmət fakturası, e-qaimə, akt, çek…) with its number; its amount is the
 * expense. One taken into a cost allocation is part of the goods' cost instead (cost_allocation_id) — out of the MZ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $t) {
            $t->string('doc_type', 24)->nullable()->after('company_id');
            $t->string('doc_number', 64)->nullable()->after('doc_type');
            $t->foreignId('cost_allocation_id')->nullable()->after('deal_id')->constrained()->nullOnDelete();
        });
        Schema::table('cost_allocation_costs', function (Blueprint $t) {
            $t->foreignId('expense_id')->nullable()->after('cost_allocation_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cost_allocation_costs', fn (Blueprint $t) => $t->dropConstrainedForeignId('expense_id'));
        Schema::table('expenses', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cost_allocation_id');
            $t->dropColumn(['doc_type', 'doc_number']);
        });
    }
};
