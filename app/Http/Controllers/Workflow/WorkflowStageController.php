<?php

namespace App\Http\Controllers\Workflow;

use App\Http\Controllers\Controller;
use App\Models\DealWorkflow;
use App\Models\User;
use App\Models\WorkflowStage;
use App\Support\Workflow\WorkflowRules;
use App\Support\Workflow\WorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The company's stages: names, order, time limits, default doers, the system fact that ends each, its checklist. */
class WorkflowStageController extends Controller
{
    public function __construct(private WorkflowService $wf) {}

    public function edit(): View
    {
        $stages = $this->wf->stages()->loadCount('cards');

        return view('workflow.settings', ['stages' => $stages, 'users' => User::forTenant()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'rules' => WorkflowRules::RULES]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rows = array_values((array) $request->input('stages', []));
        $request->merge(['stages' => $rows]);
        $request->validate([
            'stages' => ['required', 'array', 'min:2', 'max:30'],
            'stages.*.id' => ['nullable', 'integer'],
            'stages.*.name' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'stages.*.color' => ['required', 'in:'.implode(',', WorkflowStage::COLORS)],
            'stages.*.sla_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'stages.*.wip_limit' => ['nullable', 'integer', 'min:1', 'max:999'],
            'stages.*.default_assignee_id' => ['nullable', 'integer'],
            'stages.*.rule' => ['nullable', 'in:'.implode(',', array_keys(WorkflowRules::RULES))],
            'stages.*.checklist' => ['nullable', 'string', 'max:5000'],
            'final' => ['required', 'integer', 'min:0'],
        ], [], ['stages.*.name' => __('Addımın adı'), 'stages.*.sla_days' => __('Müddət'), 'stages.*.wip_limit' => __('Limit')]);
        if ((int) $request->input('final') >= count($rows)) {
            throw ValidationException::withMessages(['final' => __('Son addımı seçin.')]);
        }
        $existing = WorkflowStage::all()->keyBy('id');
        $userIds = User::forTenant()->pluck('id')->all();
        $kept = [];

        DB::transaction(function () use ($rows, $existing, $userIds, $request, &$kept) {
            foreach ($rows as $i => $r) {
                $assignee = ! empty($r['default_assignee_id']) && in_array((int) $r['default_assignee_id'], $userIds, true) ? (int) $r['default_assignee_id'] : null;
                $data = ['name' => trim($r['name']), 'color' => $r['color'], 'position' => $i + 1, 'sla_days' => ($r['sla_days'] ?? null) ?: null,
                    'wip_limit' => ($r['wip_limit'] ?? null) ?: null, 'default_assignee_id' => $assignee, 'rule' => ($r['rule'] ?? null) ?: null,
                    'is_final' => (int) $request->input('final') === $i, 'checklist' => self::parseChecklist((string) ($r['checklist'] ?? ''), $existing[(int) ($r['id'] ?? 0)] ?? null)];
                if (! empty($r['id']) && isset($existing[(int) $r['id']])) {
                    $existing[(int) $r['id']]->update($data);
                    $kept[] = (int) $r['id'];
                } else {
                    $kept[] = WorkflowStage::create($data)->id;
                }
            }
            foreach ($existing->except($kept) as $gone) {
                if (DealWorkflow::where('stage_id', $gone->id)->exists()) {
                    throw ValidationException::withMessages(['stages' => __('«:s» addımında kartlar var — əvvəlcə onları başqa addıma keçirin.', ['s' => $gone->name])]);
                }
                $gone->delete();
            }
        });

        return redirect()->route('workflow.settings')->with('success', __('Addımlar yadda saxlanıldı. Yeni yoxlama siyahıları yeni kartlara tətbiq olunur.'));
    }

    /** One item per line; «*» at the start: required. The system's items keep their fact when their title is kept. */
    private static function parseChecklist(string $text, ?WorkflowStage $stage): array
    {
        $old = collect((array) $stage?->checklist)->keyBy(fn ($it) => mb_strtolower($it['title']));
        $out = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $required = str_starts_with($line, '*');
            $title = mb_substr(trim(ltrim($line, '*')), 0, 190);
            $out[] = ['title' => $title, 'required' => $required, 'rule' => $old[mb_strtolower($title)]['rule'] ?? null];
        }

        return $out;
    }
}
