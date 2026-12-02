<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every change of a buyer's amount entered without documents (a «fakturasız» Trade's final figure): before, after, the
 * difference and why — the reconciliation act shows the invoice as first billed and each change after it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_amount_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $t->date('change_date');
            $t->string('currency', 8);
            $t->decimal('total_before', 18, 2);
            $t->decimal('total_after', 18, 2);
            $t->decimal('difference', 18, 2);
            $t->string('reason');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_amount_changes');
    }
};
