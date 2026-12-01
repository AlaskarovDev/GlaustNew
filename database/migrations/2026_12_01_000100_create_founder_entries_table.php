<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Təsisçi qoyuluşu: money a founder puts into an account of the company (in) or takes back from it (out). Each entry is a
 * movement of its account; the balance shows what the company owes its founders (75 · Təsisçilərlə hesablaşmalar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('founder_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->date('entry_date');
            $t->string('direction', 3);   // in | out
            $t->string('founder', 190);
            $t->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $t->decimal('amount', 18, 2);
            $t->string('currency', 8);
            $t->decimal('cbar_rate', 18, 8)->nullable();
            $t->decimal('amount_azn', 18, 2)->nullable();
            $t->string('description')->nullable();
            $t->foreignId('bank_transaction_id')->nullable()->constrained('bank_transactions')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('founder_entries');
    }
};
