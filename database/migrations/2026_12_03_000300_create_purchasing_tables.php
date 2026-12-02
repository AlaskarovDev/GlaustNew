<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Satınalma: orders to a seller, the receipts of the goods into a warehouse (each with its stock document) and the cost
 * allocations — freight, customs, insurance… spread over the receipts' lines by value, quantity, weight or equally, raising
 * the goods' cost (and with it the warehouse's average). Amounts in the document's currency and in AZN at CBAR of its day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('doc_no', 32);
            $t->date('date');
            $t->date('expected_date')->nullable();
            $t->foreignId('counterparty_id')->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $t->string('currency', 8);
            $t->decimal('total_amount', 18, 2)->default(0);
            $t->text('note')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'doc_no']);
        });
        Schema::create('purchase_order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('row_no');
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('qty', 18, 3);
            $t->decimal('price', 18, 4);
            $t->decimal('amount', 18, 2);
            $t->timestamps();
        });

        Schema::create('purchase_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('doc_no', 32);
            $t->date('date');
            $t->foreignId('counterparty_id')->constrained()->restrictOnDelete();
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $t->string('supplier_invoice_no', 64)->nullable();
            $t->date('supplier_invoice_date')->nullable();
            $t->string('currency', 8);
            $t->decimal('rate', 18, 8);                       // CBAR of the day
            $t->decimal('goods_amount', 18, 2)->default(0);   // in the currency
            $t->decimal('goods_azn', 18, 2)->default(0);
            $t->decimal('extra_azn', 18, 2)->default(0);      // allocated costs
            $t->foreignId('stock_document_id')->nullable()->constrained()->nullOnDelete();
            $t->text('note')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'doc_no']);
        });
        Schema::create('purchase_receipt_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_receipt_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('row_no');
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('purchase_order_line_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('stock_document_line_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('qty', 18, 3);
            $t->decimal('price', 18, 4);
            $t->decimal('amount', 18, 2);        // in the currency
            $t->decimal('amount_azn', 18, 2);
            $t->decimal('weight_kg', 18, 3)->nullable();
            $t->decimal('extra_azn', 18, 2)->default(0);
            $t->decimal('unit_cost_azn', 18, 4);
            $t->timestamps();
        });

        Schema::create('cost_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('doc_no', 32);
            $t->date('date');
            $t->string('method', 12);   // value | qty | weight | equal
            $t->decimal('total_azn', 18, 2)->default(0);
            $t->text('note')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'doc_no']);
        });
        Schema::create('cost_allocation_costs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cost_allocation_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 16);   // freight | customs | insurance | broker | bank | other
            $t->string('description')->nullable();
            $t->foreignId('counterparty_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('amount', 18, 2);
            $t->string('currency', 8);
            $t->decimal('rate', 18, 8);
            $t->decimal('amount_azn', 18, 2);
            $t->timestamps();
        });
        Schema::create('cost_allocation_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cost_allocation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_receipt_line_id')->constrained()->cascadeOnDelete();
            $t->decimal('base', 18, 4);        // its value / qty / weight / 1
            $t->decimal('share_azn', 18, 2);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['cost_allocation_lines', 'cost_allocation_costs', 'cost_allocations', 'purchase_receipt_lines', 'purchase_receipts', 'purchase_order_lines', 'purchase_orders'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
