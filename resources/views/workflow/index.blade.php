@use(App\Models\WorkflowStage)
<x-layouts.app :title="__('Layihə idarəetməsi')" wide>
    @php
        $scopeVal = $all ? 'all' : $companies->first()->id;
        $q = fn (array $over) => request()->fullUrlWithQuery($over + ['open' => null, 'scope' => $scopeVal]);
        $openCount = $cards->reject->isFinished()->count();
        $lateCount = $cards->filter->isLate()->count();
        $mineCount = $cards->reject->isFinished()->filter(fn ($c) => $c->assignee_id === auth()->id())->count();
        $back = request()->fullUrlWithQuery(['open' => null]);
        $feed = auth()->user()->calendar_token ? route('workflow.feed', auth()->user()->calendar_token) : null;
        $left = function ($card) {
            if ($card->isFinished()) {
                return [__('Bitib :d', ['d' => azdate($card->finished_at)]), 'text-success'];
            }
            if (! $card->stage_due_at) {
                return [null, 'text-muted'];
            }
            $mins = now()->diffInMinutes($card->stage_due_at, false);
            $days = (int) floor(abs($mins) / 1440);
            $hours = (int) floor((abs($mins) % 1440) / 60);
            $span = $days ? __(':d gün', ['d' => $days]).($days < 3 && $hours ? ' '.__(':h saat', ['h' => $hours]) : '') : __(':h saat', ['h' => max(1, $hours)]);

            return $mins < 0 ? [__(':s gecikir', ['s' => $span]), 'text-danger font-semibold'] : [__(':s qalıb', ['s' => $span]), $mins < 1440 ? 'text-saffron font-medium' : 'text-muted'];
        };
    @endphp

    <div x-data="workflowBoard(@js(url('workflow/card')), @js($back))" x-init="boot(@js(request('open')))">
    <x-page-header :title="__('Layihə idarəetməsi')" icon="kanban" :subtitle="__('Sifarişlər addım-addım: müqavilədən bağlanışa qədər — kimdə, hansı işdə, nə qədər vaxt qalıb')">
        <x-slot:actions>
            <form method="POST" action="{{ route('workflow.sync') }}">@csrf <input type="hidden" name="scope" value="{{ $scopeVal }}">
                <button class="btn btn-secondary" title="{{ __('Sistemdəki faktları indi yenidən oxu') }}"><x-icon name="refresh" class="size-4"/> {{ __('Yenilə') }}</button>
            </form>
            <button type="button" class="btn btn-secondary" @click="calendarOpen = true"><x-icon name="calendar" class="size-4"/> {{ __('Təqvimə qoş') }}</button>
            @can('settings.update')
                <a href="{{ route('workflow.settings') }}" class="btn btn-secondary"><x-icon name="settings" class="size-4"/> {{ __('Addımlar') }}</a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap items-center gap-3 mb-4">
        @if($multi)
            <div class="flex flex-wrap items-center gap-2">
                <div class="segmented flex-wrap" role="group" aria-label="{{ __('Şirkətlər') }}">
                    <a href="{{ $q(['scope' => 'all']) }}" @class(['is-on' => $all])><x-icon name="layers" class="size-4"/> {{ __('Bütün şirkətlər') }}</a>
                    @foreach($choices as $c)
                        <a href="{{ $q(['scope' => $c->id]) }}" @class(['is-on' => ! $all && $scopeVal === $c->id])><x-icon name="building" class="size-4"/> {{ $c->name }}</a>
                    @endforeach
                </div>
                @if($pinned === $scopeVal)
                    <span class="inline-flex items-center gap-1 text-xs text-brand-ink" title="{{ __('Lövhə sizin üçün həmişə bununla açılır') }}"><x-icon name="flag" class="size-3.5"/> {{ __('Sizin seçiminiz') }}</span>
                @else
                    <form method="POST" action="{{ route('workflow.board-company') }}">@csrf
                        <input type="hidden" name="company" value="{{ $scopeVal }}">
                        @if($view !== 'board')<input type="hidden" name="view" value="{{ $view }}">@endif
                        <button class="btn btn-ghost btn-sm text-brand-ink"><x-icon name="flag" class="size-3.5"/> {{ $all ? __('Mənim üçün həmişə bütün şirkətləri göstər') : __('Mənim üçün həmişə bu şirkətdən göstər') }}</button>
                    </form>
                @endif
            </div>
        @endif
        <div class="flex flex-wrap gap-2 text-xs ml-auto">
            <span class="badge badge-slate">{{ __('Açıq') }}: <b class="font-mono">{{ $openCount }}</b></span>
            <a href="{{ $q(['late' => $f['late'] ? null : 1]) }}" @class(['badge', 'badge-rose' => $lateCount, 'badge-slate' => ! $lateCount])>{{ __('Gecikən') }}: <b class="font-mono">{{ $lateCount }}</b></a>
            <a href="{{ $q(['mine' => $f['mine'] ? null : 1]) }}" class="badge badge-teal">{{ __('Məndə') }}: <b class="font-mono">{{ $mineCount }}</b></a>
        </div>
    </div>

    <nav class="flex gap-6 border-b border-line mb-4 overflow-x-auto" aria-label="{{ __('Görünüş') }}">
        @foreach(['board' => ['kanban', __('Lövhə')], 'calendar' => ['calendar', __('Təqvim')], 'list' => ['list', __('Siyahı')], 'stats' => ['chart', __('Statistika')]] as $key => [$icon, $label])
            <a href="{{ $q(['view' => $key === 'board' ? null : $key]) }}" @class(['tab-link inline-flex items-center gap-1.5', 'is-active' => $view === $key])><x-icon :name="$icon" class="size-4"/> {{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" class="card p-3 mb-5 flex flex-wrap items-center gap-3">
        @foreach(['view' => $view === 'board' ? null : $view, 'scope' => $scopeVal, 'month' => request('month')] as $k => $v)
            @if($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        <div class="relative flex-1 min-w-52">
            <x-icon name="search" class="size-4 absolute left-3 top-1/2 -translate-y-1/2 text-faint"/>
            <input name="q" value="{{ $f['q'] }}" placeholder="{{ __('Sifariş, alıcı, satıcı, layihə…') }}" class="input !pl-9" aria-label="{{ __('Axtarış') }}">
        </div>
        <select name="assignee" class="input !w-auto" aria-label="{{ __('Məsul') }}">
            <option value="">{{ __('Hamı') }}</option>
            @foreach($people as $p)<option value="{{ $p->id }}" @selected($f['assignee'] === $p->id)>{{ $p->name }}</option>@endforeach
        </select>
        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="mine" value="1" @checked($f['mine']) class="checkbox"> {{ __('Yalnız məndə olanlar') }}</label>
        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="late" value="1" @checked($f['late']) class="checkbox"> {{ __('Gecikənlər') }}</label>
        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="done" value="1" @checked($f['done']) class="checkbox"> {{ __('Bütün bitənlər') }}</label>
        <button class="btn btn-primary btn-sm"><x-icon name="filter" class="size-4"/> {{ __('Tətbiq et') }}</button>
        @if($f['q'] !== '' || $f['assignee'] || $f['mine'] || $f['late'] || $f['done'])
            <a href="{{ route('workflow.index', array_filter(['view' => $view === 'board' ? null : $view, 'scope' => $scopeVal])) }}" class="btn btn-ghost btn-sm">{{ __('Təmizlə') }}</a>
        @endif
    </form>

    @if($view === 'board')
        @php $byCol = $cards->groupBy(fn ($c) => $c->stage?->matchKey()); @endphp
        <div class="grid grid-flow-col auto-cols-[minmax(280px,1fr)] gap-4 overflow-x-auto pb-4 -mx-4 px-4 sm:mx-0 sm:px-0 snap-x" x-ref="board">
            @foreach($columns as $col)
                @php $list = $byCol[$col['key']] ?? collect(); $over = $col['wip'] && $list->reject->isFinished()->count() > $col['wip']; @endphp
                <section class="flex flex-col min-h-[260px] rounded-[var(--radius-card)] bg-surface-2/70 border border-line snap-start" aria-label="{{ __($col['name']) }}">
                    <div class="h-1 rounded-t-[var(--radius-card)] {{ WorkflowStage::DOT[$col['color']] ?? 'bg-slate-400' }}"></div>
                    <header class="flex items-center gap-2 px-3.5 h-12 shrink-0">
                        <span class="size-2 rounded-full {{ WorkflowStage::DOT[$col['color']] ?? 'bg-slate-400' }}"></span>
                        <h3 class="text-sm font-semibold truncate">{{ __($col['name']) }}</h3>
                        <span @class(['text-xs font-mono', 'text-danger font-semibold' => $over, 'text-muted' => ! $over]) data-count-for="{{ $col['key'] }}"
                              title="{{ $col['wip'] ? __('Limit: :n', ['n' => $col['wip']]) : '' }}">{{ $list->count() }}{{ $col['wip'] ? '/'.$col['wip'] : '' }}</span>
                        @if($col['sla'])<span class="ml-auto text-[11px] text-faint inline-flex items-center gap-1" title="{{ __('Addımın müddəti (iş günü)') }}"><x-icon name="timer" class="size-3"/>{{ $col['sla'] }} {{ __('gün') }}</span>@endif
                    </header>
                    <div class="flex-1 px-2.5 pb-2.5 space-y-2 min-h-24" data-column="{{ $col['key'] }}">
                        @foreach($list as $card)
                            @php [$leftText, $leftClass] = $left($card); $used = $card->slaUsed(); $key = $card->company->id.'-'.$card->deal_id; @endphp
                            <article data-id="{{ $key }}" @if($card->can_update) data-movable @endif
                                     @click="if (!$event.target.closest('a')) openCard(@js($key))" @keydown.enter="openCard(@js($key))" tabindex="0"
                                     @class(['card p-3 cursor-pointer hover:border-line-strong transition-colors group focus-visible:outline-2 focus-visible:outline-brand', 'ring-1 ring-danger/40' => $card->isLate(), 'opacity-70' => $card->isFinished()])>
                                <div class="flex items-center gap-1.5 text-[11px]">
                                    @if($all)<span class="badge badge-slate !h-5 !text-[10px] truncate max-w-32" title="{{ $card->company->name }}">{{ $card->company->name }}</span>@endif
                                    <span class="font-mono font-semibold text-ink">{{ $card->deal->code }}</span>
                                    @if(in_array($card->priority, ['high', 'critical'], true))<x-status group="priority" :value="$card->priority" :dot="false" class="!h-5 !text-[10px]"/>@endif
                                    @if($card->manual_stage)<span class="text-faint" title="{{ __('Əl ilə yerləşdirilib — sistem bu addımdan özü keçirmir') }}"><x-icon name="lock" class="size-3"/></span>@endif
                                    @if($card->can_update)<x-icon name="grip" class="size-4 text-faint opacity-0 group-hover:opacity-100 ml-auto"/>@endif
                                </div>
                                <div class="mt-1 text-sm font-medium leading-snug line-clamp-2">{{ $card->deal->title }}</div>
                                <div class="mt-0.5 text-xs text-muted truncate">{{ $card->deal->counterparty?->name ?? '—' }} ← {{ $card->deal->supplier?->name ?? '—' }}</div>
                                @if($card->stage_items->isNotEmpty() && ! $card->isFinished())
                                    <ul class="mt-2.5 space-y-1 rounded-lg bg-surface-2/60 px-2.5 py-2" aria-label="{{ __('Bu addımın işləri') }}">
                                        @foreach($card->stage_items as $it)
                                            @php $isNow = $it->id === $card->now_id; @endphp
                                            <li class="flex items-start gap-2 text-[11.5px] leading-snug">
                                                @if($it->done_at)
                                                    <span class="mt-px grid place-items-center size-3.5 shrink-0 rounded-full bg-success text-white"><x-icon name="check" class="size-2.5" stroke="3"/></span>
                                                    <span class="text-muted line-through decoration-line-strong">{{ __($it->title) }}</span>
                                                @elseif($isNow)
                                                    <span class="mt-px size-3.5 shrink-0 rounded-full border-2 border-brand bg-brand-soft"></span>
                                                    @if($card->now_url)<a href="{{ $card->now_url }}" class="font-semibold text-brand-ink hover:underline">{{ __($it->title) }} →</a>
                                                    @else<span class="font-semibold text-ink">{{ __($it->title) }}</span>@endif
                                                @else
                                                    <span class="mt-px size-3.5 shrink-0 rounded-full border border-line-strong"></span>
                                                    <span class="text-ink-2">{{ __($it->title) }}@if($it->required)<span class="text-danger"> *</span>@endif</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if($used !== null)
                                    <div class="mt-2 h-1 rounded-full bg-surface-2 overflow-hidden" title="{{ __('Addımın vaxtının :p%-i keçib', ['p' => $used]) }}">
                                        <div @class(['h-full rounded-full', 'bg-danger' => $used >= 100, 'bg-saffron' => $used >= 75 && $used < 100, 'bg-brand' => $used < 75]) style="width: {{ min(100, $used) }}%"></div>
                                    </div>
                                @endif
                                <div class="mt-2 flex items-center gap-2 flex-wrap">
                                    @if($leftText)<span class="inline-flex items-center gap-1 text-[11px] {{ $leftClass }}"><x-icon name="clock" class="size-3"/>{{ $leftText }}</span>@endif
                                    @if($card->items_total)<span class="inline-flex items-center gap-1 text-[11px] text-muted font-mono"><x-icon name="list-checks" class="size-3"/>{{ $card->items_done }}/{{ $card->items_total }}</span>@endif
                                    @if($card->comments_count)<span class="inline-flex items-center gap-1 text-[11px] text-muted font-mono"><x-icon name="message" class="size-3"/>{{ $card->comments_count }}</span>@endif
                                    <span class="ml-auto inline-flex items-center gap-0.5">
                                        <x-avatar :user="$card->assignee" size="xs"/>
                                        @if($card->nextAssignee && $card->next_assignee_id !== $card->assignee_id)
                                            <x-icon name="arrow-right" class="size-3 text-faint"/><x-avatar :user="$card->nextAssignee" size="xs" class="opacity-70"/>
                                        @endif
                                    </span>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
        <p class="text-xs text-muted mt-1">{{ __('Hər addımın işləri kartın içindədir. Kartı sürüşdürüb başqa addıma keçirin. Sistemdə iş görüləndə (faktura import, ödəniş, akt…) kart özü növbəti addıma keçir. Əl ilə qoyulan kartı (🔒) sistem yerindən tərpətmir.') }}</p>

    @elseif($view === 'calendar')
        @php $prev = $month->subMonth()->format('Y-m'); $next = $month->addMonth()->format('Y-m'); @endphp
        <div class="card overflow-hidden max-w-5xl mx-auto">
            <header class="flex items-center gap-2 px-4 h-12">
                <h2 class="text-sm font-semibold">{{ az_month($month->month) }} <span class="text-muted font-normal">{{ $month->year }}</span></h2>
                <div class="ml-auto flex items-center gap-1">
                    <a href="{{ $q(['month' => now()->format('Y-m')]) }}" class="btn btn-ghost btn-sm !h-7 !px-2 text-xs">{{ __('Bu gün') }}</a>
                    <a href="{{ $q(['month' => $prev]) }}" class="btn btn-ghost btn-icon !size-7" aria-label="{{ __('Əvvəlki ay') }}"><x-icon name="chevron-left" class="size-4"/></a>
                    <a href="{{ $q(['month' => $next]) }}" class="btn btn-ghost btn-icon !size-7" aria-label="{{ __('Növbəti ay') }}"><x-icon name="chevron-right" class="size-4"/></a>
                </div>
            </header>
            <div class="hidden md:grid grid-cols-7 border-y border-line text-[10px] font-semibold uppercase tracking-wider text-faint">
                @foreach(['B.e', __('Ç.a'), __('Ç'), 'C.a', 'C', __('Ş'), 'B'] as $d)<div class="px-2 py-1.5 text-center">{{ $d }}</div>@endforeach
            </div>
            <div class="grid md:grid-cols-7">
                @for($d = $calFrom; $d->lte($calTo); $d = $d->addDay())
                    @php
                        $list = $events[$d->format('Y-m-d')] ?? [];
                        $inMonth = $d->month === $month->month;
                        $done = array_values(array_filter($list, fn ($e) => $e['kind'] === 'done'));
                        $rest = array_values(array_filter($list, fn ($e) => $e['kind'] !== 'done'));
                    @endphp
                    <div @class(['md:h-[92px] md:overflow-hidden border-b md:border-r border-line/70 px-1.5 py-1 [&:nth-child(7n)]:border-r-0', 'bg-surface-2/40' => ! $inMonth, 'bg-brand-soft/30' => $d->isToday(), 'hidden md:block' => ! $inMonth && ! $list])>
                        <div class="flex items-center gap-1 mb-0.5">
                            <span @class(['text-[11px] font-mono grid place-items-center size-5 rounded-full', 'bg-brand text-white font-semibold' => $d->isToday(), 'text-faint' => ! $inMonth, 'text-ink-2' => $inMonth && ! $d->isToday()])>{{ $d->day }}</span>
                            <span class="md:hidden text-xs text-muted">{{ az_weekday($d) }}</span>
                            @if($done)
                                <span class="ml-auto inline-flex items-center gap-0.5 rounded-full bg-success-soft px-1.5 text-[10px] font-medium text-success" title="{{ __('Bitən sifarişlər') }}: {{ collect($done)->pluck('title')->map(fn ($t) => ltrim($t, '✓ '))->implode(', ') }}"><x-icon name="check" class="size-2.5" stroke="3"/>{{ count($done) }}</span>
                            @endif
                        </div>
                        <div class="space-y-0.5">
                            @foreach(array_slice($rest, 0, 3) as $e)
                                <button type="button" @click="openCard(@js($e['open']))" title="{{ $e['title'] }}{{ $e['who'] ? ' · '.$e['who'] : '' }}"
                                        class="flex w-full items-center gap-1 rounded px-1 py-px text-left text-[10.5px] leading-4 hover:bg-surface-2">
                                    <span @class(['size-1.5 shrink-0 rounded-full', WorkflowStage::DOT[$e['color'] ?? 'slate'] ?? 'bg-slate-400' => ! $e['late'], 'bg-danger' => $e['late']])></span>
                                    <span @class(['truncate', 'text-danger font-medium' => $e['late'], 'text-ink-2' => ! $e['late']])>{{ $e['title'] }}</span>
                                </button>
                            @endforeach
                            @if(count($rest) > 3)<div class="text-[10px] text-muted px-1">+{{ count($rest) - 3 }} {{ __('daha') }}</div>@endif
                        </div>
                    </div>
                @endfor
            </div>
            <footer class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2 text-[11px] text-muted">
                <span class="inline-flex items-center gap-1"><span class="size-1.5 rounded-full bg-violet-500"></span>{{ __('addımın son müddəti') }}</span>
                <span class="inline-flex items-center gap-1"><span class="size-1.5 rounded-full bg-rose-500"></span>🏁 {{ __('Sifarişin hədəfi') }}</span>
                <span class="inline-flex items-center gap-1"><span class="size-1.5 rounded-full bg-blue-500"></span>{{ __('kartdakı iş') }}</span>
                <span class="inline-flex items-center gap-1"><span class="size-1.5 rounded-full bg-danger"></span>{{ __('gecikir') }}</span>
                <span class="inline-flex items-center gap-1 text-success"><x-icon name="check" class="size-3"/>{{ __('bitən sifarişlər') }}</span>
                <button type="button" class="ml-auto text-brand-ink hover:underline" @click="calendarOpen = true">{{ __('Öz təqviminizə qoşun') }}</button>
            </footer>
        </div>

    @elseif($view === 'list')
        <div class="card overflow-hidden">
            @if($cards->isEmpty())
                <x-empty icon="kanban" :title="__('Kart tapılmadı')"/>
            @else
                <div class="overflow-x-auto">
                    <table class="table-g table-stack">
                        <thead><tr>@if($all)<th>{{ __('Şirkət') }}</th>@endif<th>Sifariş</th><th>{{ __('Addım') }}</th><th>{{ __('İndi görüləcək iş') }}</th><th>{{ __('Kimdə') }}</th><th>{{ __('Növbəti') }}</th><th>{{ __('Vaxt') }}</th><th class="!text-right">{{ __('İşlər') }}</th></tr></thead>
                        <tbody>
                        @foreach($cards->sortBy(fn ($c) => [$c->isFinished() ? 1 : 0, $c->isLate() ? 0 : 1, $c->stage_due_at?->timestamp ?? PHP_INT_MAX]) as $card)
                            @php [$leftText, $leftClass] = $left($card); $key = $card->company->id.'-'.$card->deal_id; @endphp
                            <tr class="cursor-pointer hover:bg-surface-2/60" @click="if (!$event.target.closest('a')) openCard(@js($key))">
                                @if($all)<td data-label="{{ __('Şirkət') }}" class="text-xs">{{ $card->company->name }}</td>@endif
                                <td data-label="Sifariş"><span class="font-mono font-semibold">{{ $card->deal->code }}</span><div class="text-xs text-muted truncate max-w-64">{{ $card->deal->title }}</div></td>
                                <td data-label="{{ __('Addım') }}"><span class="badge {{ WorkflowStage::BADGE[$card->stage?->color] ?? 'badge-slate' }}">{{ __((string) $card->stage?->name) }}</span></td>
                                <td data-label="{{ __('İndi görüləcək iş') }}" class="text-sm">@if($card->now_url)<a href="{{ $card->now_url }}" class="text-brand-ink hover:underline">{{ __((string) $card->now_title) }}</a>@else{{ $card->now_title ? __($card->now_title) : '—' }}@endif</td>
                                <td data-label="{{ __('Kimdə') }}"><span class="inline-flex items-center gap-2"><x-avatar :user="$card->assignee" size="xs"/> <span class="text-sm">{{ $card->assignee?->name ?? '—' }}</span></span></td>
                                <td data-label="{{ __('Növbəti') }}" class="text-sm text-muted">{{ $card->nextAssignee?->name ?? '—' }}</td>
                                <td data-label="{{ __('Vaxt') }}" class="text-xs {{ $leftClass }}">{{ $leftText ?? '—' }}</td>
                                <td data-label="{{ __('İşlər') }}" class="num text-xs">{{ $card->items_done }}/{{ $card->items_total }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    @else
        @php
            $hex = ['slate' => '#64748b', 'blue' => '#3b82f6', 'violet' => '#8b5cf6', 'teal' => '#14b8a6', 'amber' => '#f59e0b', 'rose' => '#f43f5e', 'green' => '#0f9d8a', 'saffron' => '#e9a23b'];
            $fmtD = fn ($d) => $d >= 1 ? __(':d gün', ['d' => num($d, 1)]) : __(':h saat', ['h' => num(max(0.1, $d * 24), 1)]);
            $work = collect($columns)->reject(fn ($c) => $c['final']);
            $byStageCols = $work->filter(fn ($c) => ($byStage[$c['key']] ?? 0) > 0);
            $cfgStages = ['type' => 'donut', 'height' => 260, 'labels' => $byStageCols->map(fn ($c) => __($c['name']))->values(), 'series' => $byStageCols->map(fn ($c) => $byStage[$c['key']])->values(),
                'colors' => $byStageCols->map(fn ($c) => $hex[$c['color']] ?? '#64748b')->values(), 'totalLabel' => __('Açıq'), 'legend' => false];
            $cfgTime = ['type' => 'bar', 'horizontal' => true, 'height' => max(200, 56 * $work->count()), 'decimals' => 1, 'categories' => $work->map(fn ($c) => __($c['name']))->values(),
                'series' => [['name' => __('Faktiki, gün'), 'data' => $work->map(fn ($c) => isset($stageHours[$c['key']]) ? round($stageHours[$c['key']] / 24, 1) : 0)->values()],
                             ['name' => __('Limit, gün'), 'data' => $work->map(fn ($c) => $c['sla'] ? round($c['sla'] * 7 / 5, 1) : 0)->values()]],
                'colors' => ['#6366f1', '#cbd5e1']];
            $people = $byPerson->keys()->values();
            $cfgPeople = ['type' => 'bar', 'stacked' => true, 'height' => 280, 'categories' => $people,
                'series' => [['name' => __('Vaxtında'), 'data' => $byPerson->map(fn ($r) => $r['open'] - $r['late'])->values()], ['name' => __('Gecikən'), 'data' => $byPerson->pluck('late')->values()]],
                'colors' => ['#0f9d8a', '#e5484d']];
            $cfgHeld = ['type' => 'bar', 'height' => 280, 'decimals' => 1, 'categories' => $people,
                'series' => [['name' => __('Orta: addımda neçə gündür'), 'data' => $byPerson->map(fn ($r) => round($r['avg_age'], 1))->values()], ['name' => __('Ən köhnə iş, gün'), 'data' => $byPerson->map(fn ($r) => round($r['oldest'], 1))->values()]],
                'colors' => ['#6366f1', '#e9a23b']];
            $cfgMonths = ['type' => 'area', 'height' => 260, 'categories' => $months->keys()->map(fn ($m) => az_month((int) substr($m, 5, 2)))->values(),
                'series' => [['name' => __('Başlayan'), 'data' => $startedMonths->values()], ['name' => __('Bitən'), 'data' => $months->values()]], 'colors' => ['#6366f1', '#0f9d8a']];
            $cfgAging = ['type' => 'bar', 'height' => 260, 'categories' => array_keys($aging), 'series' => [['name' => __('Kart'), 'data' => array_values($aging)]],
                'colors' => ['#e9a23b'], 'legend' => false];
            $kpis = [
                ['wallet', __('Açıq sifarişlər'), $openCount, $cards->count().' '.__('kart lövhədə'), 'text-ink'],
                ['alert', __('Gecikən addımlar'), $lateCount, $openCount ? num($lateCount / $openCount * 100, 0).'% '.__('açıqların') : '—', $lateCount ? 'text-danger' : 'text-ink'],
                ['timer', __('48 saatda bitməli'), $dueSoon, __('vaxtı yaxınlaşan addımlar'), $dueSoon ? 'text-saffron' : 'text-ink'],
                ['target', __('Vaxtında bitən addımlar'), $onTimeRate === null ? '—' : num($onTimeRate, 0).'%', __('son 180 gün, limitə görə'), $onTimeRate !== null && $onTimeRate < 70 ? 'text-danger' : 'text-success'],
                ['clock', __('Bir sifariş orta hesabla'), $cycle === null ? '—' : num($cycle, 1), __('gün, başlanğıcdan bitənə'), 'text-ink'],
                ['check-circle', __('Bu ay bitən'), $finishedMonth, az_month(now()->month).' '.now()->year, 'text-success'],
            ];
        @endphp
        <div class="grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3 mb-5">
            @foreach($kpis as [$icon, $label, $value, $hint, $tone])
                <div class="card p-4 relative overflow-hidden" style="--i:{{ $loop->index }}">
                    <div class="flex items-center gap-2 text-xs text-muted"><span class="grid place-items-center size-7 rounded-lg bg-surface-2"><x-icon :name="$icon" class="size-4"/></span>{{ $label }}</div>
                    <div class="mt-2 text-2xl font-semibold font-mono {{ $tone }}">{{ $value }}</div>
                    <div class="text-[11px] text-muted mt-0.5 truncate">{{ $hint }}</div>
                </div>
            @endforeach
        </div>

        <div class="grid lg:grid-cols-3 gap-5 mb-5">
            <section class="card p-5">
                <h2 class="text-sm font-semibold">{{ __('Açıq sifarişlər addımlara görə') }}</h2>
                <p class="text-xs text-muted">{{ __('İş indi harada yığılıb') }}</p>
                <div class="mt-3" x-chart="{{ json_encode($cfgStages) }}"><div class="skeleton h-[260px]"></div></div>
                <ul class="mt-2 space-y-1.5 text-sm">
                    @foreach($byStageCols as $c)
                        <li class="flex items-center gap-2"><span class="size-2.5 rounded-full {{ WorkflowStage::DOT[$c['color']] ?? 'bg-slate-400' }}"></span>{{ __($c['name']) }}<b class="ml-auto font-mono">{{ $byStage[$c['key']] }}</b></li>
                    @endforeach
                </ul>
            </section>
            <section class="card p-5 lg:col-span-2">
                <h2 class="text-sm font-semibold">{{ __('Addımlarda orta vaxt və limit') }}</h2>
                <p class="text-xs text-muted">{{ __('Son 180 gündə bitmiş addımlar, gün — limiti keçən xətt darboğazdır') }}</p>
                <div class="mt-3" x-chart="{{ json_encode($cfgTime) }}"><div class="skeleton h-[240px]"></div></div>
            </section>
        </div>

        <div class="grid lg:grid-cols-2 gap-5 mb-5">
            <section class="card p-5">
                <h2 class="text-sm font-semibold">{{ __('Kimdə nə qədər iş var') }}</h2>
                <p class="text-xs text-muted">{{ __('Açıq kartlar: vaxtında və gecikən') }}</p>
                <div class="mt-3" x-chart="{{ json_encode($cfgPeople) }}"><div class="skeleton h-[280px]"></div></div>
            </section>
            <section class="card p-5">
                <h2 class="text-sm font-semibold">{{ __('İş kimdə nə qədər vaxtdır') }}</h2>
                <p class="text-xs text-muted">{{ __('Kartlar indiki addımda orta hesabla və ən uzunu neçə gündür') }}</p>
                <div class="mt-3" x-chart="{{ json_encode($cfgHeld) }}"><div class="skeleton h-[280px]"></div></div>
            </section>
        </div>

        <section class="card overflow-hidden mb-5">
            <header class="px-5 py-4 border-b border-line"><h2 class="text-sm font-semibold">{{ __('İşçilər üzrə KPI') }}</h2><p class="text-xs text-muted">{{ __('Açıq kartlar, gecikmə, işin onda qaldığı vaxt və son 30 gündə görülən işlər') }}</p></header>
            <div class="overflow-x-auto">
                <table class="table-g table-stack">
                    <thead><tr><th>{{ __('İşçi') }}</th><th class="!text-right">{{ __('Açıq') }}</th><th class="!text-right">{{ __('Gecikən') }}</th><th>{{ __('Vaxtında') }}</th><th class="!text-right">{{ __('Kartlar onda (cəmi)') }}</th><th class="!text-right">{{ __('Addımda orta') }}</th><th class="!text-right">{{ __('Ən köhnə') }}</th><th class="!text-right">{{ __('30 gündə iş') }}</th></tr></thead>
                    <tbody>
                    @forelse($byPerson as $name => $r)
                        @php $rate = $r['open'] ? ($r['open'] - $r['late']) / $r['open'] * 100 : 100; @endphp
                        <tr>
                            <td data-label="{{ __('İşçi') }}" class="font-medium">{{ $name }}</td>
                            <td data-label="{{ __('Açıq') }}" class="num">{{ $r['open'] }}</td>
                            <td data-label="{{ __('Gecikən') }}" @class(['num', 'text-danger font-semibold' => $r['late']])>{{ $r['late'] }}</td>
                            <td data-label="{{ __('Vaxtında') }}" class="min-w-36">
                                <div class="flex items-center gap-2"><div class="h-1.5 flex-1 rounded-full bg-surface-2 overflow-hidden"><div @class(['h-full rounded-full', 'bg-success' => $rate >= 80, 'bg-saffron' => $rate >= 50 && $rate < 80, 'bg-danger' => $rate < 50]) style="width: {{ $rate }}%"></div></div><span class="text-xs font-mono w-10 text-right">{{ num($rate, 0) }}%</span></div>
                            </td>
                            <td data-label="{{ __('Kartlar onda (cəmi)') }}" class="num text-xs">{{ $r['held'] ? $fmtD($r['held']) : '—' }}</td>
                            <td data-label="{{ __('Addımda orta') }}" class="num text-xs">{{ $fmtD($r['avg_age']) }}</td>
                            <td data-label="{{ __('Ən köhnə') }}" @class(['num text-xs', 'text-danger' => $r['oldest'] > 14])>{{ $fmtD($r['oldest']) }}</td>
                            <td data-label="{{ __('30 gündə iş') }}" class="num">{{ $r['done'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-muted">—</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <div class="grid lg:grid-cols-2 gap-5">
            <section class="card p-5">
                <h2 class="text-sm font-semibold">{{ __('Ayda başlayan və bitən sifarişlər') }}</h2>
                <p class="text-xs text-muted">{{ __('Son 6 ay') }}</p>
                <div class="mt-3" x-chart="{{ json_encode($cfgMonths) }}"><div class="skeleton h-[260px]"></div></div>
            </section>
            <section class="card p-5">
                <h2 class="text-sm font-semibold">{{ __('Açıq işin yaşı') }}</h2>
                <p class="text-xs text-muted">{{ __('Kartlar indiki addımda nə qədərdir') }}</p>
                <div class="mt-3" x-chart="{{ json_encode($cfgAging) }}"><div class="skeleton h-[260px]"></div></div>
            </section>
        </div>
    @endif

    {{-- the card: a drawer over the board --}}
    <div x-cloak x-show="cardOpen" class="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-label="{{ __('Kart') }}" @keydown.escape.window="closeCard()">
        <div class="absolute inset-0 bg-night/50 backdrop-blur-[2px]" x-show="cardOpen" x-transition.opacity @click="closeCard()"></div>
        <aside class="absolute right-0 top-0 h-full w-full max-w-3xl bg-canvas shadow-2xl overflow-y-auto" x-show="cardOpen"
               x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
               x-transition:leave="transition duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full">
            <div class="sticky top-0 z-10 flex items-center justify-end gap-2 px-4 h-12 bg-canvas/95 backdrop-blur border-b border-line">
                <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="closeCard()" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-5"/></button>
            </div>
            <div x-show="loading" class="p-8 text-center text-muted text-sm">{{ __('Yüklənir…') }}</div>
            <div x-show="!loading" x-html="cardHtml"></div>
        </aside>
    </div>

    {{-- connect to Google Calendar / Outlook / iPhone --}}
    <div x-cloak x-show="calendarOpen" class="fixed inset-0 z-50 grid place-items-center p-4" role="dialog" aria-modal="true" aria-label="{{ __('Təqvimə qoş') }}" @keydown.escape.window="calendarOpen = false">
        <div class="absolute inset-0 bg-night/50" @click="calendarOpen = false"></div>
        <div class="relative card w-full max-w-lg p-6 space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div><h2 class="text-base font-semibold">{{ __('Təqviminizə qoşun') }}</h2>
                    <p class="text-xs text-muted mt-1">{{ __('Sizdə olan və növbəti sizə gələcək addımların son müddətləri, sizə verilən işlər — bütün şirkətləriniz üzrə. Hər hadisədə 2 saat əvvəl xatırlatma var.') }}</p></div>
                <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="calendarOpen = false" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-4"/></button>
            </div>
            @if($feed)
                <div class="flex gap-2"><input readonly value="{{ $feed }}" class="input font-mono text-xs" x-ref="feed" @focus="$event.target.select()" aria-label="{{ __('Təqvim linki') }}">
                    <button type="button" class="btn btn-secondary btn-sm" @click="navigator.clipboard?.writeText($refs.feed.value); toast('success', @js(__('Link kopyalandı')))">{{ __('Kopyala') }}</button></div>
                <ol class="text-sm space-y-1.5 list-decimal pl-5">
                    <li><b>Google Calendar</b>: {{ __('soldakı «Digər təqvimlər» yanında «+» → «URL ilə» → linki yapışdırın → «Təqvim əlavə et».') }}</li>
                    <li><b>Outlook</b>: {{ __('«Təqvim əlavə et» → «İnternetdən abunə ol» → linki yapışdırın.') }}</li>
                    <li><b>iPhone / Mac</b>: <a class="text-brand-ink hover:underline" href="{{ preg_replace('#^https?://#', 'webcal://', $feed) }}">{{ __('bu linkə toxunun') }}</a> {{ __('və abunəni təsdiqləyin.') }}</li>
                </ol>
                <p class="text-[11px] text-muted">{{ __('Link şəxsidir — kimə versəniz, sizin işlərinizi görər. Google təqvimi bir neçə saatdan bir yeniləyir; bildirişlər sistemdə və mailə dərhal gəlir.') }}</p>
            @endif
            <form method="POST" action="{{ route('workflow.calendar-token') }}">@csrf
                <button class="btn {{ $feed ? 'btn-ghost text-danger' : 'btn-primary' }} btn-sm">{{ $feed ? __('Yeni link yarat (köhnəsi işləməz)') : __('Təqvim linkimi yarat') }}</button>
            </form>
        </div>
    </div>
    </div>
</x-layouts.app>
