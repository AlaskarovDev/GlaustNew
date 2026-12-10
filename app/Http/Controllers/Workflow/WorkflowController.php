<?php

namespace App\Http\Controllers\Workflow;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Deal;
use App\Models\DealWorkflow;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowItem;
use App\Models\WorkflowStage;
use App\Support\Tenancy\Tenant;
use App\Support\Workflow\WorkflowRules;
use App\Support\Workflow\WorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Layihə idarəetməsi — the board of the Trades (Kanban, calendar, list, statistics), one company or all the user's
 * companies at once. A card's actions run in the card's own company, with the user's permissions there.
 * Separate from the «Layihələr» module.
 */
class WorkflowController extends Controller
{
    public const VIEWS = ['board', 'calendar', 'list', 'stats'];

    public function __construct(private WorkflowService $wf, private Tenant $tenant) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'board';
        $scope = $this->scope($request);
        $all = $scope === 'all';
        $companies = $this->companies($user, $scope);
        $f = ['mine' => $request->boolean('mine'), 'late' => $request->boolean('late'), 'q' => trim((string) $request->query('q')),
            'assignee' => (int) $request->query('assignee') ?: null, 'done' => $request->boolean('done')];

        $cards = collect();
        $columns = [];
        $people = collect();
        foreach ($companies as $company) {
            $this->tenant->runAs($company, function () use ($company, $user, $f, &$cards, &$columns, &$people) {
                $this->wf->sync($company);
                foreach ($this->wf->stages() as $s) {
                    $columns[$s->matchKey()] ??= ['key' => $s->matchKey(), 'name' => $s->name, 'color' => $s->color, 'wip' => $s->wip_limit, 'sla' => $s->sla_days, 'final' => $s->is_final];
                }
                $people = $people->merge(User::forTenant()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']));
                $q = DealWorkflow::with(['deal.counterparty', 'deal.supplier', 'deal.project', 'deal.invoices', 'stage', 'assignee', 'nextAssignee'])
                    ->withCount([
                        'items as items_total' => fn ($w) => $w->whereColumn('workflow_items.stage_id', 'deal_workflows.stage_id'),
                        'items as items_done' => fn ($w) => $w->whereColumn('workflow_items.stage_id', 'deal_workflows.stage_id')->whereNotNull('done_at'),
                        'events as comments_count' => fn ($w) => $w->where('type', 'comment'),
                    ]);
                if (! $f['done']) {   // finished ones: the last 30 days only, unless asked
                    $q->where(fn ($w) => $w->whereNull('finished_at')->orWhere('finished_at', '>=', now()->subDays(30)));
                }
                if ($f['mine']) {
                    $q->where(fn ($w) => $w->where('assignee_id', $user->id)->orWhere('next_assignee_id', $user->id));
                }
                if ($f['assignee']) {
                    $q->where('assignee_id', $f['assignee']);
                }
                if ($f['late']) {
                    $q->whereNull('finished_at')->where('stage_due_at', '<', now());
                }
                $list = $q->orderBy('position')->orderBy('stage_due_at')->get();
                // the work of the card's stage, and the first open one: where it is done in the system
                $work = WorkflowItem::whereIn('deal_id', $list->pluck('deal_id'))->orderBy('position')->orderBy('id')->get()->groupBy('deal_id');
                foreach ($list as $card) {
                    if (! $card->deal) {
                        continue;
                    }
                    $card->stage_items = ($work[$card->deal_id] ?? collect())->where('stage_id', $card->stage_id)->values();
                    $now = $card->stage_items->first(fn ($it) => ! $it->done_at);
                    $card->now_id = $now?->id;
                    $card->now_title = $now?->title;
                    $card->now_url = $now && $company->id === (int) $user->company_id ? WorkflowRules::url($card->deal, $now->rule) : null;   // another company's pages open after switching to it
                    if ($f['q'] !== '' && ! Str::contains(mb_strtolower($card->deal->code.' '.$card->deal->title.' '.$card->deal->counterparty?->name.' '.$card->deal->supplier?->name.' '.$card->deal->project?->name), mb_strtolower($f['q']))) {
                        continue;
                    }
                    $card->setRelation('company', $company);
                    $card->can_update = $user->canIn($company, 'projects.update');
                    $cards->push($card);
                }
            });
        }
        $people = $people->unique('id')->sortBy('name')->values();
        $choices = $this->companies($user, 'all');
        $data = compact('view', 'all', 'scope', 'companies', 'choices', 'f', 'cards', 'columns', 'people')
            + ['multi' => $choices->count() > 1, 'pinned' => $user->board_company_id ? (int) $user->board_company_id : 'all'];

        if ($view === 'calendar') {
            $data += $this->calendar($request, $companies, $cards);
        } elseif ($view === 'stats') {
            $data += $this->stats($companies, $cards);
        }

        return view('workflow.index', $data);
    }

