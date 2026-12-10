<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Invoices no longer lock: a "temporarily unlocked" invoice is simply an approved one. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('invoices')->where('approval_status', 'unlocked')->update(['approval_status' => 'approved']);
    }

    public function down(): void {}
};
