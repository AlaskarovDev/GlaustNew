<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Several proformas of one seller invoice: the Commercial Invoice turned into a proforma is the next version
 * («P5/1203 v2»). The highest version is the proforma the rest of the system follows; the earlier ones are kept as they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_documents', function (Blueprint $table) {
            $table->unsignedSmallInteger('version')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('sales_documents', function (Blueprint $table) {
            $table->dropColumn('version');
        });
    }
};
