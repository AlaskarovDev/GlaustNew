<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The 1C sale act of a Trade brought in from the company's own report («Mənfəət-zərərə artıq daxildir»): the act
 * (or acts, «17,18,19,20») that 1C recognised it by, and its day. Such a Trade is finished by it, not by a logistics act —
 * until then its money is an advance, as in 1C's open accounts (61 / 64). act_source: the import that wrote it (undo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->string('act_number', 64)->nullable();
            $table->date('act_date')->nullable();
            $table->string('act_source', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn(['act_number', 'act_date', 'act_source']);
        });
    }
};
