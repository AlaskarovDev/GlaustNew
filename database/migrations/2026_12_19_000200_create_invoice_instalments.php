<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The seller's payment terms on its invoice: the text, and the parts to pay (30 % before production, 70 % before shipping…).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->string('payment_terms')->nullable());
        Schema::create('invoice_instalments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('sort')->default(1);
            $t->decimal('percent', 8, 4)->nullable();   // of the invoice; null: a fixed amount
            $t->decimal('amount', 18, 2)->nullable();
            $t->string('note')->nullable();             // when it is due, in words
            $t->date('due_date')->nullable();           // known: a reminder comes
            $t->timestamps();
            $t->index(['company_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_instalments');
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('payment_terms'));
    }
};
