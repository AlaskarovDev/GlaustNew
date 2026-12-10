<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Layihə idarəetməsi (iş axını): every Trade is a card that moves through the company's stages, each with its time limit,
 * who does it and who does the next one, its checklist (some ticked by the system), comments and a timeline of every
 * move and hand-over. Separate from the «Layihələr» module (projects / tasks), which stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('key', 32)->nullable();          // the built-in stages; null for one the company added
            $table->string('name', 80);
            $table->string('color', 16)->default('slate');
            $table->unsignedInteger('position')->default(0);
            $table->unsignedSmallInteger('sla_days')->nullable();   // working days; past them the stage is late
            $table->unsignedSmallInteger('wip_limit')->nullable();
            $table->foreignId('default_assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rule', 32)->nullable();         // the system fact that completes the stage
            $table->json('checklist')->nullable();          // [{title, required, rule}]
            $table->boolean('is_final')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'position']);
        });

        Schema::create('deal_workflows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('workflow_stages');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('next_assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 10)->default('medium');
            $table->date('due_date')->nullable();           // the whole Trade's target date
            $table->dateTime('stage_entered_at');
            $table->dateTime('stage_due_at')->nullable();
            $table->boolean('manual_stage')->default(false); // placed by hand: the system does not move it on from here
            $table->unsignedInteger('position')->default(0);
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'stage_id']);
        });

        Schema::create('workflow_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('workflow_stages')->cascadeOnDelete();
            $table->string('title', 190);
            $table->boolean('required')->default(false);
            $table->string('rule', 32)->nullable();         // ticked by the system when the fact holds
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->dateTime('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index(['company_id', 'deal_id']);
        });

        Schema::create('workflow_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16);                     // created | moved | auto | handoff | next | comment | item | due
            $table->foreignId('from_stage_id')->nullable()->constrained('workflow_stages')->nullOnDelete();
            $table->foreignId('to_stage_id')->nullable()->constrained('workflow_stages')->nullOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'deal_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('calendar_token', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['calendar_token']);
            $table->dropColumn('calendar_token');
        });
        Schema::dropIfExists('workflow_events');
        Schema::dropIfExists('workflow_items');
        Schema::dropIfExists('deal_workflows');
        Schema::dropIfExists('workflow_stages');
    }
};
