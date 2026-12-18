<?php

namespace App\Support\Reports;

use App\Models\AuditLog;
use App\Models\CompanyUser;
use App\Models\Deal;
use App\Models\LoginLog;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Komanda göstəriciləri: what each member of the company did in a period, from what the system records anyway —
 *   actions        the audit log (every create / change / delete, by area: orders, invoices, bank …)
 *   tasks          done in the period (completed_at), open and overdue now
 *   orders         created by the member in the period (deals.created_by)
 *   workflow       steps ticked (workflow_items.done_by) and the board moves / hand-overs (workflow_events.user_id)
 *   time           the sessions' length (login_logs) and the hours logged on tasks (time_entries)
 *   projects       the projects the actions touched (the record's own project, or its order's)
 * Activity index = actions + 5 × task done + 4 × step done + 2 × board move + 10 × order created.
 */
class TeamReport
{
    public const WEIGHTS = ['actions' => 1, 'tasks_done' => 5, 'steps_done' => 4, 'moves' => 2, 'orders' => 10];

    /** The area of a record type (the audit log's morph name). */
    public const AREAS = [
        'deal' => 'Sifarişlər', 'project' => 'Layihələr', 'task' => 'Tapşırıqlar',
        'invoice' => 'Fakturalar və sənədlər', 'invoice_adjustment' => 'Fakturalar və sənədlər', 'sales_document' => 'Fakturalar və sənədlər', 'sale_amount_change' => 'Fakturalar və sənədlər',
        'bank_transaction' => 'Bank və ödənişlər', 'bank_account' => 'Bank və ödənişlər', 'currency_exchange' => 'Bank və ödənişlər', 'supplier_payment' => 'Bank və ödənişlər', 'founder_entry' => 'Bank və ödənişlər',
        'expense' => 'Xərclər', 'counterparty' => 'CRM', 'contract' => 'Müqavilələr',
        'logistics_act' => 'Logistika', 'logistics_payment' => 'Logistika', 'shipment' => 'Logistika', 'shipment_cost' => 'Logistika',
        'warehouse' => 'Anbar və satınalma', 'product' => 'Anbar və satınalma', 'stock_document' => 'Anbar və satınalma', 'purchase_order' => 'Anbar və satınalma',
        'purchase_receipt' => 'Anbar və satınalma', 'cost_allocation' => 'Anbar və satınalma',
        'pl_adjustment' => 'Mühasibat', 'balance_entry' => 'Mühasibat',
        'user' => 'Tənzimləmələr', 'role' => 'Tənzimləmələr', 'company' => 'Tənzimləmələr',
    ];

    /** The page a record opens on: morph name => route (the record's id is its parameter). */
    private const LINKS = ['deal' => 'deals.show', 'project' => 'projects.show', 'counterparty' => 'counterparties.show', 'contract' => 'contracts.show', 'invoice' => 'invoices.show'];

    private static array $columns = [];

