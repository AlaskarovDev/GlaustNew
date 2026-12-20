<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which proforma / commercial invoice a correction of the seller's invoice came from (App\Support\Invoices\SellerDebt). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_adjustments', fn (Blueprint $t) => $t->unsignedBigInteger('sales_document_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('invoice_adjustments', function (Blueprint $t) {
            $t->dropIndex(['sales_document_id']);
            $t->dropColumn('sales_document_id');
        });
    }
};
