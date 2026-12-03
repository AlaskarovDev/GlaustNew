<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A counterparty's tax id need not be an Azerbaijani 10-digit VÖEN: foreign ids (UNP, INN, VAT…) have other lengths. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('counterparties', fn (Blueprint $t) => $t->string('voen', 32)->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('counterparties', fn (Blueprint $t) => $t->string('voen', 10)->nullable()->change());
    }
};
