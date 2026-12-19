<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// A deleted order no longer holds its number (see Deal::booted): those deleted before give theirs back too.
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('deals')->whereNotNull('deleted_at')->get(['id', 'code']) as $d) {
            if (! str_ends_with((string) $d->code, ' ~'.$d->id)) {
                DB::table('deals')->where('id', $d->id)->update(['code' => mb_substr((string) $d->code, 0, 20).' ~'.$d->id]);
            }
        }
    }

    public function down(): void {}
};
