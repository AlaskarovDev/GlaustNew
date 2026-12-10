<?php

namespace App\Support\Workflow;

use App\Models\Company;
use App\Models\Deal;
use App\Models\DealWorkflow;
use App\Models\Reminder;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowItem;
use App\Models\WorkflowStage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Layihə idarəetməsi: puts every Trade of the company on the board, moves it on when the system shows its stage done
 * (never back, never out of a stage it was put in by hand), and does what the people do — move, hand over, name the next
 * doer, tick, comment — each written to the Trade's timeline. Runs inside the company's tenant context.
 */
class WorkflowService
{
    /** The company's stages, the default ones created the first time. */
    public function stages(): Collection
    {
        $stages = WorkflowStage::orderBy('position')->orderBy('id')->get();
        if ($stages->isNotEmpty()) {
            return $stages;
        }
        DB::transaction(function () {
            foreach (WorkflowDefaults::stages() as $i => [$key, $name, $color, $sla, $rule, $items]) {
                WorkflowStage::create(['key' => $key, 'name' => $name, 'color' => $color, 'position' => $i + 1, 'sla_days' => $sla, 'rule' => $rule,
                    'is_final' => $key === 'done', 'checklist' => array_map(fn ($it) => ['title' => $it[0], 'required' => $it[1], 'rule' => $it[2]], $items)]);
            }
        });

        return WorkflowStage::orderBy('position')->orderBy('id')->get();
    }

    /**
     * Every open Trade gets its card; every card the system can move on moves on; checklist items of the system tick
     * themselves. Cheap to call again: at most once in `$every` seconds per company unless forced.
     */
    public function sync(Company $company, int $every = 300, bool $force = false): int
    {
        $key = 'workflow-sync:'.$company->id;
        if (! $force && Cache::get($key)) {
            return 0;
        }
        Cache::put($key, true, $every);
        $stages = $this->stages();
        $moved = 0;
        $deals = Deal::with(['workflow', 'invoices', 'salesDocuments', 'logisticsActs', 'project'])->where('status', '!=', 'cancelled')->get();
        foreach ($deals as $deal) {
            $card = $deal->workflow ?? $this->place($deal, $stages);
            if ($card) {
                $moved += $this->advance($card, $deal, $stages) ? 1 : 0;
                $this->tickItems($deal);
            }
        }
        // a cancelled Trade leaves the board
        DealWorkflow::whereIn('deal_id', Deal::where('status', 'cancelled')->pluck('id'))->delete();

        return $moved;
    }

    /** A Trade's first card: the first stage the system does not show done (a completed Trade: the final one). */
    public function place(Deal $deal, Collection $stages): ?DealWorkflow
    {
        $stage = $this->firstOpenStage($deal, $stages);
        if (! $stage) {
            return null;
        }
        $now = CarbonImmutable::now();
        $assignee = $deal->responsible_id ?? $stage->default_assignee_id ?? $deal->project?->manager_id;

        return DB::transaction(function () use ($deal, $stages, $stage, $now, $assignee) {
            $card = DealWorkflow::create(['deal_id' => $deal->id, 'stage_id' => $stage->id, 'assignee_id' => $assignee,
                'next_assignee_id' => $this->stageAfter($stages, $stage)?->default_assignee_id,
                'stage_entered_at' => $now, 'stage_due_at' => $this->dueFor($stage, $now), 'started_at' => $deal->created_at ?? $now,
                'finished_at' => $stage->is_final ? ($deal->updated_at ?? $now) : null, 'position' => 0]);
            foreach ($stages as $s) {
                foreach ((array) $s->checklist as $i => $it) {
                    WorkflowItem::create(['deal_id' => $deal->id, 'stage_id' => $s->id, 'title' => $it['title'], 'required' => (bool) ($it['required'] ?? false),
                        'rule' => $it['rule'] ?? null, 'position' => $i]);
                }
            }
            $this->log($deal->id, 'created', ['to_stage_id' => $stage->id, 'to_user_id' => $assignee, 'body' => __('Lövhəyə əlavə edildi')]);
            $deal->setRelation('workflow', $card);

            return $card;
        });
    }

