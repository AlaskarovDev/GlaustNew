<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anbar: the company's warehouses, its goods catalogue, the stock documents (receipt from a seller invoice, issue to a buyer,
 * transfer, opening, count, write-off, consumption) and one ledger of their movements — what every balance, card and value
 * is read from. Costs in AZN (a price in another currency at CBAR of the document's day).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 16);
            $t->string('name');
            $t->string('type', 16)->default('main');   // main | regional | transit | customs | quarantine
            $t->string('address')->nullable();
            $t->string('responsible')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['company_id', 'code']);
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 64)->nullable();      // the seller's Product Code
            $t->string('name');
            $t->string('hs_code', 20)->nullable();
            $t->string('uom', 16)->nullable();
            $t->decimal('min_qty', 18, 3)->nullable();   // «az qalıb» below this
            $t->text('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['company_id', 'code']);
        });

        Schema::create('stock_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('doc_no', 32);
            $t->string('type', 16);   // receipt | issue | transfer | opening | count | write_off | consumption
            $t->date('date');
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('to_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $t->date('received_date')->nullable();   // a transfer: in the other warehouse from this day (in between: on the road)
            $t->foreignId('counterparty_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('reason', 32)->nullable();
            $t->text('note')->nullable();
            $t->decimal('total_qty', 18, 3)->default(0);
            $t->decimal('total_cost', 18, 2)->default(0);   // AZN
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('cancel_reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'doc_no']);
            $t->index(['company_id', 'type', 'date']);
        });

        Schema::create('stock_document_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_document_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('row_no');
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('qty', 18, 3);                       // > 0; a count line: the difference, signed
            $t->decimal('system_qty', 18, 3)->nullable();    // a count: the system's balance then
            $t->decimal('counted_qty', 18, 3)->nullable();   // a count: what was counted
            $t->decimal('price', 18, 4)->nullable();         // as entered, in its currency
            $t->string('currency', 8)->nullable();
            $t->decimal('rate', 18, 8)->nullable();          // CBAR of the day
            $t->decimal('unit_cost', 18, 4)->nullable();     // AZN
            $t->string('note')->nullable();
            $t->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_document_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_document_line_id')->nullable()->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('qty', 18, 3);                       // + in, − out
            $t->decimal('unit_cost', 18, 4)->nullable();     // AZN: an incoming cost (receipt, opening); null — at the average
            $t->timestamps();
            $t->index(['company_id', 'product_id', 'date']);
            $t->index(['company_id', 'warehouse_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_document_lines');
        Schema::dropIfExists('stock_documents');
        Schema::dropIfExists('products');
        Schema::dropIfExists('warehouses');
    }
};
