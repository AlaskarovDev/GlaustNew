<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Şirkətlərarası borc: money from an account of one company into an account of another of the same owners — a loan, or the
 * return of one. One row stands for both companies; each has its own movement. Founders' entries get their nature: only a
 * loan is owed (the charter capital put in and the dividend taken out are not).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_loans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('from_company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('to_company_id')->constrained('companies')->cascadeOnDelete();
            $t->string('kind', 12)->default('loan');   // loan | repayment
            $t->date('loan_date');
            $t->decimal('amount', 18, 2);
            $t->string('currency', 8);
            $t->foreignId('from_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $t->foreignId('to_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $t->foreignId('from_transaction_id')->nullable()->constrained('bank_transactions')->nullOnDelete();
            $t->foreignId('to_transaction_id')->nullable()->constrained('bank_transactions')->nullOnDelete();
            $t->boolean('linked')->default(false);   // made from movements that were already booked: they are not removed with it
            $t->string('contract_no', 64)->nullable();
            $t->string('description')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['from_company_id', 'loan_date']);
            $t->index(['to_company_id', 'loan_date']);
        });
        Schema::table('founder_entries', fn (Blueprint $t) => $t->string('nature', 12)->default('loan'));   // loan | capital | dividend
        DB::table('founder_entries')->where('direction', 'in')->where('description', 'like', '%izamnam%')->update(['nature' => 'capital']);
        DB::table('founder_entries')->where('direction', 'out')->where('description', 'like', '%ividend%')->update(['nature' => 'dividend']);
    }

    public function down(): void
    {
        Schema::dropIfExists('company_loans');
        Schema::table('founder_entries', fn (Blueprint $t) => $t->dropColumn('nature'));
    }
};