    /** Moves the card on while the system shows its stage done; never from a stage it was put in by hand. */
    public function advance(DealWorkflow $card, Deal $deal, Collection $stages): bool
    {
        if ($card->manual_stage || $card->isFinished()) {
            return false;
        }
        $current = $stages->firstWhere('id', $card->stage_id);
        if (! $current || ! $current->rule || ! WorkflowRules::holds($deal, $current->rule)) {
            return false;
        }
        $target = $this->firstOpenStage($deal, $stages, after: $current);
        if (! $target || $target->id === $current->id) {
            return false;
        }
        $this->moveTo($card, $target, null, $stages, auto: true);

        return true;
    }

    /** The first stage (after `$after`, if given) whose system fact does not hold yet; a stage without a fact stops there. */
    private function firstOpenStage(Deal $deal, Collection $stages, ?WorkflowStage $after = null): ?WorkflowStage
    {
        $list = $after ? $stages->filter(fn ($s) => $s->position > $after->position || ($s->position === $after->position && $s->id > $after->id))->values() : $stages;
        foreach ($list as $s) {
            if ($s->is_final || ! $s->rule || ! WorkflowRules::holds($deal, $s->rule)) {
                return $s;
            }
        }

        return $stages->last();
    }

    private function stageAfter(Collection $stages, WorkflowStage $stage): ?WorkflowStage
    {
        return $stages->first(fn ($s) => $s->position > $stage->position || ($s->position === $stage->position && $s->id > $stage->id));
    }

    /** The system's checklist items: ticked while their fact holds, unticked when it stops holding. */
    public function tickItems(Deal $deal): void
    {
        foreach (WorkflowItem::where('deal_id', $deal->id)->whereNotNull('rule')->get() as $it) {
            $holds = WorkflowRules::holds($deal, $it->rule);
            if ($holds && ! $it->done_at) {
                $it->update(['done_at' => now(), 'done_by' => null]);
            } elseif (! $holds && $it->done_at && $it->done_by === null) {
                $it->update(['done_at' => null]);
            }
        }
    }

    /**
     * A move by a person. Forward past a stage whose required items are not done is refused unless `force` (a company
     * admin), with the open items named. Returns the card.
     */
    public function move(DealWorkflow $card, WorkflowStage $target, User $user, bool $force = false, ?array $order = null): DealWorkflow
    {
        $stages = $this->stages();
        $current = $stages->firstWhere('id', $card->stage_id);
        if ($current && $target->id !== $current->id && $target->position > $current->position && ! $force) {
            $deal = $card->deal;
            $this->tickItems($deal);
            $open = WorkflowItem::where('deal_id', $card->deal_id)->where('stage_id', $current->id)->where('required', true)->whereNull('done_at')->pluck('title');
            if ($open->isNotEmpty()) {
                throw ValidationException::withMessages(['stage' => __('«:stage» addımında tamamlanmamış işlər var: :items', ['stage' => $current->name, 'items' => $open->implode('; ')])]);
            }
        }
        if ($target->id !== $card->stage_id) {
            $this->moveTo($card, $target, $user, $stages, auto: false, forced: $force);
        }
        if ($order) {
            $cards = DealWorkflow::whereIn('deal_id', $order)->get()->keyBy('deal_id');   // the order is given by Trade
            foreach (array_values($order) as $pos => $id) {
                if (isset($cards[$id]) && $cards[$id]->position !== $pos) {
                    $cards[$id]->forceFill(['position' => $pos])->saveQuietly();
                }
            }
        }

        return $card->refresh();
    }