    /** The card in a drawer (or as a page): steps, checklist, who had it how long, timeline, comments. */
    public function show(Request $request, int $company, int $deal): \Illuminate\Http\Response|RedirectResponse
    {
        if (! $request->ajax()) {   // a link to a card: the board, with the card open on it
            return redirect()->route('workflow.index', ['open' => $company.'-'.$deal]);
        }

        return $this->onCard($request, $company, $deal, 'projects.view', function (Company $c, DealWorkflow $card) use ($request) {
            $stages = $this->wf->stages();
            $events = WorkflowEvent::with(['user', 'fromStage', 'toStage', 'fromUser', 'toUser'])->where('deal_id', $card->deal_id)->orderBy('id')->get();
            $items = WorkflowItem::with(['assignee', 'doneBy'])->where('deal_id', $card->deal_id)->orderBy('position')->orderBy('id')->get()->groupBy('stage_id');
            $durations = $this->wf->durations($card, $events);
            $users = User::forTenant()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']);
            $card->load(['deal.counterparty', 'deal.supplier', 'deal.project', 'deal.invoices', 'deal.salesDocuments', 'deal.logisticsActs', 'stage', 'assignee', 'nextAssignee']);
            $facts = WorkflowRules::facts($card->deal);

            // rendered here, in the card's company: whatever the view reads comes from there
            return response(view('workflow._card', [
                'company' => $c, 'card' => $card, 'stages' => $stages, 'events' => $events, 'items' => $items, 'durations' => $durations,
                'users' => $users, 'facts' => $facts, 'canUpdate' => $request->user()->canIn($c, 'projects.update'),
                'back' => $request->query('back', route('workflow.index')),
            ])->render());
        });
    }

