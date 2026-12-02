<?php

namespace App\Http\Controllers;

use App\Models\Counterparty;
use App\Models\Project;
use App\Support\Export\SpreadsheetExporter;
use App\Support\ReconciliationAct;
use App\Tables\Column;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Üzləşmə aktları: every buyer and project with what was billed, paid and is left — and each act in full, to print or export. */
class ReconciliationController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('crm.view');
        $rows = collect(ReconciliationAct::overview());
        $state = $request->query('state');
        if (in_array($state, ['owes_us', 'we_owe', 'settled'], true)) {
            $rows = $rows->filter(function ($r) use ($state) {
                $b = collect($r['totals'])->pluck('balance');

                return match ($state) {
                    'owes_us' => $b->contains(fn ($v) => $v > 0.005),
                    'we_owe' => $b->contains(fn ($v) => $v < -0.005),
                    default => $b->every(fn ($v) => abs($v) < 0.005),
                };
            });
        }

        return view('reconciliation.index', ['rows' => $rows->values(), 'state' => $state,
            'projects' => Project::withTrashed()->get(['id', 'code', 'name'])->keyBy('id')]);
    }

    public function show(Request $request, Counterparty $counterparty): View|Response
    {
        $this->authorize('crm.view');
        $valid = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $from = $valid($request->query('from'));
        $to = $valid($request->query('to')) ?? today()->toDateString();
        $projectId = $request->integer('project_id') ?: null;
        $act = ReconciliationAct::build($counterparty, $projectId, $from, $to);
        $project = $projectId ? Project::withTrashed()->find($projectId) : null;

        if ($request->query('format') === 'xlsx') {
            $this->authorize('crm.export');
            $cols = [
                Column::make(__('Tarix'), 'date'),
                Column::make(__('Sənəd'), 'doc'),
                Column::make(__('Təsvir'), 'text'),
                Column::make(__('Valyuta'), 'cur'),
                Column::make(__('Debet (borc artır)'), 'debit', 'money', total: true),
                Column::make(__('Kredit (ödəniş)'), 'credit', 'money', total: true),
                Column::make(__('Qalıq'), 'balance', 'money'),
            ];

            return app(SpreadsheetExporter::class)->download(__('Üzləşmə aktı').' · '.$counterparty->name, $cols, $act['entries'],
                'uzlesme-akti-'.\Illuminate\Support\Str::slug($counterparty->name).'-'.$to.'.xlsx',
                array_filter([($from ? azdate($from) : __('başlanğıcdan')).' — '.azdate($to), $project ? __('Layihə').': '.$project->name : null]));
        }

        return view('reconciliation.show', ['cp' => $counterparty, 'act' => $act, 'from' => $from, 'to' => $to, 'projectId' => $projectId, 'project' => $project,
            'projects' => Project::whereHas('deals', fn ($q) => $q->where('counterparty_id', $counterparty->id))->orderBy('name')->get(['id', 'code', 'name']),
            'company' => tenant()]);
    }
}