    private function moveTo(DealWorkflow $card, WorkflowStage $target, ?User $user, Collection $stages, bool $auto, bool $forced = false): void
    {
        $now = CarbonImmutable::now();
        $from = $card->stage_id;
        $fromUser = $card->assignee_id;
        // the doer of the new stage: who was named next, else the stage's own default, else who had it
        $newAssignee = $card->next_assignee_id ?? $target->default_assignee_id ?? $card->assignee_id;
        $next = $this->stageAfter($stages, $target)?->default_assignee_id;
        $card->update(['stage_id' => $target->id, 'stage_entered_at' => $now, 'stage_due_at' => $this->dueFor($target, $now),
            'assignee_id' => $newAssignee, 'next_assignee_id' => $next, 'manual_stage' => ! $auto,
            'finished_at' => $target->is_final ? $now : null]);
        $this->log($card->deal_id, $auto ? 'auto' : 'moved', ['user_id' => $user?->id, 'from_stage_id' => $from, 'to_stage_id' => $target->id,
            'from_user_id' => $fromUser, 'to_user_id' => $newAssignee, 'meta' => $forced ? ['forced' => true] : null]);
        if ($newAssignee && $newAssignee !== $user?->id && ! $target->is_final) {
            $this->notify($newAssignee, $card, 'workflow_handoff', __(':code sizdədir: «:stage»', ['code' => $card->deal?->code, 'stage' => $target->name]),
                $this->dueText($card), "stage:{$card->id}:{$target->id}:{$now->timestamp}");
        }
    }

    /** Hands the card to another person, with a note. */
    public function handoff(DealWorkflow $card, User $to, User $by, ?string $note): void
    {
        $from = $card->assignee_id;
        $card->update(['assignee_id' => $to->id]);
        $this->log($card->deal_id, 'handoff', ['user_id' => $by->id, 'from_user_id' => $from, 'to_user_id' => $to->id, 'body' => $note]);
        if ($to->id !== $by->id) {
            $this->notify($to->id, $card, 'workflow_handoff', __(':name :code-u sizə ötürdü', ['name' => $by->name, 'code' => $card->deal?->code]),
                trim(($note ? $note.' · ' : '').$this->dueText($card)), 'handoff:'.$card->id.':'.now()->timestamp);
        }
    }

    public function setNext(DealWorkflow $card, ?User $next, User $by): void
    {
        $card->update(['next_assignee_id' => $next?->id]);
        $this->log($card->deal_id, 'next', ['user_id' => $by->id, 'to_user_id' => $next?->id]);
    }

    public function comment(DealWorkflow $card, User $by, string $body, array $mentionIds): void
    {
        $mentioned = User::forTenant()->whereIn('id', $mentionIds)->where('id', '!=', $by->id)->get();
        $this->log($card->deal_id, 'comment', ['user_id' => $by->id, 'body' => $body, 'meta' => $mentioned->isNotEmpty() ? ['mentions' => $mentioned->pluck('id')->all()] : null]);
        $notify = $mentioned->pluck('id')->push($card->assignee_id)->filter(fn ($id) => $id && $id !== $by->id)->unique();
        foreach ($notify as $uid) {
            $this->notify($uid, $card, 'workflow_comment', __(':name :code-da yazdı', ['name' => $by->name, 'code' => $card->deal?->code]),
                mb_substr($body, 0, 180), 'comment:'.$card->id.':'.$uid.':'.now()->timestamp);
        }
    }

    public function log(int $dealId, string $type, array $data = []): WorkflowEvent
    {
        return WorkflowEvent::create(['deal_id' => $dealId, 'type' => $type, 'user_id' => $data['user_id'] ?? auth()->id()] + $data);
    }

    /** `sla_days` working days (Monday–Friday) after the stage was entered. */
    public function dueFor(WorkflowStage $stage, CarbonImmutable $from): ?CarbonImmutable
    {
        if ($stage->is_final || ! $stage->sla_days) {
            return null;
        }
        $d = $from;
        $left = $stage->sla_days;
        while ($left > 0) {
            $d = $d->addDay();
            if (! $d->isWeekend()) {
                $left--;
            }
        }

        return $d;
    }

    private function dueText(DealWorkflow $card): string
    {
        return $card->stage_due_at ? __('son müddət :d', ['d' => $card->stage_due_at->format('d.m.Y H:i')]) : '';
    }

    public function notify(int $userId, DealWorkflow $card, string $source, string $title, ?string $body, string $key): bool
    {
        $key = mb_substr('wf:'.$key.':'.$userId, 0, 190);
        if (Reminder::where('dedupe_key', $key)->exists()) {
            return false;
        }
        Reminder::create(['user_id' => $userId, 'dedupe_key' => $key, 'source' => $source, 'title' => mb_substr($title, 0, 190), 'body' => $body,
            'url' => route('workflow.index', ['open' => $card->company_id.'-'.$card->deal_id], false), 'remind_at' => now(),
            'remindable_type' => 'deal', 'remindable_id' => $card->deal_id]);

        return true;
    }

