<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The calculation edited on the document itself (see DocumentSheet): {auto, logistics, commission, rate, base}; the lines keep their columns.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_documents', fn (Blueprint $t) => $t->json('sheet')->nullable());
    }

    public function down(): void
    {
        Schema::table('sales_documents', fn (Blueprint $t) => $t->dropColumn('sheet'));
    }
};
