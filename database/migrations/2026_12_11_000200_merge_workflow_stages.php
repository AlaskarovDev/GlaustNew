<?php

use App\Support\Workflow\WorkflowDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The board had nine steps; now four (and «Tamamlandı»): the old steps' work is the checklist inside the new ones.
 * A company still on the built-in steps (none added by hand) is moved over: the first old step of a group becomes the
 * new step, the others' cards, checklist items and timeline go to it. Also: the company a user sees on the board.
 */
return new class extends Migration
{
    private const GROUPS = [
        'start' => ['contracts', 'seller_invoice'],
        'pricing' => ['calculation', 'buyer_documents', 'approval'],
        'payments' => ['buyer_payment', 'seller_payment'],
        'delivery' => ['logistics', 'closing'],
        'done' => ['done'],
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('board_company_id')->nullable()->constrained('companies')->nullOnDelete();
        });

        $defaults = collect(WorkflowDefaults::stages())->keyBy(fn ($s) => $s[0]);
        $oldKeys = collect(self::GROUPS)->flatten()->all();
        foreach (DB::table('workflow_stages')->distinct()->pluck('company_id') as $companyId) {
            $stages = DB::table('workflow_stages')->where('company_id', $companyId)->get()->keyBy('key');
            if ($stages->has('') || DB::table('workflow_stages')->where('company_id', $companyId)->whereNull('key')->exists()
                || array_diff($oldKeys, $stages->keys()->all()) || count($stages) !== count($oldKeys)) {
                continue;   // steps changed by the company: left as they are
            }
            DB::transaction(function () use ($companyId, $stages, $defaults) {
                $pos = 0;
                foreach (self::GROUPS as $newKey => $olds) {
                    [$key, $name, $color, $sla, $rule, $items] = $defaults[$newKey];
                    $keep = $stages[$olds[0]];
                    DB::table('workflow_stages')->where('id', $keep->id)->update(['key' => $key, 'name' => $name, 'color' => $color,
                        'position' => ++$pos, 'sla_days' => $sla, 'rule' => $rule, 'is_final' => $key === 'done', 'updated_at' => now(),
                        'checklist' => json_encode(array_map(fn ($it) => ['title' => $it[0], 'required' => $it[1], 'rule' => $it[2]], $items), JSON_UNESCAPED_UNICODE)]);
                    foreach ($olds as $i => $old) {
                        $id = $stages[$old]->id;
                        DB::table('workflow_items')->where('stage_id', $id)->update(['stage_id' => $keep->id, 'position' => DB::raw('position + '.($i * 20))]);
                        if ($id === $keep->id) {
                            continue;
                        }
                        DB::table('deal_workflows')->where('stage_id', $id)->update(['stage_id' => $keep->id]);
                        DB::table('workflow_events')->where('from_stage_id', $id)->update(['from_stage_id' => $keep->id]);
                        DB::table('workflow_events')->where('to_stage_id', $id)->update(['to_stage_id' => $keep->id]);
                        DB::table('workflow_stages')->where('id', $id)->delete();
                    }
                }
                DB::table('workflow_items')->where('company_id', $companyId)->where('rule', 'approval')->update(['title' => 'Fakturanı təsdiqlət']);
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('board_company_id');
        });
    }
};
