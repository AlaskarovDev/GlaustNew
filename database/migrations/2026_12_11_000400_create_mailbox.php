<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The mailbox: each user connects their own mail (IMAP), new letters land here and Claude reads them — what it is
 * about, which Trade, who wrote, where that Trade stands — and the user gets a pop-up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('email', 190);
            $t->string('host', 190);
            $t->unsignedSmallInteger('port')->default(993);
            $t->string('encryption', 8)->default('ssl');   // ssl | tls (STARTTLS) | none
            $t->string('username', 190);
            $t->text('password');                          // encrypted
            $t->string('folder', 120)->default('INBOX');
            $t->unsignedBigInteger('uid_validity')->nullable();
            $t->unsignedBigInteger('last_uid')->default(0);
            $t->boolean('active')->default(true);
            $t->dateTime('last_sync_at')->nullable();
            $t->text('last_error')->nullable();
            $t->unsignedInteger('failures')->default(0);
            $t->timestamps();
            $t->unique(['company_id', 'user_id']);
        });

        Schema::create('mail_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained('mail_accounts')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('uid');
            $t->string('message_id', 250)->nullable();
            $t->string('from_email', 190)->nullable();
            $t->string('from_name', 190)->nullable();
            $t->text('to')->nullable();
            $t->text('cc')->nullable();
            $t->string('subject', 500)->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->longText('body')->nullable();               // plain text (HTML letters turned into text)
            $t->boolean('truncated')->default(false);
            $t->json('attachments')->nullable();            // [{name, mime, size, path}]
            $t->string('status', 12)->default('pending');   // pending | running | done | failed | skipped
            $t->string('category', 20)->nullable();
            $t->string('urgency', 8)->nullable();
            $t->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('counterparty_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('deal_by_hand')->default(false);
            $t->json('analysis')->nullable();               // {summary, sender, deal_reason, status, action}
            $t->text('error')->nullable();
            $t->dateTime('analyzed_at')->nullable();
            $t->dateTime('notified_at')->nullable();        // the pop-up was closed
            $t->dateTime('read_at')->nullable();
            $t->timestamps();
            $t->unique(['account_id', 'uid']);
            $t->index(['company_id', 'user_id', 'sent_at']);
            $t->index(['company_id', 'deal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_messages');
        Schema::dropIfExists('mail_accounts');
    }
};
