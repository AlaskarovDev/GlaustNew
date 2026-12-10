<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The AI assistant at the corner of every page: a user's conversations with it (text, screenshots, files), and the
 * requests it passes on to the developer as tickets (mailed when opened).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_conversations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title', 190)->nullable();
            $t->timestamps();
            $t->index(['company_id', 'user_id', 'updated_at']);
        });
        Schema::create('assistant_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('conversation_id')->constrained('assistant_conversations')->cascadeOnDelete();
            $t->string('role', 12);           // user | assistant
            $t->json('content');              // the API's content blocks; files kept by path
            $t->json('meta')->nullable();     // page, usage, ticket
            $t->timestamp('created_at')->useCurrent();
            $t->index(['conversation_id', 'id']);
        });
        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('conversation_id')->nullable()->constrained('assistant_conversations')->nullOnDelete();
            $t->string('kind', 16)->default('feature');   // feature | bug | question
            $t->string('subject', 190);
            $t->text('request');
            $t->text('answer')->nullable();
            $t->string('page', 300)->nullable();
            $t->string('status', 16)->default('open');
            $t->timestamp('emailed_at')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('assistant_messages');
        Schema::dropIfExists('assistant_conversations');
    }
};
