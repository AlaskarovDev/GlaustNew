<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The bank operations a posting on the P&L is made of: the report shows them instead of «MZ düzəlişi». */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pl_adjustments', fn (Blueprint $t) => $t->json('sources')->nullable());
    }

    public function down(): void
    {
        Schema::table('pl_adjustments', fn (Blueprint $t) => $t->dropColumn('sources'));
    }
};
