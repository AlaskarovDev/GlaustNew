<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Packing list from the manufacturer's files: the converted table lives on the document (its own
 * columns and rows, nothing of the manufacturer's dropped); each conversion is a run with its status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_documents', function (Blueprint $t) {
            $t->json('packing_table')->nullable()->after('lines');
        });
        Schema::create('packing_ai_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sales_document_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 12)->default('queued');   // queued, running, done, failed
            $t->json('files')->nullable();
            $t->json('previous')->nullable();              // the document's table before this run (undo)
            $t->text('error')->nullable();
            $t->json('usage')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['sales_document_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packing_ai_runs');
        Schema::table('sales_documents', fn (Blueprint $t) => $t->dropColumn('packing_table'));
    }
};
