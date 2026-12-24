<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A buyer document sent by e-mail from the user's own connected mailbox: its SMTP server (empty — found from the
 * IMAP server), and on the document when and to whom it last went.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_accounts', function (Blueprint $t) {
            $t->string('smtp_host', 190)->nullable()->after('folder');
            $t->unsignedSmallInteger('smtp_port')->nullable()->after('smtp_host');
            $t->string('smtp_encryption', 8)->nullable()->after('smtp_port');   // ssl | tls (STARTTLS)
        });
        Schema::table('sales_documents', function (Blueprint $t) {
            $t->dateTime('emailed_at')->nullable();
            $t->string('emailed_to', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mail_accounts', function (Blueprint $t) {
            $t->dropColumn(['smtp_host', 'smtp_port', 'smtp_encryption']);
        });
        Schema::table('sales_documents', function (Blueprint $t) {
            $t->dropColumn(['emailed_at', 'emailed_to']);
        });
    }
};
