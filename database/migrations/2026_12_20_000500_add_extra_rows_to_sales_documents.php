<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The user's own rows between «Insurance» and «TOTAL» of a proforma / commercial invoice: [{label, amount}], negative — a discount. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_documents', function (Blueprint $table) {
            $table->json('extra_rows')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales_documents', function (Blueprint $table) {
            $table->dropColumn('extra_rows');
        });
    }
};