    /** Drag and drop: the card into another column (and its order there). AJAX: 200 {ok}. */
    public function move(Request $request, int $company, int $deal): JsonResponse
    {
        try {
            return $this->onCard($request, $company, $deal, 'projects.update', function (Company $c, DealWorkflow $card) use ($request) {
                $key = (string) $request->input('stage');
                $target = $this->wf->stages()->first(fn ($s) => $s->matchKey() === $key || (string) $s->id === $key);
                if (! $target) {
                    return response()->json(['ok' => false, 'message' => __(':company şirkətində bu addım yoxdur.', ['company' => $c->name])]);
                }
                $force = $request->boolean('force') && $request->user()->canIn($c, 'settings.update');
                $order = array_map('intval', (array) $request->input('order', []));
                $this->wf->move($card, $target, $request->user(), $force, $order ?: null);

                return response()->json(['ok' => true, 'stage' => $target->name]);
            });
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first()]);
        }
    }

    /** The same move from the card's form (a select), back to the board. */
    public function moveForm(Request $request, int $company, int $deal): RedirectResponse
    {
        return $this->onCard($request, $company, $deal, 'projects.update', function (Company $c, DealWorkflow $card) use ($request) {
            $target = WorkflowStage::find((int) $request->input('stage_id'));
            abort_unless($target, 404);
            $this->wf->move($card, $target, $request->user(), $request->boolean('force') && $request->user()->canIn($c, 'settings.update'));

            return $this->backToCard($request, $c, $card, __('Addım: :s', ['s' => $target->name]));
        });
    }

    public function handoff(Request $request, int $company, int $deal): RedirectResponse
    {
        return $this->onCard($request, $company, $deal, 'projects.update', function (Company $c, DealWorkflow $card) use ($request) {
            $data = $request->validate(['user_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:1000']], [], ['user_id' => __('İstifadəçi')]);
            $to = User::forTenant()->where('is_active', true)->findOrFail($data['user_id']);
            $this->wf->handoff($card, $to, $request->user(), $data['note'] ?? null);

            return $this->backToCard($request, $c, $card, __(':name-ə ötürüldü.', ['name' => $to->name]));
        });
    }

    public function next(Request $request, int $company, int $deal): RedirectResponse
    {
        return $this->onCard($request, $company, $deal, 'projects.update', function (Company $c, DealWorkflow $card) use ($request) {
            $id = (int) $request->input('user_id');
            $next = $id ? User::forTenant()->where('is_active', true)->findOrFail($id) : null;
            $this->wf->setNext($card, $next, $request->user());

            return $this->backToCard($request, $c, $card, __('Növbəti addımı edən: :n', ['n' => $next?->name ?? '—']));
        });
    }

    public function meta(Request $request, int $company, int $deal): RedirectResponse
    {
        return $this->onCard($request, $company, $deal, 'projects.update', function (Company $c, DealWorkflow $card) use ($request) {
            $data = $request->validate(['priority' => ['required', 'in:'.implode(',', array_keys(config('glaust.statuses.priority')))],
                'due_date' => ['nullable', 'date'], 'stage_due_at' => ['nullable', 'date']], [], ['due_date' => __('Son tarix'), 'stage_due_at' => __('Addımın son müddəti')]);
            $before = [$card->priority, $card->due_date?->toDateString(), $card->stage_due_at?->toDateString()];
            $card->update(['priority' => $data['priority'], 'due_date' => $data['due_date'] ?? null,
                'stage_due_at' => isset($data['stage_due_at']) ? CarbonImmutable::parse($data['stage_due_at'])->setTime(18, 0) : $card->stage_due_at]);
            $after = [$card->priority, $card->due_date?->toDateString(), $card->stage_due_at?->toDateString()];
            if ($before !== $after) {
                $this->wf->log($card->deal_id, 'due', ['user_id' => $request->user()->id, 'meta' => ['priority' => $card->priority, 'due_date' => $after[1], 'stage_due' => $after[2]]]);
            }

            return $this->backToCard($request, $c, $card, __('Yadda saxlanıldı.'));
        });
    }

    public function comment(Request $request, int $company, int $deal): RedirectResponse
    {
        return $this->onCard($request, $company, $deal, 'projects.view', function (Company $c, DealWorkflow $card) use ($request) {
            $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'mentions' => ['array'], 'mentions.*' => ['integer']], [], ['body' => __('Şərh')]);
            $this->wf->comment($card, $request->user(), trim($data['body']), $data['mentions'] ?? []);

            return $this->backToCard($request, $c, $card, __('Şərh əlavə edildi.'));
        });
    }

    public function storeItem(Request $request, int $company, int $deal): RedirectResponse
    {
        return $this->onCard($request, $company, $deal, 'projects.update', function (Company $c, DealWorkflow $card) use ($request) {
            $data = $request->validate(['title' => ['required', 'string', 'max:190'], 'stage_id' => ['required', 'integer'], 'required' => ['boolean'],
                'assignee_id' => ['nullable', 'integer'], 'due_date' => ['nullable', 'date']], [], ['title' => __('İş')]);
            $stage = WorkflowStage::findOrFail($data['stage_id']);
            $assignee = ! empty($data['assignee_id']) ? User::forTenant()->findOrFail($data['assignee_id']) : null;
            $it = WorkflowItem::create(['deal_id' => $card->deal_id, 'stage_id' => $stage->id, 'title' => trim($data['title']), 'required' => (bool) ($data['required'] ?? false),
                'assignee_id' => $assignee?->id, 'due_date' => $data['due_date'] ?? null,
                'position' => (int) WorkflowItem::where('deal_id', $card->deal_id)->where('stage_id', $stage->id)->max('position') + 1]);
            $this->wf->log($card->deal_id, 'item', ['user_id' => $request->user()->id, 'to_user_id' => $assignee?->id, 'body' => __('İş əlavə edildi: :t', ['t' => $it->title]), 'to_stage_id' => $stage->id]);
            if ($assignee && $assignee->id !== $request->user()->id) {
                $this->wf->notify($assignee->id, $card, 'workflow_handoff', __(':code · sizə iş verildi: :t', ['code' => $card->deal->code, 't' => $it->title]),
                    $it->due_date ? __('son tarix :d', ['d' => $it->due_date->format('d.m.Y')]) : null, 'item-new:'.$it->id);
            }

            return $this->backToCard($request, $c, $card, __('İş əlavə edildi.'));
        });
    }

    public function toggleItem(Request $request, int $company, int $deal, int $item): RedirectResponse
    {
        return $this->onCard($request, $company, $deal, 'projects.update', function (Company $c, DealWorkflow $card) use ($request, $item) {
            $it = WorkflowItem::where('deal_id', $card->deal_id)->findOrFail($item);
            if ($it->rule && WorkflowRules::holds($card->deal, $it->rule)) {
                return $this->backToCard($request, $c, $card, null, __('Bu iş sistemdə görülüb — özü işarələnir.'));
            }
            $done = ! $it->done_at;
            $it->update(['done_at' => $done ? now() : null, 'done_by' => $done ? $request->user()->id : null]);
            $this->wf->log($card->deal_id, 'item', ['user_id' => $request->user()->id, 'body' => ($done ? '✓ ' : '↺ ').$it->title, 'to_stage_id' => $it->stage_id]);

            return $this->backToCard($request, $c, $card, null);
        });
    }

    public function destroyItem(Request $request, int $company, int $deal, int $item): RedirectResponse
    {
        return $this->onCard($request, $company, $deal, 'projects.update', function (Company $c, DealWorkflow $card) use ($request, $item) {
            $it = WorkflowItem::where('deal_id', $card->deal_id)->findOrFail($item);
            if ($it->rule) {
                return $this->backToCard($request, $c, $card, null, __('Sistemin işi silinmir.'));
            }
            $this->wf->log($card->deal_id, 'item', ['user_id' => $request->user()->id, 'body' => __('İş silindi: :t', ['t' => $it->title]), 'to_stage_id' => $it->stage_id]);
            $it->delete();

            return $this->backToCard($request, $c, $card, __('İş silindi.'));
        });
    }

    /** «Yenilə»: the system facts read again now for the companies on the board. */
    public function sync(Request $request): RedirectResponse
    {
        $moved = 0;
        foreach ($this->companies($request->user(), $this->scope($request)) as $company) {
            $moved += $this->tenant->runAs($company, fn () => $this->wf->sync($company, 60, true));
        }

        return back()->with('success', $moved ? __(':n kart sistemə görə irəlilədi.', ['n' => $moved]) : __('Lövhə sistemlə eynidir.'));
    }

    /** The user's personal calendar link (for Google Calendar, Outlook, iPhone): made once, made anew on request. */
    public function calendarToken(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['calendar_token' => Str::random(48)])->save();

        return back()->with('success', __('Yeni təqvim linki yaradıldı — köhnə link artıq işləmir.'));
    }

    /** «Həmişə bu şirkətdən göstər»: the company (or all of them) the board opens with for this user. */
    public function boardCompany(Request $request): RedirectResponse
    {
        $user = $request->user();
        $id = $request->input('company') === 'all' ? null : (int) $request->input('company');
        if ($id && ! $this->companies($user, 'all')->contains('id', $id)) {
            return back()->with('error', __('Bu şirkətə baxmaq icazəniz yoxdur.'));
        }
        $user->forceFill(['board_company_id' => $id])->save();
        $name = $id ? Company::find($id)?->name : __('Bütün şirkətlər');

        return redirect()->route('workflow.index', array_filter(['view' => $request->input('view'), 'scope' => $id ?? 'all']))
            ->with('success', __('Lövhə sizin üçün həmişə «:n» ilə açılacaq.', ['n' => $name]));
    }

    /** What the board shows: «all», or a company id — asked in the link, else the user's choice, else all. */
    private function scope(Request $request): string|int
    {
        $s = $request->input('scope');
        if ($s === 'all') {
            return 'all';
        }
        if (is_numeric($s) && (int) $s > 0) {
            return (int) $s;
        }

        return $request->user()->board_company_id ? (int) $request->user()->board_company_id : 'all';
    }

    /** The companies on the board: one of the user's companies, or every one where they may see the projects. */
    private function companies(User $user, string|int $scope): Collection
    {
        $current = tenant();
        $mine = $user->companies()->get()->filter(fn (Company $c) => $c->isUsable() && $user->canIn($c, 'projects.view'))
            ->sortBy(fn ($c) => $c->id === $current->id ? '' : $c->name)->values();
        if ($mine->isEmpty()) {
            return collect([$current]);
        }
        if ($scope === 'all') {
            return $mine;
        }
        $one = $mine->firstWhere('id', (int) $scope);

        return collect([$one ?? $current]);
    }

    /** Runs the action in the card's company, with the user's permission there checked. */
    private function onCard(Request $request, int $companyId, int $dealId, string $ability, callable $fn): mixed
    {
        $user = $request->user();
        $company = Company::find($companyId);
        abort_unless($company && ((int) $user->company_id === $companyId || $user->membershipIn($companyId)), 404);
        abort_unless($user->canIn($company, $ability), 403);

        return $this->tenant->runAs($company, function () use ($company, $dealId, $fn) {
            $deal = Deal::findOrFail($dealId);
            $card = $deal->workflow ?? $this->wf->place($deal, $this->wf->stages());
            abort_unless($card, 404);
            $card->setRelation('deal', $deal);

            return $fn($company, $card);
        });
    }

    private function backToCard(Request $request, Company $c, DealWorkflow $card, ?string $ok, ?string $error = null): RedirectResponse
    {
        $back = (string) $request->input('back', route('workflow.index'));
        if (! Str::startsWith($back, [url('/'), '/'])) {
            $back = route('workflow.index');
        }
        $back = preg_replace('/([?&])open=[^&]*&?/', '$1', $back);
        $back = rtrim($back, '?&').(str_contains($back, '?') ? '&' : '?').'open='.$c->id.'-'.$card->deal_id;
        $r = redirect()->to($back);

        return $error ? $r->with('error', $error) : ($ok ? $r->with('success', $ok) : $r);
    }

    private function calendar(Request $request, Collection $companies, Collection $cards): array
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : now()->format('Y-m'));
        $from = $month->startOfMonth()->startOfWeek();
        $to = $month->endOfMonth()->endOfWeek();
        $events = [];
        $put = function ($date, array $e) use (&$events, $from, $to) {
            if ($date && $date->between($from, $to->endOfDay())) {
                $events[$date->format('Y-m-d')][] = $e;
            }
        };
        foreach ($cards as $card) {
            $key = $card->company->id.'-'.$card->deal_id;
            if ($card->stage_due_at && ! $card->isFinished()) {
                $put(CarbonImmutable::instance($card->stage_due_at), ['kind' => 'stage', 'title' => $card->deal->code.' · '.__((string) $card->stage?->name), 'open' => $key,
                    'late' => $card->isLate(), 'color' => $card->stage?->color, 'who' => $card->assignee?->name]);
            }
            if ($card->due_date && ! $card->isFinished()) {
                $put(CarbonImmutable::instance($card->due_date), ['kind' => 'deal', 'title' => '🏁 '.$card->deal->code.' '.__('bitməlidir'), 'open' => $key,
                    'late' => $card->due_date->lt(today()), 'color' => 'rose', 'who' => $card->assignee?->name]);
            }
            if ($card->finished_at) {
                $put(CarbonImmutable::instance($card->finished_at), ['kind' => 'done', 'title' => '✓ '.$card->deal->code, 'open' => $key, 'late' => false, 'color' => 'green', 'who' => null]);
            }
        }
        foreach ($companies as $company) {
            $ids = $cards->filter(fn ($c) => $c->company->id === $company->id)->pluck('deal_id');
            $this->tenant->runAs($company, function () use ($ids, $company, $from, $to, $put) {
                foreach (WorkflowItem::with(['deal', 'assignee'])->whereIn('deal_id', $ids)->whereNull('done_at')->whereNotNull('due_date')
                    ->whereBetween('due_date', [$from->toDateString(), $to->toDateString()])->get() as $it) {
                    $put(CarbonImmutable::instance($it->due_date), ['kind' => 'item', 'title' => $it->deal?->code.' · '.__($it->title), 'open' => $company->id.'-'.$it->deal_id,
                        'late' => $it->isLate(), 'color' => 'blue', 'who' => $it->assignee?->name]);
                }
            });
        }

        return ['month' => $month, 'calFrom' => $from, 'calTo' => $to, 'events' => $events];
    }

    /**
     * The board's numbers: where the Trades stay (and against the stage's limit), who has how much and how long it has
     * been with them, how many start and finish a month, how old the open work is.
     */
    private function stats(Collection $companies, Collection $cards): array
    {
        $stageHours = [];   // matchKey => [hours…] of finished stage visits (last 180 days)
        $onTime = [0, 0];   // finished stage visits within / past the limit
        $cycle = [];
        $monthly = [];
        $started = [];
        $held = [];         // user name => hours with them (the open cards on the board)
        $doneItems = [];    // user name => work ticked in 30 days
        $ids = $cards->groupBy(fn ($c) => $c->company->id)->map(fn ($g) => $g->pluck('deal_id'));
        foreach ($companies as $company) {
            $this->tenant->runAs($company, function () use ($company, $ids, $cards, &$stageHours, &$onTime, &$cycle, &$monthly, &$started, &$held, &$doneItems) {
                $stages = $this->wf->stages()->keyBy('id');
                $since = now()->subDays(180);
                $events = WorkflowEvent::whereIn('type', ['created', 'moved', 'auto'])->where('created_at', '>=', $since->copy()->subDays(60))->orderBy('deal_id')->orderBy('id')->get()->groupBy('deal_id');
                foreach ($events as $list) {
                    $prev = null;
                    foreach ($list as $e) {
                        if ($prev && $prev->to_stage_id && isset($stages[$prev->to_stage_id]) && $e->created_at->gte($since)) {
                            $st = $stages[$prev->to_stage_id];
                            $h = $prev->created_at->diffInMinutes($e->created_at) / 60;
                            $stageHours[$st->matchKey()][] = $h;
                            if ($st->sla_days && ! $st->is_final) {
                                $onTime[$h <= $st->sla_days * 24 * 7 / 5 ? 0 : 1]++;
                            }
                        }
                        $prev = $e;
                    }
                }
                foreach (DealWorkflow::where(fn ($q) => $q->where('finished_at', '>=', now()->subMonths(6)->startOfMonth())->orWhere('started_at', '>=', now()->subMonths(6)->startOfMonth()))->get() as $card) {
                    if ($card->started_at->gte(now()->subMonths(6)->startOfMonth())) {
                        $started[$card->started_at->format('Y-m')] = ($started[$card->started_at->format('Y-m')] ?? 0) + 1;
                    }
                    if ($card->finished_at && $card->finished_at->gte(now()->subMonths(6)->startOfMonth())) {
                        $monthly[$card->finished_at->format('Y-m')] = ($monthly[$card->finished_at->format('Y-m')] ?? 0) + 1;
                        $cycle[] = $card->started_at->diffInHours($card->finished_at) / 24;
                    }
                }
                $mineIds = $ids[$company->id] ?? collect();
                $names = User::forTenant()->pluck('name', 'id');
                $all = WorkflowEvent::whereIn('deal_id', $mineIds)->orderBy('id')->get()->groupBy('deal_id');
                foreach ($cards->filter(fn ($c) => $c->company->id === $company->id && ! $c->isFinished()) as $card) {
                    foreach ($this->wf->durations($card, $all[$card->deal_id] ?? collect())['people'] as $uid => $h) {
                        $held[$names[$uid] ?? '—'] = ($held[$names[$uid] ?? '—'] ?? 0) + $h;
                    }
                }
                foreach (WorkflowItem::whereNotNull('done_by')->where('done_at', '>=', now()->subDays(30))->selectRaw('done_by, count(*) n')->groupBy('done_by')->pluck('n', 'done_by') as $uid => $n) {
                    $doneItems[$names[$uid] ?? '—'] = ($doneItems[$names[$uid] ?? '—'] ?? 0) + $n;
                }
            });
        }
        $open = $cards->reject->isFinished();
        $nobody = __('Təyin edilməyib');
        $byPerson = $open->groupBy(fn ($c) => $c->assignee?->name ?? $nobody)->map(function ($g, $name) use ($held, $doneItems) {
            $ages = $g->map(fn ($c) => $c->stage_entered_at->diffInMinutes(now()) / 1440);

            return ['open' => $g->count(), 'late' => $g->filter->isLate()->count(), 'held' => ($held[$name] ?? 0) / 24,
                'avg_age' => $ages->avg() ?? 0, 'oldest' => $ages->max() ?? 0, 'done' => $doneItems[$name] ?? 0];
        })->sortByDesc('open');
        $months = collect(range(5, 0))->map(fn ($i) => now()->subMonths($i)->format('Y-m'));
        $aging = ['< 1 '.__('gün') => 0, '1–3 '.__('gün') => 0, '3–7 '.__('gün') => 0, '7–14 '.__('gün') => 0, '14+ '.__('gün') => 0];
        foreach ($open as $c) {
            $d = $c->stage_entered_at->diffInMinutes(now()) / 1440;
            $aging[array_keys($aging)[$d < 1 ? 0 : ($d < 3 ? 1 : ($d < 7 ? 2 : ($d < 14 ? 3 : 4)))]]++;
        }

        return ['stageHours' => array_map(fn ($h) => array_sum($h) / count($h), $stageHours), 'byPerson' => $byPerson,
            'months' => $months->mapWithKeys(fn ($m) => [$m => $monthly[$m] ?? 0]), 'startedMonths' => $months->mapWithKeys(fn ($m) => [$m => $started[$m] ?? 0]),
            'cycle' => $cycle ? array_sum($cycle) / count($cycle) : null, 'openCount' => $open->count(), 'lateCount' => $open->filter->isLate()->count(),
            'dueSoon' => $open->filter(fn ($c) => $c->stage_due_at && ! $c->isLate() && $c->stage_due_at->lt(now()->addDays(2)))->count(),
            'onTimeRate' => array_sum($onTime) ? $onTime[0] / array_sum($onTime) * 100 : null, 'aging' => $aging,
            'finishedMonth' => $monthly[now()->format('Y-m')] ?? 0, 'byStage' => $open->groupBy(fn ($c) => $c->stage?->matchKey())->map->count()];
    }
}