    /**
     * @return array{from: string, to: string, days: list<string>, members: list<array>, team: array, member: ?array,
     *               areas: array<string,int>, heat: array, projects: list<array>, feed: list<array>}
     */
    public function build(string $from, string $to, ?int $userId = null): array
    {
        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->endOfDay();
        $days = [];
        for ($d = $start; $d <= $end; $d = $d->addDay()) {
            $days[] = $d->toDateString();
        }
        $between = [$start, $end];

        $users = User::forTenant()->orderBy('name')->get(['id', 'name', 'email', 'is_active']);
        $roles = CompanyUser::with('role:id,name')->where('company_id', tenant()->id)->get()->keyBy('user_id');
        $ids = $userId ? [$userId] : $users->pluck('id')->all();

        $logs = AuditLog::whereIn('user_id', $ids)->whereBetween('created_at', $between)
            ->orderByDesc('created_at')->get(['id', 'user_id', 'action', 'auditable_type', 'auditable_id', 'label', 'created_at']);
        $projectOf = $this->projectsOf($logs);

        $tasksDone = Task::whereIn('assignee_id', $ids)->whereBetween('completed_at', $between)->get(['id', 'title', 'assignee_id', 'project_id', 'completed_at', 'due_date']);
        $open = Task::whereIn('assignee_id', $ids)->where('status', '!=', 'done')->get(['id', 'assignee_id', 'due_date']);
        $orders = Deal::whereIn('created_by', $ids)->whereBetween('created_at', $between)->get(['id', 'code', 'title', 'project_id', 'created_by', 'created_at']);
        $steps = WorkflowItem::whereIn('done_by', $ids)->whereBetween('done_at', $between)->get(['id', 'deal_id', 'done_by', 'done_at']);
        $moves = WorkflowEvent::whereIn('user_id', $ids)->whereIn('type', ['moved', 'handoff', 'next'])->whereBetween('created_at', $between)->get(['id', 'deal_id', 'user_id', 'created_at']);
        $sessions = LoginLog::whereIn('user_id', $ids)->where('event', 'login')->whereBetween('created_at', $between)->get(['user_id', 'duration_seconds', 'created_at']);
        $minutes = TimeEntry::whereIn('user_id', $ids)->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])->get(['user_id', 'minutes']);
        $lastSeen = LoginLog::whereIn('user_id', $ids)->where('event', 'login')->groupBy('user_id')->selectRaw('user_id, max(created_at) as at')->pluck('at', 'user_id');
        // signed in and not signed out within the last 12 hours: online now
        $online = LoginLog::whereIn('user_id', $ids)->where('event', 'login')->where('closed', false)->where('created_at', '>=', now()->subHours(12))->pluck('user_id')->flip();
        $dealProject = Deal::withTrashed()->whereIn('id', $steps->pluck('deal_id')->merge($moves->pluck('deal_id'))->unique())->pluck('project_id', 'id');

        $projectNames = Project::withTrashed()->whereIn('id', collect($projectOf)->merge($tasksDone->pluck('project_id'))->merge($orders->pluck('project_id'))
            ->merge($dealProject->values())->filter()->unique())->get(['id', 'code', 'name'])->keyBy('id');

        $members = [];
        $projectStats = [];
        foreach ($users->whereIn('id', $ids) as $u) {
            $mine = $logs->where('user_id', $u->id);
            $daily = array_fill_keys($days, 0);
            foreach ($mine as $l) {
                $daily[$l->created_at->toDateString()] = ($daily[$l->created_at->toDateString()] ?? 0) + 1;
            }
            $touched = [];   // project id => actions
            foreach ($mine as $l) {
                if ($p = $projectOf[$l->id] ?? null) {
                    $touched[$p] = ($touched[$p] ?? 0) + 1;
                }
            }
            foreach ([[$tasksDone->where('assignee_id', $u->id), fn ($t) => $t->project_id], [$orders->where('created_by', $u->id), fn ($d) => $d->project_id],
                [$steps->where('done_by', $u->id), fn ($s) => $dealProject[$s->deal_id] ?? null], [$moves->where('user_id', $u->id), fn ($e) => $dealProject[$e->deal_id] ?? null]] as [$rows, $of]) {
                foreach ($rows as $r) {
                    if ($p = $of($r)) {
                        $touched[$p] = ($touched[$p] ?? 0) + 1;
                    }
                }
            }
            arsort($touched);
            foreach ($touched as $p => $n) {
                $projectStats[$p]['n'] = ($projectStats[$p]['n'] ?? 0) + $n;
                $projectStats[$p]['users'][$u->id] = ($projectStats[$p]['users'][$u->id] ?? 0) + $n;
            }

            $m = [
                'id' => $u->id, 'user' => $u, 'role' => $roles->get($u->id)?->role?->name,
                'actions' => $mine->count(),
                'created' => $mine->where('action', 'created')->count(), 'updated' => $mine->where('action', 'updated')->count(), 'deleted' => $mine->where('action', 'deleted')->count(),
                'tasks_done' => $tasksDone->where('assignee_id', $u->id)->count(),
                'tasks_on_time' => $tasksDone->where('assignee_id', $u->id)->filter(fn ($t) => ! $t->due_date || $t->completed_at->toDateString() <= $t->due_date->toDateString())->count(),
                'tasks_open' => $open->where('assignee_id', $u->id)->count(),
                'tasks_overdue' => $open->where('assignee_id', $u->id)->filter(fn ($t) => $t->due_date && $t->due_date->lt(today()))->count(),
                'orders' => $orders->where('created_by', $u->id)->count(),
                'steps_done' => $steps->where('done_by', $u->id)->count(),
                'moves' => $moves->where('user_id', $u->id)->count(),
                'sessions' => $sessions->where('user_id', $u->id)->count(),
                'online_min' => (int) round($sessions->where('user_id', $u->id)->sum('duration_seconds') / 60),
                'logged_min' => (int) $minutes->where('user_id', $u->id)->sum('minutes'),
                'last_seen' => ($seen = array_filter([$lastSeen[$u->id] ?? null, $mine->first()?->created_at?->toDateTimeString()])) ? max($seen) : null,
                'active_days' => count(array_filter($daily)),
                'online' => isset($online[$u->id]),
                'by_area' => $mine->countBy(fn ($l) => __(self::AREAS[$l->auditable_type] ?? 'Digər'))->sortDesc()->all(),
                'daily' => $daily,
                'projects' => array_map(fn ($p, $n) => ['project' => $projectNames[$p] ?? null, 'n' => $n, 'company' => tenant()->name], array_keys($touched), $touched),
            ];
            $m['score'] = $m['actions'] * self::WEIGHTS['actions'] + $m['tasks_done'] * self::WEIGHTS['tasks_done'] + $m['steps_done'] * self::WEIGHTS['steps_done']
                + $m['moves'] * self::WEIGHTS['moves'] + $m['orders'] * self::WEIGHTS['orders'];
            $members[] = $m;
        }
        usort($members, fn ($a, $b) => [$b['score'], $b['actions']] <=> [$a['score'], $a['actions']]);
        if (! $userId) {   // members with nothing in the period go last, the inactive ones only when they did something
            $members = array_values(array_filter($members, fn ($m) => $m['user']->is_active || $m['score'] > 0));
        }

        // by area, and by weekday × hour (Monday first)
        $areas = [];
        $areasDaily = [];
        $heat = array_fill(1, 7, array_fill(0, 24, 0));
        foreach ($logs as $l) {
            $area = __(self::AREAS[$l->auditable_type] ?? 'Digər');
            $areas[$area] = ($areas[$area] ?? 0) + 1;
            $areasDaily[$area] ??= array_fill_keys($days, 0);
            $areasDaily[$area][$l->created_at->toDateString()]++;
            $heat[$l->created_at->isoWeekday()][(int) $l->created_at->format('G')]++;
        }
        arsort($areas);

        $projects = collect($projectStats)->map(fn ($s, $p) => ['project' => $projectNames[$p] ?? null, 'n' => $s['n'], 'company' => ['id' => tenant()->id, 'name' => tenant()->name],
            'users' => collect($s['users'])->sortDesc()->map(fn ($n, $uid) => ['user' => $users->firstWhere('id', $uid), 'n' => $n])->values()->all()])
            ->filter(fn ($p) => $p['project'])->sortByDesc('n')->values()->all();

        $company = ['id' => tenant()->id, 'name' => tenant()->name];
        $feed = $logs->take(40)->map(fn ($l) => ['company' => $company,
            'user' => $users->firstWhere('id', $l->user_id), 'action' => $l->action, 'label' => $l->label ?: (self::AREAS[$l->auditable_type] ?? $l->auditable_type),
            'area' => __(self::AREAS[$l->auditable_type] ?? 'Digər'), 'at' => $l->created_at,
            'url' => $l->action !== 'deleted' && isset(self::LINKS[$l->auditable_type]) && Route::has(self::LINKS[$l->auditable_type]) ? route(self::LINKS[$l->auditable_type], $l->auditable_id) : null,
            'project' => ($p = $projectOf[$l->id] ?? null) ? ($projectNames[$p] ?? null) : null,
        ])->values()->all();

        $sum = fn (string $k) => array_sum(array_column($members, $k));
        $team = ['actions' => $sum('actions'), 'tasks_done' => $sum('tasks_done'), 'tasks_on_time' => $sum('tasks_on_time'), 'tasks_open' => $sum('tasks_open'),
            'tasks_overdue' => $sum('tasks_overdue'), 'orders' => $sum('orders'), 'steps_done' => $sum('steps_done'), 'moves' => $sum('moves'),
            'online_min' => $sum('online_min'), 'logged_min' => $sum('logged_min'), 'sessions' => $sum('sessions'), 'projects' => count($projects),
            'active_members' => count(array_filter($members, fn ($m) => $m['actions'] + $m['tasks_done'] + $m['orders'] + $m['steps_done'] > 0))];

        // the same span just before, for the trend of the actions
        $len = count($days);
        $team['previous_actions'] = AuditLog::whereIn('user_id', $ids)->whereBetween('created_at', [$start->subDays($len), $start->subSecond()])->count();

        return ['companies' => [$company], 'from' => $start->toDateString(), 'to' => $end->toDateString(), 'days' => $days, 'members' => $members, 'team' => $team,
            'member' => $userId ? ($members[0] ?? null) : null, 'areas' => $areas, 'areas_daily' => $areasDaily, 'heat' => $heat, 'projects' => $projects, 'feed' => $feed,
            'tasks' => $tasksDone->sortByDesc('completed_at')->take(12)->values(), 'orders' => $orders->sortByDesc('created_at')->values()];
    }

    /**
     * Several companies in one: each built in its own tenant (build()), then put together — a member of several companies
     * once, with everything added up; a project stays its company's. Links lead only into the company the user is in now
     * (the pages of another company open after switching to it).
     */
    public static function merge(array $parts, int $here, bool $single = false): array
    {
        if (count($parts) === 1) {
            $one = $parts[0];
            if ($one['companies'][0]['id'] !== $here) {
                $one['feed'] = array_map(fn ($f) => ['url' => null] + $f, $one['feed']);
            }

            return $one;
        }
        $first = $parts[0];
        $num = ['actions', 'created', 'updated', 'deleted', 'tasks_done', 'tasks_on_time', 'tasks_open', 'tasks_overdue', 'orders', 'steps_done', 'moves',
            'sessions', 'online_min', 'logged_min', 'score'];
        $members = [];
        $areas = [];
        $areasDaily = [];
        $heat = $first['heat'];
        $projects = $feed = $tasks = $orders = [];
        foreach ($parts as $i => $r) {
            foreach ($r['members'] as $m) {
                if (! isset($members[$m['id']])) {
                    $members[$m['id']] = $m + ['roles' => []];
                } else {
                    $x = &$members[$m['id']];
                    foreach ($num as $k) {
                        $x[$k] += $m[$k];
                    }
                    foreach ($m['daily'] as $d => $n) {
                        $x['daily'][$d] += $n;
                    }
                    $x['projects'] = array_merge($x['projects'], $m['projects']);
                    $x['last_seen'] = ($seen = array_filter([$x['last_seen'], $m['last_seen']])) ? max($seen) : null;
                    foreach ($m['by_area'] as $a => $n) {
                        $x['by_area'][$a] = ($x['by_area'][$a] ?? 0) + $n;
                    }
                    $x['online'] = $x['online'] || $m['online'];
                    unset($x);
                }
                if ($m['role']) {
                    $members[$m['id']]['roles'][$m['role']] = true;
                }
            }
            foreach ($r['areas'] as $a => $n) {
                $areas[$a] = ($areas[$a] ?? 0) + $n;
            }
            foreach ($r['areas_daily'] as $a => $daily) {
                foreach ($daily as $d => $n) {
                    $areasDaily[$a][$d] = ($areasDaily[$a][$d] ?? 0) + $n;
                }
            }
            if ($i > 0) {
                foreach ($r['heat'] as $d => $hours) {
                    foreach ($hours as $h => $n) {
                        $heat[$d][$h] += $n;
                    }
                }
            }
            $local = $r['companies'][0]['id'] === $here;
            $projects = array_merge($projects, $r['projects']);
            $feed = array_merge($feed, $local ? $r['feed'] : array_map(fn ($f) => ['url' => null] + $f, $r['feed']));
            $tasks = array_merge($tasks, $r['tasks']->all());
            $orders = array_merge($orders, $r['orders']->map(fn ($o) => $o->setAttribute('company_name', $r['companies'][0]['name'])->setAttribute('local', $local))->all());
        }
        foreach ($members as &$m) {
            usort($m['projects'], fn ($a, $b) => $b['n'] <=> $a['n']);
            $m['active_days'] = count(array_filter($m['daily']));
            $m['role'] = implode(' / ', array_keys($m['roles'])) ?: null;
            arsort($m['by_area']);
        }
        unset($m);
        $members = array_values($members);
        usort($members, fn ($a, $b) => [$b['score'], $b['actions']] <=> [$a['score'], $a['actions']]);
        arsort($areas);
        usort($projects, fn ($a, $b) => $b['n'] <=> $a['n']);
        usort($feed, fn ($a, $b) => $b['at'] <=> $a['at']);
        usort($tasks, fn ($a, $b) => $b->completed_at <=> $a->completed_at);
        usort($orders, fn ($a, $b) => $b->created_at <=> $a->created_at);

        $team = [];
        foreach ($first['team'] as $k => $_) {
            $team[$k] = array_sum(array_map(fn ($r) => $r['team'][$k], $parts));
        }
        $team['active_members'] = count(array_filter($members, fn ($m) => $m['actions'] + $m['tasks_done'] + $m['orders'] + $m['steps_done'] > 0));

        return ['companies' => array_merge(...array_map(fn ($r) => $r['companies'], $parts)), 'from' => $first['from'], 'to' => $first['to'], 'days' => $first['days'],
            'members' => $members, 'team' => $team, 'member' => $single ? ($members[0] ?? null) : null, 'areas' => $areas, 'areas_daily' => $areasDaily, 'heat' => $heat,
            'projects' => $projects, 'feed' => array_slice($feed, 0, 40), 'tasks' => collect(array_slice($tasks, 0, 12)), 'orders' => collect($orders)];
    }

    /** audit log id => project id: the record's own project, or its order's (records without either stay out). */
    private function projectsOf(Collection $logs): array
    {
        $out = [];
        foreach ($logs->groupBy('auditable_type') as $type => $rows) {
            $ids = $rows->pluck('auditable_id')->unique()->all();
            if ($type === 'project') {
                $map = array_combine($ids, $ids);
            } else {
                $class = Relation::getMorphedModel($type);
                if (! $class) {
                    continue;
                }
                $table = (new $class)->getTable();
                $map = match (true) {
                    $this->has($table, 'project_id') => DB::table($table)->whereIn('id', $ids)->whereNotNull('project_id')->pluck('project_id', 'id')->all(),
                    $this->has($table, 'deal_id') => DB::table($table)->join('deals', 'deals.id', '=', "{$table}.deal_id")->whereIn("{$table}.id", $ids)
                        ->pluck('deals.project_id', "{$table}.id")->all(),
                    default => [],
                };
            }
            foreach ($rows as $l) {
                if (isset($map[$l->auditable_id])) {
                    $out[$l->id] = (int) $map[$l->auditable_id];
                }
            }
        }

        return $out;
    }

    private function has(string $table, string $column): bool
    {
        return self::$columns["{$table}.{$column}"] ??= Schema::hasColumn($table, $column);
    }
}
