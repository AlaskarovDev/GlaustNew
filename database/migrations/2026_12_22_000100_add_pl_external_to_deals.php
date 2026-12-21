<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Mənfəət-zərərə artıq daxildir»: a Trade brought in from the company's own report, whose money is already in the
 * books (its bank operations and their expenses). The P&L, the balance, the cash flow and the founders' report
 * leave it out, so nothing is counted twice; its page, documents and debts are kept as for any Trade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->boolean('pl_external')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('pl_external');
        });
    }
};
