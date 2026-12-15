<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Trades made before the creator was recorded: take it from the audit log's "created" entry.
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('audit_logs')->where('auditable_type', 'deal')->where('action', 'created')
            ->whereNotNull('user_id')->orderBy('id')->get(['auditable_id', 'user_id']);
        foreach ($rows->unique('auditable_id') as $r) {
            DB::table('deals')->where('id', $r->auditable_id)->whereNull('created_by')->update(['created_by' => $r->user_id]);
        }
    }

    public function down(): void {}
};
