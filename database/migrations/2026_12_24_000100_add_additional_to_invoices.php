<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Əlavə invoice»: a further seller invoice of a Trade whose goods carry only our commission — no logistics
 * (it is booked as 0), the conversion of the Trade's main invoice. Its buyer documents are made at once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->boolean('additional')->default(false)->after('entry_mode');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropColumn('additional');
        });
    }
};
