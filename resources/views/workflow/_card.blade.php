@use(App\Models\WorkflowStage)
{{-- A Trade's card: its steps, the work of each, who has it and for how long, the timeline and comments.
     Rendered in the card's own company. $back: the board to return to. --}}
@php
    $deal = $card->deal;
    $base = ['company' => $company->id, 'deal' => $deal->id];
    $current = $stages->firstWhere('id', $card->stage_id);
    $fmtH = fn ($h) => $h >= 24 ? __(':d gün', ['d' => num($h / 24, 1)]) : ($h >= 1 ? __(':h saat', ['h' => num($h, 1)]) : __(':m dəq', ['m' => max(1, (int) round($h * 60))]));
    $userName = fn ($id) => $users->firstWhere('id', $id)?->name ?? __('Təyin edilməyib');
    $passed = true;
    $isAdmin = auth()->user()->canIn($company, 'settings.update');
    $hidden = '<input type="hidden" name="back" value="'.e($back).'">';
@endphp
<div class="p-5 sm:p-6 space-y-6">
    <header>
        <div class="flex flex-wrap items-center gap-2 text-xs text-muted">
            <span class="badge badge-slate">{{ $company->name }}</span>
            @if($deal->project)<span>{{ $deal->project->code }} · {{ $deal->project->name }}</span>@endif
        </div>
        <div class="mt-2 flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
                <h2 class="text-xl font-semibold"><span class="font-mono">{{ $deal->code }}</span> · {{ $deal->title }}</h2>
                <p class="text-sm text-muted mt-0.5">{{ __('Alıcı') }}: <b class="text-ink-2 font-medium">{{ $deal->counterparty?->name ?? '—' }}</b> · {{ __('Satıcı') }}: <b class="text-ink-2 font-medium">{{ $deal->supplier?->name ?? '—' }}</b></p>
            </div>
            @if((int) auth()->user()->company_id === $company->id)
                <a href="{{ route('deals.show', $deal) }}" class="btn btn-secondary btn-sm">{{ __('Sifarişi aç') }} <x-icon name="arrow-right" class="size-3.5"/></a>
            @endif
        </div>
    </header>

    {{-- where it started, where it is, where it ends --}}
    <section aria-label="{{ __('Addımlar') }}" class="card p-5">
        <ol class="grid gap-2" style="grid-template-columns: repeat({{ max(1, $stages->count()) }}, minmax(0, 1fr))">
            @foreach($stages as $s)
                @php
                    $isCur = $s->id === $card->stage_id;
                    if ($isCur) { $passed = false; }
                    $done = ($passed && ! $isCur) || ($isCur && $card->isFinished());
                    $spent = $durations['stages'][$s->id] ?? null;
                    $list = $items[$s->id] ?? collect();
                    $doneN = $list->filter->isDone()->count();
                @endphp
                <li class="relative flex flex-col items-center text-center" @if($isCur) aria-current="step" @endif>
                    @unless($loop->last)
                        <span @class(['absolute top-4 left-1/2 w-full h-0.5 rounded-full', 'bg-success' => $done, 'bg-line' => ! $done]) aria-hidden="true"></span>
                    @endunless
                    <span @class(['relative z-10 grid place-items-center size-8 rounded-full text-xs font-semibold transition',
                        'bg-success text-white' => $done,
                        'bg-brand text-white ring-4 ring-brand-soft shadow-sm' => $isCur && ! $done,
                        'bg-surface border-2 border-line text-muted' => ! $done && ! $isCur])>
                        @if($done)<x-icon name="check" class="size-4" stroke="2.5"/>@else{{ $loop->iteration }}@endif
                    </span>
                    <span @class(['mt-2 text-xs leading-tight', 'font-semibold text-ink' => $isCur, 'font-medium text-ink-2' => $done, 'text-muted' => ! $done && ! $isCur])>{{ __($s->name) }}</span>
                    <span class="mt-1 text-[10px] font-mono text-muted">
                        @if($spent){{ $fmtH($spent) }}@elseif($s->sla_days && ! $s->is_final){{ $s->sla_days }} {{ __('iş günü') }}@else&nbsp;@endif
                    </span>
                    @if($list->isNotEmpty() && ! $s->is_final)
                        <span class="mt-1 w-12 h-1 rounded-full bg-surface-2 overflow-hidden" title="{{ $doneN }}/{{ $list->count() }}"><span @class(['block h-full rounded-full', 'bg-success' => $doneN === $list->count(), 'bg-brand' => $doneN !== $list->count()]) style="width: {{ $doneN / $list->count() * 100 }}%"></span></span>
                    @endif
                </li>
            @endforeach
        </ol>
        <div class="mt-4 pt-3 border-t border-line flex flex-wrap gap-x-5 gap-y-1 text-xs text-muted">
            <span>{{ __('Başlayıb') }}: <b class="font-mono text-ink-2">{{ azdate($card->started_at) }}</b></span>
            <span>{{ __('Bu addımda') }}: <b class="font-mono text-ink-2">{{ azdate($card->stage_entered_at, true) }}</b>{{ __('-dən') }}</span>
            @if($card->stage_due_at && ! $card->isFinished())<span>{{ __('Son müddət') }}: <b @class(['font-mono', 'text-danger' => $card->isLate(), 'text-ink-2' => ! $card->isLate()])>{{ azdate($card->stage_due_at, true) }}</b>@if($card->isLate()) <span class="badge badge-rose !h-5">{{ __('gecikir') }}</span>@endif</span>@endif
            @if($card->finished_at)<span>{{ __('Bitib') }}: <b class="font-mono text-success">{{ azdate($card->finished_at) }}</b></span>@endif
            @if($card->due_date)<span>{{ __('Sifarişin hədəfi') }}: <b class="font-mono text-ink-2">{{ azdate($card->due_date) }}</b></span>@endif
        </div>
    </section>

    {{-- who has it, who is next, the step --}}
    <section class="grid sm:grid-cols-2 gap-4">
        <div class="card p-4 space-y-3">
            <div class="text-xs font-semibold text-muted uppercase tracking-wide">{{ __('Hazırda kimdədir') }}</div>
            <div class="flex items-center gap-2"><x-avatar :user="$card->assignee" size="sm"/> <span class="font-medium">{{ $card->assignee?->name ?? __('Təyin edilməyib') }}</span></div>
            @if($canUpdate)
                <form method="POST" action="{{ route('workflow.handoff', $base) }}" class="space-y-2">@csrf {!! $hidden !!}
                    <select name="user_id" class="input !h-9" required aria-label="{{ __('Kimə ötürülsün') }}">
                        <option value="">{{ __('Kimə ötürülsün…') }}</option>
                        @foreach($users as $u)<option value="{{ $u->id }}" @disabled($u->id === $card->assignee_id)>{{ $u->name }}</option>@endforeach
                    </select>
                    <input name="note" class="input !h-9" maxlength="1000" placeholder="{{ __('Qeyd (istəyə bağlı): nə edilməlidir') }}" aria-label="{{ __('Qeyd') }}">
                    <button class="btn btn-primary btn-sm w-full"><x-icon name="send" class="size-4"/> {{ __('Ötür') }}</button>
                </form>
            @endif
        </div>
        <div class="card p-4 space-y-3">
            <div class="text-xs font-semibold text-muted uppercase tracking-wide">{{ __('Növbəti addımı edəcək') }}</div>
            <div class="flex items-center gap-2"><x-avatar :user="$card->nextAssignee" size="sm"/> <span class="font-medium">{{ $card->nextAssignee?->name ?? __('Addımın öz icraçısı') }}</span></div>
            @if($canUpdate)
                <form method="POST" action="{{ route('workflow.next', $base) }}" class="flex gap-2">@csrf {!! $hidden !!}
                    <select name="user_id" class="input !h-9" aria-label="{{ __('Növbəti icraçı') }}">
                        <option value="">{{ __('Addımın öz icraçısı') }}</option>
                        @foreach($users as $u)<option value="{{ $u->id }}" @selected($u->id === $card->next_assignee_id)>{{ $u->name }}</option>@endforeach
                    </select>
                    <button class="btn btn-secondary btn-sm">{{ __('Saxla') }}</button>
                </form>
                <form method="POST" action="{{ route('workflow.stage', $base) }}" class="space-y-2 pt-2 border-t border-line">@csrf {!! $hidden !!}
                    <label class="field-label" for="wf-stage">{{ __('Addımı dəyiş') }}</label>
                    <div class="flex gap-2">
                        <select id="wf-stage" name="stage_id" class="input !h-9">
                            @foreach($stages as $s)<option value="{{ $s->id }}" @selected($s->id === $card->stage_id)>{{ __($s->name) }}</option>@endforeach
                        </select>
                        <button class="btn btn-secondary btn-sm">{{ __('Keçir') }}</button>
                    </div>
                    @if($isAdmin)<label class="inline-flex items-center gap-2 text-xs text-muted"><input type="checkbox" name="force" value="1" class="checkbox"> {{ __('Tamamlanmamış məcburi işlərə baxmadan keçir') }}</label>@endif
                </form>
            @endif
        </div>
    </section>

    {{-- the work of the current step, and of the others --}}
    <section class="card overflow-hidden">
        @php
            $curList = $items[$card->stage_id] ?? collect();
            $curDone = $curList->filter->isDone()->count();
        @endphp
        <header class="px-4 py-3 border-b border-line">
            <div class="flex items-center gap-2">
                <span class="size-2.5 rounded-full {{ WorkflowStage::DOT[$current?->color] ?? 'bg-slate-400' }}"></span>
                <h3 class="text-sm font-semibold">{{ __('«:s» addımının işləri', ['s' => __((string) $current?->name)]) }}</h3>
                @if($curList->isNotEmpty())<span @class(['ml-auto text-xs font-mono', 'text-success' => $curDone === $curList->count(), 'text-muted' => $curDone !== $curList->count()])>{{ $curDone }}/{{ $curList->count() }}</span>@endif
            </div>
            @if($curList->isNotEmpty())
                <div class="mt-2 h-1.5 rounded-full bg-surface-2 overflow-hidden"><div @class(['h-full rounded-full transition-all', 'bg-success' => $curDone === $curList->count(), 'bg-brand' => $curDone !== $curList->count()]) style="width: {{ $curDone / $curList->count() * 100 }}%"></div></div>
            @endif
        </header>
        @php
            $itemRow = function ($it) use ($deal, $base, $hidden, $canUpdate, $facts) {
                return view('workflow._item', compact('it', 'deal', 'base', 'hidden', 'canUpdate', 'facts'))->render();
            };
            $curItems = $items[$card->stage_id] ?? collect();
        @endphp
        <ul class="divide-y divide-line">
            @forelse($curItems as $it)
                {!! $itemRow($it) !!}
            @empty
                <li class="px-4 py-3 text-sm text-muted">{{ __('Bu addımda iş yoxdur.') }}</li>
            @endforelse
        </ul>
        @if($canUpdate)
            <details class="border-t border-line">
                <summary class="px-4 py-2.5 text-sm text-brand-ink cursor-pointer select-none">+ {{ __('İş əlavə et') }}</summary>
                <form method="POST" action="{{ route('workflow.items.store', $base) }}" class="px-4 pb-4 grid sm:grid-cols-2 gap-2">@csrf {!! $hidden !!}
                    <input name="title" class="input sm:col-span-2" maxlength="190" required placeholder="{{ __('Nə edilməlidir?') }}" aria-label="{{ __('İş') }}">
                    <select name="stage_id" class="input" aria-label="{{ __('Addım') }}">
                        @foreach($stages as $s)<option value="{{ $s->id }}" @selected($s->id === $card->stage_id)>{{ __($s->name) }}</option>@endforeach
                    </select>
                    <select name="assignee_id" class="input" aria-label="{{ __('Kim edəcək') }}">
                        <option value="">{{ __('Kim edəcək…') }}</option>
                        @foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                    </select>
                    <input type="date" name="due_date" class="input" aria-label="{{ __('Son tarix') }}">
                    <label class="inline-flex items-center gap-2 text-sm"><input type="hidden" name="required" value="0"><input type="checkbox" name="required" value="1" class="checkbox"> {{ __('Məcburi (bitmədən addım keçmir)') }}</label>
                    <button class="btn btn-primary btn-sm sm:col-span-2"><x-icon name="plus" class="size-4"/> {{ __('Əlavə et') }}</button>
                </form>
            </details>
        @endif
        @foreach($stages as $s)
            @continue($s->id === $card->stage_id || ($items[$s->id] ?? collect())->isEmpty())
            @php $list = $items[$s->id]; $doneN = $list->filter->isDone()->count(); @endphp
            <details class="border-t border-line">
                <summary class="px-4 py-2.5 text-sm cursor-pointer select-none flex items-center gap-2">
                    <span class="size-2 rounded-full {{ WorkflowStage::DOT[$s->color] ?? 'bg-slate-400' }}"></span> {{ __($s->name) }}
                    <span @class(['ml-auto text-xs font-mono', 'text-success' => $doneN === $list->count(), 'text-muted' => $doneN !== $list->count()])>{{ $doneN }}/{{ $list->count() }}</span>
                </summary>
                <ul class="divide-y divide-line bg-surface-2/40">
                    @foreach($list as $it){!! $itemRow($it) !!}@endforeach
                </ul>
            </details>
        @endforeach
    </section>

    {{-- who held it and how long --}}
    <section class="grid sm:grid-cols-2 gap-4">
        <div class="card overflow-hidden">
            <header class="px-4 py-3 border-b border-line"><h3 class="text-sm font-semibold">{{ __('Kimdə nə qədər qaldı') }}</h3></header>
            <table class="table-g text-sm">
                <tbody>
                @forelse(collect($durations['people'])->sortDesc() as $uid => $h)
                    <tr><td>{{ $userName($uid) }}@if($uid === $card->assignee_id && ! $card->isFinished()) <span class="badge badge-teal !h-5">{{ __('indi') }}</span>@endif</td><td class="num">{{ $fmtH($h) }}</td></tr>
                @empty
                    <tr><td class="text-muted">—</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($canUpdate)
            <form method="POST" action="{{ route('workflow.meta', $base) }}" class="card p-4 space-y-2">@csrf @method('PUT') {!! $hidden !!}
                <h3 class="text-sm font-semibold">{{ __('Prioritet və tarixlər') }}</h3>
                <label class="field-label" for="wf-pr">{{ __('Prioritet') }}</label>
                <select id="wf-pr" name="priority" class="input !h-9">
                    @foreach(config('glaust.statuses.priority') as $k => [$l])<option value="{{ $k }}" @selected($card->priority === $k)>{{ __($l) }}</option>@endforeach
                </select>
                <label class="field-label" for="wf-sd">{{ __('Bu addımın son müddəti') }}</label>
                <input id="wf-sd" type="date" name="stage_due_at" value="{{ $card->stage_due_at?->toDateString() }}" class="input !h-9">
                <label class="field-label" for="wf-dd">{{ __('Sifarişin bitmə hədəfi') }}</label>
                <input id="wf-dd" type="date" name="due_date" value="{{ $card->due_date?->toDateString() }}" class="input !h-9">
                <button class="btn btn-secondary btn-sm w-full">{{ __('Yadda saxla') }}</button>
            </form>
        @endif
    </section>

    {{-- comments and everything that happened --}}
    <section class="card overflow-hidden">
        <header class="px-4 py-3 border-b border-line"><h3 class="text-sm font-semibold">{{ __('Şərhlər və tarixçə') }}</h3></header>
        <form method="POST" action="{{ route('workflow.comment', $base) }}" class="p-4 space-y-2 border-b border-line">@csrf {!! $hidden !!}
            <textarea name="body" rows="3" class="input" maxlength="5000" required placeholder="{{ __('Şərh yazın…') }}" aria-label="{{ __('Şərh') }}"></textarea>
            <div class="flex flex-wrap items-center gap-2">
                <label class="text-xs text-muted" for="wf-mention">{{ __('Bildiriş göndər') }}:</label>
                <select id="wf-mention" name="mentions[]" multiple size="1" class="input !h-9 !w-auto min-w-48" title="{{ __('Ctrl / ⌘ ilə bir neçəsini seçin') }}">
                    @foreach($users as $u)@continue($u->id === auth()->id())<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                </select>
                <button class="btn btn-primary btn-sm ml-auto"><x-icon name="message" class="size-4"/> {{ __('Göndər') }}</button>
            </div>
        </form>
        <ol class="divide-y divide-line">
            @foreach($events->reverse() as $e)
                <li class="px-4 py-3 flex gap-3">
                    <x-avatar :user="$e->user" size="xs" class="mt-0.5"/>
                    <div class="min-w-0 flex-1 text-sm">
                        <div class="flex flex-wrap items-baseline gap-x-2">
                            <b class="font-medium">{{ $e->user?->name ?? __('Sistem') }}</b>
                            <span class="text-xs text-faint font-mono">{{ azdate($e->created_at, true) }}</span>
                        </div>
                        @switch($e->type)
                            @case('comment')
                                <div class="mt-1 whitespace-pre-line rounded-lg bg-surface-2 px-3 py-2">{{ $e->body }}</div>
                                @if($e->meta['mentions'] ?? null)<div class="mt-1 text-xs text-muted">→ {{ collect($e->meta['mentions'])->map($userName)->implode(', ') }}</div>@endif
                                @break
                            @case('created')
                                <div class="text-muted">{{ __('Lövhəyə əlavə edildi') }}: <b>{{ __((string) $e->toStage?->name) }}</b>@if($e->to_user_id) · {{ $userName($e->to_user_id) }}@endif</div>
                                @break
                            @case('moved')
                            @case('auto')
                                <div class="text-muted">
                                    {{ $e->type === 'auto' ? __('Sistem keçirdi') : __('Keçirdi') }}: {{ $e->fromStage ? __($e->fromStage->name) : '—' }} → <b class="text-ink">{{ __((string) $e->toStage?->name) }}</b>
                                    @if($e->to_user_id && $e->to_user_id !== $e->from_user_id) · {{ __('indi') }} {{ $userName($e->to_user_id) }}-də @endif
                                    @if($e->meta['forced'] ?? false)<span class="badge badge-amber !h-5">{{ __('məcburi işlər bitmədən') }}</span>@endif
                                </div>
                                @break
                            @case('handoff')
                                <div class="text-muted">{{ __('Ötürdü') }}: {{ $e->from_user_id ? $userName($e->from_user_id) : '—' }} → <b class="text-ink">{{ $userName($e->to_user_id) }}</b></div>
                                @if($e->body)<div class="mt-1 rounded-lg bg-surface-2 px-3 py-2">{{ $e->body }}</div>@endif
                                @break
                            @case('next')
                                <div class="text-muted">{{ __('Növbəti addımı edəcək') }}: <b class="text-ink">{{ $e->to_user_id ? $userName($e->to_user_id) : __('addımın öz icraçısı') }}</b></div>
                                @break
                            @case('due')
                                <div class="text-muted">{{ __('Prioritet / tarixlər dəyişdi') }}: {{ status_label('priority', $e->meta['priority'] ?? 'medium') }}@if($e->meta['stage_due'] ?? null) · {{ __('addım') }} {{ azdate($e->meta['stage_due']) }}@endif @if($e->meta['due_date'] ?? null) · {{ __('hədəf') }} {{ azdate($e->meta['due_date']) }}@endif</div>
                                @break
                            @default
                                <div class="text-muted">{{ $e->body }}@if($e->toStage) <span class="text-faint">· {{ __($e->toStage->name) }}</span>@endif</div>
                        @endswitch
                    </div>
                </li>
            @endforeach
        </ol>
    </section>
</div>