    /**
     * The reminders of the clock: a stage due today or tomorrow, a stage past its time (once per stage visit, then once a
     * day while late), a checklist item due — to whom has the card or the item.
     */
    public function dueReminders(): int
    {
        $n = 0;
        $today = CarbonImmutable::today();
        foreach (DealWorkflow::with(['deal', 'stage'])->whereNull('finished_at')->whereNotNull('assignee_id')->whereNotNull('stage_due_at')->get() as $card) {
            if (! $card->deal) {
                continue;
            }
            $due = CarbonImmutable::instance($card->stage_due_at);
            $days = (int) $today->diffInDays($due->startOfDay(), false);
            $visit = $card->stage_entered_at->timestamp;
            if ($due->isPast()) {
                $late = (int) $due->startOfDay()->diffInDays($today);
                $n += (int) $this->notify($card->assignee_id, $card, 'workflow_late', __(':code gecikir: «:stage»', ['code' => $card->deal->code, 'stage' => $card->stage?->name]),
                    __(':n gün gecikir · son müddət :d', ['n' => max(1, $late), 'd' => $due->format('d.m.Y')]), "late:{$card->id}:{$card->stage_id}:{$visit}:{$today->format('Ymd')}");
            } elseif ($days <= 1) {
                $n += (int) $this->notify($card->assignee_id, $card, 'workflow_due', __(':code · «:stage» :when bitməlidir', ['code' => $card->deal->code, 'stage' => $card->stage?->name, 'when' => $days === 0 ? __('bu gün') : __('sabah')]),
                    __('son müddət :d', ['d' => $due->format('d.m.Y H:i')]), "due:{$card->id}:{$card->stage_id}:{$visit}:{$days}");
            }
        }
        foreach (WorkflowItem::with('deal.workflow')->whereNull('done_at')->whereNotNull('assignee_id')->whereNotNull('due_date')
            ->where('due_date', '<=', $today->addDay()->toDateString())->get() as $it) {
            if (! $it->deal?->workflow) {
                continue;
            }
            $n += (int) $this->notify($it->assignee_id, $it->deal->workflow, 'workflow_due', __(':code · iş: :title', ['code' => $it->deal->code, 'title' => $it->title]),
                __('son tarix :d', ['d' => $it->due_date->format('d.m.Y')]), "item:{$it->id}:{$it->due_date->format('Ymd')}:".($it->due_date->lt($today) ? $today->format('Ymd') : ''));
        }

        return $n;
    }

    /**
     * Who held the card and how long, and how long it stayed in each stage — read from the timeline.
     *
     * @return array{people: array<int, float>, stages: array<int, float>} hours per user id / stage id
     */
    public function durations(DealWorkflow $card, Collection $events): array
    {
        $people = $stages = [];
        $holder = null;
        $stage = null;
        $since = null;
        $end = $card->finished_at ? CarbonImmutable::instance($card->finished_at) : CarbonImmutable::now();
        foreach ($events as $e) {
            if (! in_array($e->type, ['created', 'moved', 'auto', 'handoff'], true)) {
                continue;
            }
            $at = CarbonImmutable::instance($e->created_at);
            if ($since) {
                $h = max(0, $since->diffInMinutes($at)) / 60;
                if ($holder) {
                    $people[$holder] = ($people[$holder] ?? 0) + $h;
                }
                if ($stage) {
                    $stages[$stage] = ($stages[$stage] ?? 0) + $h;
                }
            }
            $holder = $e->to_user_id ?? $holder;
            $stage = $e->to_stage_id ?? $stage;
            $since = $at;
        }
        if ($since && $end->gt($since)) {
            $h = $since->diffInMinutes($end) / 60;
            if ($holder) {
                $people[$holder] = ($people[$holder] ?? 0) + $h;
            }
            if ($stage) {
                $stages[$stage] = ($stages[$stage] ?? 0) + $h;
            }
        }

        return ['people' => $people, 'stages' => $stages];
    }
}
