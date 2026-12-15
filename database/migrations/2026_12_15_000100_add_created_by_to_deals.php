<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Who created a Trade. Older Trades take it from the audit log's "created" entry.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->after('responsible_id')->constrained('users')->nullOnDelete();
        });

        $rows = DB::table('audit_logs')->where('auditable_type', 'deal')->where('action', 'created')
            ->whereNotNull('user_id')->orderBy('id')->get(['auditable_id', 'user_id']);
        foreach ($rows->unique('auditable_id') as $r) {
            if (DB::table('users')->where('id', $r->user_id)->exists()) {
                DB::table('deals')->where('id', $r->auditable_id)->whereNull('created_by')->update(['created_by' => $r->user_id]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
