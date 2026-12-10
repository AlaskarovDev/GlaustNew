@use(App\Models\WorkflowStage)
<x-layouts.app :title="__('Layihə idarəetməsi')" wide>
    @php
        $q = fn (array $over) => request()->fullUrlWithQuery($over + ['open' => null]);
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
    <x-page-header :title="__('Layihə idarəetməsi')" icon="kanban" :subtitle="__('Trade-lər addım-addım: müqavilədən bağlanışa qədər — kimdə, hansı işdə, nə qədər vaxt qalıb')">
        <x-slot:actions>
            <form method="POST" action="{{ route('workflow.sync') }}">@csrf <input type="hidden" name="scope" value="{{ $all ? 'all' : '' }}">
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
            <div class="segmented" role="group" aria-label="{{ __('Şirkətlər') }}">
                <a href="{{ $q(['scope' => null]) }}" @class(['is-on' => ! $all])><x-icon name="building" class="size-4"/> {{ tenant()->name }}</a>
                <a href="{{ $q(['scope' => 'all']) }}" @class(['is-on' => $all])><x-icon name="layers" class="size-4"/> {{ __('Bütün şirkətlər üzrə bax') }}</a>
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
        @foreach(['view' => $view === 'board' ? null : $view, 'scope' => $all ? 'all' : null, 'month' => request('month')] as $k => $v)
            @if($v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        <div class="relative flex-1 min-w-52">
            <x-icon name="search" class="size-4 absolute left-3 top-1/2 -translate-y-1/2 text-faint"/>
            <input name="q" value="{{ $f['q'] }}" placeholder="{{ __('Trade, alıcı, satıcı, layihə…') }}" class="input !pl-9" aria-label="{{ __('Axtarış') }}">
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
            <a href="{{ route('workflow.index', array_filter(['view' => $view === 'board' ? null : $view, 'scope' => $all ? 'all' : null])) }}" class="btn btn-ghost btn-sm">{{ __('Təmizlə') }}</a>
        @endif
    </form>

    @if($view === 'board')
        @php $byCol = $cards->groupBy(fn ($c) => $c->stage?->matchKey()); @endphp
        <div class="grid grid-flow-col auto-cols-[minmax(280px,1fr)] gap-4 overflow-x-auto pb-4 -mx-4 px-4 sm:mx-0 sm:px-0 snap-x" x-ref="board">
            @foreach($columns as $col)
                @php $list = $byCol[$col['key']] ?? collect(); $over = $col['wip'] && $list->reject->isFinished()->count() > $col['wip']; @endphp
                <section class="flex flex-col min-h-[260px] rounded-[var(--radius-card)] bg-surface-2/70 border border-line snap-start" aria-label="{{ $col['name'] }}">
                    <div class="h-1 rounded-t-[var(--radius-card)] {{ WorkflowStage::DOT[$col['color']] ?? 'bg-slate-400' }}"></div>
                    <header class="flex items-center gap-2 px-3.5 h-12 shrink-0">
                        <span class="size-2 rounded-full {{ WorkflowStage::DOT[$col['color']] ?? 'bg-slate-400' }}"></span>
                        <h3 class="text-sm font-semibold truncate">{{ $col['name'] }}</h3>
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
                                @if($card->now_title && ! $card->isFinished())
                                    <div class="mt-2 rounded-md bg-brand-soft/50 px-2 py-1.5 text-xs">
                                        <span class="text-muted">{{ __('İndi') }}:</span>
                                        @if($card->now_url)<a href="{{ $card->now_url }}" class="font-medium text-brand-ink hover:underline">{{ $card->now_title }} →</a>
                                        @else<span class="font-medium text-ink">{{ $card->now_title }}</span>@endif
                                    </div>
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
        <p class="text-xs text-muted mt-1">{{ __('Kartı sürüşdürüb başqa addıma keçirin. Sistemdə iş görüləndə (faktura import, ödəniş, akt…) kart özü növbəti addıma keçir. Əl ilə qoyulan kartı (🔒) sistem yerindən tərpətmir.') }}</p>

    @elseif($view === 'calendar')
        @php $prev = $month->subMonth()->format('Y-m'); $next = $month->addMonth()->format('Y-m'); @endphp
        <div class="card overflow-hidden">
            <header class="flex items-center justify-between px-5 h-14 border-b border-line">
                <a href="{{ $q(['month' => $prev]) }}" class="btn btn-ghost btn-sm btn-icon" aria-label="{{ __('Əvvəlki ay') }}"><x-icon name="chevron-left" class="size-4"/></a>
                <h2 class="text-base font-semibold">{{ az_month($month->month) }} {{ $month->year }}</h2>
                <a href="{{ $q(['month' => $next]) }}" class="btn btn-ghost btn-sm btn-icon" aria-label="{{ __('Növbəti ay') }}"><x-icon name="chevron-right" class="size-4"/></a>
            </header>
            <div class="hidden md:grid grid-cols-7 border-b border-line bg-surface-2 text-xs font-medium text-muted">
                @foreach(['B.e', __('Ç.a'), __('Ç'), 'C.a', 'C', __('Ş'), 'B'] as $d)<div class="px-3 py-2">{{ $d }}</div>@endforeach
            </div>
            <div class="grid md:grid-cols-7">
                @for($d = $calFrom; $d->lte($calTo); $d = $d->addDay())
                    @php $list = $events[$d->format('Y-m-d')] ?? []; $inMonth = $d->month === $month->month; @endphp
                    <div @class(['md:min-h-[120px] border-b md:border-r border-line p-2', 'bg-surface-2/50' => ! $inMonth, 'hidden md:block' => ! $inMonth && ! $list])>
                        <div class="flex items-center justify-between mb-1">
                            <span @class(['text-xs font-mono grid place-items-center size-6 rounded-full', 'bg-brand text-white font-semibold' => $d->isToday(), 'text-faint' => ! $inMonth, 'text-ink-2' => $inMonth && ! $d->isToday()])>{{ $d->day }}</span>
                            <span class="md:hidden text-xs text-muted">{{ az_weekday($d) }}</span>
                        </div>
                        <div class="space-y-1">
                            @foreach(array_slice($list, 0, 5) as $e)
                                <button type="button" @click="openCard(@js($e['open']))"
                                        @class(['block w-full text-left truncate rounded-md px-1.5 py-1 text-[11px] font-medium', WorkflowStage::BADGE[$e['color'] ?? 'slate'] ?? 'badge-slate', '!bg-danger-soft !text-danger' => $e['late']])
                                        title="{{ $e['title'] }}{{ $e['who'] ? ' · '.$e['who'] : '' }}">{{ $e['title'] }}</button>
                            @endforeach
                            @if(count($list) > 5)<div class="text-[11px] text-muted px-1">+{{ count($list) - 5 }} {{ __('daha') }}</div>@endif
                        </div>
                    </div>
                @endfor
            </div>
        </div>
        <p class="text-xs text-muted mt-2">{{ __('Addımların son müddətləri, Trade-in hədəf tarixi (🏁), kartdakı işlərin son tarixləri və bitən Trade-lər (✓). Öz təqviminizə qoşmaq üçün «Təqvimə qoş».') }}</p>

    @elseif($view === 'list')
        <div class="card overflow-hidden">
            @if($cards->isEmpty())
                <x-empty icon="kanban" :title="__('Kart tapılmadı')"/>
            @else
                <div class="overflow-x-auto">
                    <table class="table-g table-stack">
                        <thead><tr>@if($all)<th>{{ __('Şirkət') }}</th>@endif<th>Trade</th><th>{{ __('Addım') }}</th><th>{{ __('İndi görüləcək iş') }}</th><th>{{ __('Kimdə') }}</th><th>{{ __('Növbəti') }}</th><th>{{ __('Vaxt') }}</th><th class="!text-right">{{ __('İşlər') }}</th></tr></thead>
                        <tbody>
                        @foreach($cards->sortBy(fn ($c) => [$c->isFinished() ? 1 : 0, $c->isLate() ? 0 : 1, $c->stage_due_at?->timestamp ?? PHP_INT_MAX]) as $card)
                            @php [$leftText, $leftClass] = $left($card); $key = $card->company->id.'-'.$card->deal_id; @endphp
                            <tr class="cursor-pointer hover:bg-surface-2/60" @click="if (!$event.target.closest('a')) openCard(@js($key))">
                                @if($all)<td data-label="{{ __('Şirkət') }}" class="text-xs">{{ $card->company->name }}</td>@endif
                                <td data-label="Trade"><span class="font-mono font-semibold">{{ $card->deal->code }}</span><div class="text-xs text-muted truncate max-w-64">{{ $card->deal->title }}</div></td>
                                <td data-label="{{ __('Addım') }}"><span class="badge {{ WorkflowStage::BADGE[$card->stage?->color] ?? 'badge-slate' }}">{{ $card->stage?->name }}</span></td>
                                <td data-label="{{ __('İndi görüləcək iş') }}" class="text-sm">@if($card->now_url)<a href="{{ $card->now_url }}" class="text-brand-ink hover:underline">{{ $card->now_title }}</a>@else{{ $card->now_title ?? '—' }}@endif</td>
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
        @php $fmtH = fn ($h) => $h >= 24 ? __(':d gün', ['d' => num($h / 24, 1)]) : __(':h saat', ['h' => num($h, 1)]); $maxH = max(1, max($stageHours ?: [1])); $maxM = max(1, $months->max()); @endphp
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
            <div class="card p-4"><div class="text-xs text-muted">{{ __('Açıq Trade-lər') }}</div><div class="text-2xl font-semibold font-mono mt-1">{{ $openCount }}</div></div>
            <div class="card p-4"><div class="text-xs text-muted">{{ __('Gecikən addımlar') }}</div><div @class(['text-2xl font-semibold font-mono mt-1', 'text-danger' => $lateCount])>{{ $lateCount }}</div>
                <div class="text-[11px] text-muted mt-1">{{ $openCount ? num($lateCount / $openCount * 100, 0).'%' : '—' }} {{ __('açıqların') }}</div></div>
            <div class="card p-4"><div class="text-xs text-muted">{{ __('48 saatda bitməli') }}</div><div class="text-2xl font-semibold font-mono mt-1 text-saffron">{{ $dueSoon }}</div></div>
            <div class="card p-4"><div class="text-xs text-muted">{{ __('Bir Trade orta hesabla') }}</div><div class="text-2xl font-semibold font-mono mt-1">{{ $cycle === null ? '—' : num($cycle, 1) }}</div><div class="text-[11px] text-muted mt-1">{{ __('gün, başlanğıcdan bitənə (6 ay)') }}</div></div>
        </div>
        <div class="grid lg:grid-cols-2 gap-6">
            <section class="card overflow-hidden">
                <header class="px-5 py-4 border-b border-line"><h2 class="text-base font-semibold">{{ __('Addımlarda orta vaxt') }}</h2><p class="text-xs text-muted">{{ __('Son 180 gündə bitmiş addımlar — darboğaz ən uzun xətdir') }}</p></header>
                <div class="p-5 space-y-3">
                    @forelse($columns as $col)
                        @continue($col['final'])
                        @php $h = $stageHours[$col['key']] ?? null; $slaH = $col['sla'] ? $col['sla'] * 24 * 7 / 5 : null; @endphp
                        <div>
                            <div class="flex justify-between text-sm"><span>{{ $col['name'] }}</span><span @class(['font-mono text-xs', 'text-danger' => $h && $slaH && $h > $slaH, 'text-muted' => ! ($h && $slaH && $h > $slaH)])>{{ $h === null ? '—' : $fmtH($h) }}@if($col['sla']) / {{ $col['sla'] }} {{ __('iş günü') }}@endif</span></div>
                            <div class="mt-1 h-2 rounded-full bg-surface-2 overflow-hidden"><div class="h-full rounded-full {{ WorkflowStage::DOT[$col['color']] ?? 'bg-slate-400' }}" style="width: {{ $h === null ? 0 : max(2, $h / $maxH * 100) }}%"></div></div>
                        </div>
                    @empty
                        <p class="text-sm text-muted">—</p>
                    @endforelse
                </div>
            </section>
            <section class="card overflow-hidden">
                <header class="px-5 py-4 border-b border-line"><h2 class="text-base font-semibold">{{ __('Kimdə nə qədər iş var') }}</h2><p class="text-xs text-muted">{{ __('Açıq kartlar və onlardan gecikənlər') }}</p></header>
                <table class="table-g">
                    <thead><tr><th>{{ __('İşçi') }}</th><th class="!text-right">{{ __('Açıq') }}</th><th class="!text-right">{{ __('Gecikən') }}</th></tr></thead>
                    <tbody>
                    @forelse($byPerson as $name => $r)
                        <tr><td>{{ $name }}</td><td class="num">{{ $r['open'] }}</td><td @class(['num', 'text-danger font-semibold' => $r['late']])>{{ $r['late'] }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">—</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </section>
            <section class="card overflow-hidden lg:col-span-2">
                <header class="px-5 py-4 border-b border-line"><h2 class="text-base font-semibold">{{ __('Ayda bitən Trade-lər') }}</h2></header>
                <div class="p-5 grid grid-cols-6 gap-3 items-end h-48">
                    @foreach($months as $m => $n)
                        <div class="flex flex-col items-center justify-end h-full gap-1">
                            <span class="text-xs font-mono">{{ $n }}</span>
                            <div class="w-full max-w-14 rounded-t-md bg-brand" style="height: {{ max(2, $n / $maxM * 100) }}%"></div>
                            <span class="text-[11px] text-muted">{{ az_month((int) substr($m, 5, 2)) }}</span>
                        </div>
                    @endforeach
                </div>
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
