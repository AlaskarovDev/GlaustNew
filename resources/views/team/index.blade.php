<x-layouts.app :title="__('Komanda göstəriciləri')" wide>
    @php
        $loc = app()->getLocale();
        $t = $r['team'];
        $m = $r['member'];
        $period = azdate($r['from']).' — '.azdate($r['to']);
        $scope = $m ? $m['user']->name : __('Bütün komanda');
        $keep = fn (array $extra = []) => array_filter(array_merge(['user' => $userId], $extra), fn ($v) => $v !== null && $v !== '');
        $hm = function (int $min) { $h = intdiv($min, 60); return $h ? $h.' '.__('saat').($min % 60 ? ' '.($min % 60).' '.__('dəq') : '') : $min.' '.__('dəq'); };
        $trend = $t['previous_actions'] ? round(($t['actions'] - $t['previous_actions']) / $t['previous_actions'] * 100) : null;
        $onTime = $t['tasks_done'] ? round($t['tasks_on_time'] / $t['tasks_done'] * 100) : null;
        $maxScore = max(1, ...array_map(fn ($x) => $x['score'], $r['members'] ?: [['score' => 0]]));
        $dayLabels = array_map(fn ($d) => \Carbon\Carbon::parse($d)->locale($loc)->isoFormat(count($r['days']) > 45 ? 'D MMM' : 'D MMM, dd'), $r['days']);
        $palette = ['#0f9d8a', '#6366f1', '#e9a23b', '#e5484d', '#0ea5e9', '#8b5cf6', '#84cc16', '#64748b'];

        // daily activity: the member alone, or the five most active and «the rest»
        if ($m) {
            $series = [['name' => __('Əməliyyatlar'), 'data' => array_values($m['daily'])]];
        } else {
            $top = array_slice(array_filter($r['members'], fn ($x) => $x['actions'] > 0), 0, 5);
            $series = array_map(fn ($x) => ['name' => $x['user']->name, 'data' => array_values($x['daily'])], $top);
            $rest = array_slice(array_filter($r['members'], fn ($x) => $x['actions'] > 0), 5);
            if ($rest) {
                $series[] = ['name' => __('Digərləri'), 'data' => array_values(array_map(fn (...$v) => array_sum($v), ...array_map(fn ($x) => array_values($x['daily']), $rest)))];
            }
        }
        $timeline = ['type' => 'area', 'height' => 300, 'series' => $series ?: [['name' => __('Əməliyyatlar'), 'data' => array_fill(0, count($r['days']), 0)]],
            'categories' => $dayLabels, 'stacked' => ! $m, 'colors' => $palette, 'xaxis' => ['tickAmount' => min(12, count($r['days'])), 'labels' => ['rotate' => 0, 'hideOverlappingLabels' => true]]];
        $areas = ['type' => 'donut', 'height' => 300, 'series' => array_values($r['areas']), 'labels' => array_keys($r['areas']), 'legend' => false, 'totalLabel' => __('Əməliyyat'), 'colors' => $palette];
        $weekdays = [1 => __('B.e.'), 2 => __('Ç.a.'), 3 => __('Ç.'), 4 => __('C.a.'), 5 => __('C.'), 6 => __('Ş.'), 7 => __('B.')];
        $heat = ['type' => 'heatmap', 'height' => 280, 'colors' => ['#0f9d8a'], 'legend' => false,
            'series' => array_reverse(array_map(fn ($d) => ['name' => $weekdays[$d], 'data' => array_map(fn ($h) => ['x' => str_pad((string) $h, 2, '0', STR_PAD_LEFT), 'y' => $r['heat'][$d][$h]], range(0, 23))], range(1, 7)))];
        $busiest = collect($r['heat'])->flatMap(fn ($hours, $d) => collect($hours)->map(fn ($n, $h) => ['d' => $d, 'h' => $h, 'n' => $n]))->sortByDesc('n')->first();
        $action = ['created' => [__('Yaratdı'), 'teal', 'plus'], 'updated' => [__('Dəyişdi'), 'blue', 'pencil'], 'deleted' => [__('Sildi'), 'rose', 'trash'], 'restored' => [__('Bərpa etdi'), 'amber', 'refresh']];
        $maxProject = max(1, ...array_map(fn ($p) => $p['n'], $r['projects'] ?: [['n' => 0]]));
    @endphp

    <x-page-header :title="__('Komanda göstəriciləri')" :subtitle="$scope.' · '.$period"/>

    {{-- the filters: one member or all; the last 2 / 5 / 7 / 30 days or the dates chosen --}}
    <form method="GET" action="{{ route('team.index') }}" class="card p-4 mb-5 sticky top-2 z-20 backdrop-blur supports-[backdrop-filter]:bg-surface/85"
          x-data="{ custom: {{ $days ? 'false' : 'true' }} }">
        <div class="flex flex-wrap items-end gap-3">
            <label class="min-w-56 flex-1 sm:flex-none"><span class="field-label">{{ __('Komanda üzvü') }}</span>
                <select name="user" class="input" @change="$el.form.requestSubmit()">
                    <option value="">{{ __('Bütün komanda') }}</option>
                    @foreach($members as $u)<option value="{{ $u->id }}" @selected($userId === $u->id)>{{ $u->name }}{{ $u->is_active ? '' : ' ('.__('deaktiv').')' }}</option>@endforeach
                </select></label>
            <div>
                <span class="field-label">{{ __('Dövr') }}</span>
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Dövr') }}">
                    @foreach(\App\Http\Controllers\TeamController::PRESETS as $n)
                        <a href="{{ route('team.index', $keep(['days' => $n])) }}" @class(['btn btn-sm team-chip', 'btn-primary' => $days === $n, 'btn-secondary' => $days !== $n]) aria-current="{{ $days === $n ? 'true' : 'false' }}">
                            {{ $n === 30 ? __('1 ay') : __('Son :n gün', ['n' => $n]) }}</a>
                    @endforeach
                    <button type="button" @class(['btn btn-sm team-chip']) :class="custom ? 'btn-primary' : 'btn-secondary'" @click="custom = !custom" :aria-expanded="custom">
                        <x-icon name="calendar" class="size-4"/> {{ __('Tarixi seç') }}</button>
                </div>
            </div>
            <div class="flex flex-wrap items-end gap-2" x-show="custom" x-transition.opacity x-cloak>
                <label><span class="field-label">{{ __('Başlanğıc') }}</span><input type="date" name="from" value="{{ $days ? '' : $r['from'] }}" max="{{ today()->toDateString() }}" class="input" :disabled="!custom"></label>
                <label><span class="field-label">{{ __('Son') }}</span><input type="date" name="to" value="{{ $days ? '' : $r['to'] }}" max="{{ today()->toDateString() }}" class="input" :disabled="!custom"></label>
                <button class="btn btn-primary"><x-icon name="filter" class="size-4"/> {{ __('Göstər') }}</button>
            </div>
            @if($days)<input type="hidden" name="days" value="{{ $days }}" :disabled="custom">@endif
            @if($userId)<a href="{{ route('team.index', array_filter(['days' => $days, 'from' => $days ? null : $r['from'], 'to' => $days ? null : $r['to']])) }}" class="btn btn-sm btn-ghost text-danger ml-auto">{{ __('Bütün komandaya qayıt') }}</a>@endif
        </div>
    </form>

    {{-- the result first --}}
    <section class="team-hero relative overflow-hidden rounded-3xl text-white p-6 sm:p-8 mb-5 shadow-lg">
        <div class="team-orb team-orb-a" aria-hidden="true"></div>
        <div class="team-orb team-orb-b" aria-hidden="true"></div>
        <div class="relative flex flex-col lg:flex-row lg:items-center gap-6">
            <div class="flex items-center gap-4 flex-1 min-w-0">
                @if($m)
                    <x-avatar :user="$m['user']" size="xl" class="ring-4 ring-white/25 shadow-lg"/>
                    <div class="min-w-0">
                        <div class="text-[12px] uppercase tracking-[.18em] text-white/70">{{ $m['role'] ?? __('Komanda üzvü') }}</div>
                        <div class="text-2xl sm:text-3xl font-semibold truncate">{{ $m['user']->name }}</div>
                        <div class="mt-1 text-[13px] text-white/75">{{ __('Son fəallıq') }}: {{ $m['last_seen'] ? \Carbon\Carbon::parse($m['last_seen'])->locale($loc)->diffForHumans() : '—' }}</div>
                    </div>
                @else
                    <div class="size-16 rounded-2xl bg-white/15 grid place-items-center shrink-0"><x-icon name="users" class="size-8"/></div>
                    <div class="min-w-0">
                        <div class="text-[12px] uppercase tracking-[.18em] text-white/70">{{ __('Komandanın fəallığı') }}</div>
                        <div class="font-mono font-semibold tracking-tight tabular-nums text-4xl sm:text-5xl leading-none mt-1">
                            <span x-data x-countup.int="{{ $t['actions'] }}">{{ $t['actions'] }}</span></div>
                        <div class="mt-2 text-[13px] text-white/75">{{ __('əməliyyat') }} · {{ $period }}</div>
                    </div>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2 text-[13px]">
                @if($trend !== null)
                    <span @class(['inline-flex items-center gap-1 rounded-full px-3 py-1.5 font-medium', 'bg-emerald-400/20 text-emerald-100' => $trend >= 0, 'bg-rose-400/25 text-rose-100' => $trend < 0])>
                        <x-icon :name="$trend >= 0 ? 'trending-up' : 'trending-down'" class="size-4"/> {{ $trend >= 0 ? '+' : '' }}{{ $trend }}%</span>
                    <span class="text-white/70">{{ __('əvvəlki eyni dövrə görə') }} ({{ $t['previous_actions'] }})</span>
                @else
                    <span class="text-white/70">{{ __('əvvəlki dövrdə müqayisə üçün məlumat yoxdur') }}</span>
                @endif
            </div>
            @if($m)
                @php $ring = $maxScore ? min(100, $m['score'] / max(1, $maxScore) * 100) : 0; @endphp
                <div class="relative size-28 rounded-full grid place-items-center shrink-0 team-ring" style="--p: {{ round($ring) }}">
                    <div class="absolute inset-[9px] rounded-full bg-[#0d4f4c]"></div>
                    <div class="relative text-center leading-tight"><div class="font-mono text-2xl font-semibold"><span x-data x-countup.int="{{ $m['score'] }}">{{ $m['score'] }}</span></div><div class="text-[10px] uppercase tracking-wider text-white/60">{{ __('fəallıq indeksi') }}</div></div>
                </div>
            @endif
        </div>
        <div class="relative mt-6 grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4 border-t border-white/15 pt-4">
            @foreach($m ? [
                [__('Əməliyyat'), $m['actions']], [__('Aktiv gün'), $m['active_days'].' / '.count($r['days'])], [__('Layihə'), count($m['projects'])], [__('Sistemdə'), $hm($m['online_min'])],
            ] : [
                [__('Aktiv üzv'), $t['active_members'].' / '.count($r['members'])], [__('Tamamlanan tapşırıq'), $t['tasks_done']], [__('Yeni sifariş'), $t['orders']], [__('Layihə'), $t['projects']],
            ] as [$label, $value])
                <div class="min-w-0"><div class="text-[11px] text-white/60">{{ $label }}</div><div class="font-mono text-lg font-semibold tabular-nums truncate">{{ $value }}</div></div>
            @endforeach
        </div>
    </section>

    {{-- the figures --}}
    @php $src = $m ?? $t; @endphp
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 mb-5 stagger">
        @foreach([
            ['activity', 'zap', __('Əməliyyatlar'), $src['actions'], $m ? __(':c yaratdı · :u dəyişdi', ['c' => $m['created'], 'u' => $m['updated']]) : __('bütün bölmələrdə'), 'teal'],
            ['tasks', 'check-circle', __('Tamamlanan tapşırıq'), $src['tasks_done'], $onTime !== null || $m ? __('vaxtında: :p%', ['p' => $m ? ($m['tasks_done'] ? round($m['tasks_on_time'] / $m['tasks_done'] * 100) : 0) : $onTime]) : __('bu dövrdə yoxdur'), 'emerald'],
            ['orders', 'package', __('Yeni sifariş'), $src['orders'], __('yaradılıb'), 'indigo'],
            ['steps', 'list-checks', __('İş addımı'), $src['steps_done'] + $src['moves'], __(':s addım · :m keçid', ['s' => $src['steps_done'], 'm' => $src['moves']]), 'amber'],
            ['time', 'timer', __('Sistemdə vaxt'), null, $src['logged_min'] ? __('tapşırıqlara yazılıb: :t', ['t' => $hm($src['logged_min'])]) : __('sessiyaların cəmi'), 'sky'],
            ['late', 'alert', __('Gecikən tapşırıq'), $src['tasks_overdue'], __(':n açıq tapşırıqdan', ['n' => $src['tasks_open']]), $src['tasks_overdue'] ? 'red' : 'slate'],
        ] as $i => [$key, $icon, $label, $value, $hint, $tone])
            <div class="card card-hover p-4 team-tile team-tone-{{ $tone }}" style="--i: {{ $i }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted">{{ $label }}</span>
                    <span class="team-tile-icon"><x-icon :name="$icon" class="size-4"/></span>
                </div>
                <div class="mt-2 font-mono text-2xl font-semibold tabular-nums">
                    @if($value === null){{ $hm($src['online_min']) }}@else<span x-data x-countup.int="{{ $value }}">{{ $value }}</span>@endif
                </div>
                <div class="mt-1 text-[11px] text-faint truncate" title="{{ $hint }}">{{ $hint }}</div>
            </div>
        @endforeach
    </div>

    {{-- when and where --}}
    <div class="grid xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] gap-5 mb-5">
        <section class="card p-5">
            <div class="flex items-center justify-between gap-3 mb-2">
                <h2 class="font-semibold">{{ __('Gündəlik fəallıq') }}</h2>
                <span class="text-xs text-muted">{{ $m ? __('əməliyyat sayı') : __('ən fəal 5 üzv') }}</span>
            </div>
            <div x-chart="{{ json_encode($timeline) }}" class="min-h-[300px]"></div>
        </section>
        <section class="card p-5">
            <h2 class="font-semibold mb-2">{{ __('Bölmələr üzrə') }}</h2>
            @if($r['areas'])
                <div x-chart="{{ json_encode($areas) }}" class="min-h-[300px]"></div>
                <ul class="mt-2 space-y-1.5 text-sm">
                    @foreach(array_slice($r['areas'], 0, 6, true) as $name => $n)
                        <li class="flex items-center gap-2"><span class="size-2.5 rounded-full shrink-0" style="background: {{ $palette[$loop->index % count($palette)] }}"></span><span class="truncate flex-1">{{ $name }}</span><span class="font-mono tabular-nums text-muted">{{ $n }}</span></li>
                    @endforeach
                </ul>
            @else
                <x-empty icon="pie" :title="__('Bu dövrdə əməliyyat yoxdur')"/>
            @endif
        </section>
    </div>

    <section class="card p-5 mb-5">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-2">
            <h2 class="font-semibold">{{ __('Ən fəal saatlar') }}</h2>
            @if($busiest && $busiest['n'])<span class="badge badge-teal">{{ __('Pik: :d, :h:00–:h2:00', ['d' => $weekdays[$busiest['d']], 'h' => str_pad((string) $busiest['h'], 2, '0', STR_PAD_LEFT), 'h2' => str_pad((string) (($busiest['h'] + 1) % 24), 2, '0', STR_PAD_LEFT)]) }}</span>@endif
        </div>
        <div x-chart="{{ json_encode($heat) }}" class="min-h-[280px]"></div>
    </section>

    @unless($m)
        {{-- the members, the most active first --}}
        <section class="mb-5">
            <div class="flex items-center justify-between gap-3 mb-3">
                <h2 class="font-semibold">{{ __('Komanda üzvləri') }}</h2>
                <span class="text-xs text-muted" title="{{ __('Fəallıq indeksi = əməliyyat + 5 × tapşırıq + 4 × addım + 2 × keçid + 10 × sifariş') }}">{{ __('fəallıq indeksinə görə') }} <x-icon name="info" class="size-3.5 inline"/></span>
            </div>
            @if($r['members'])
                <div class="grid md:grid-cols-2 2xl:grid-cols-3 gap-4 stagger">
                    @foreach($r['members'] as $i => $x)
                        @php
                            $spark = ['type' => 'area', 'height' => 54, 'sparkline' => true, 'series' => [['name' => __('Əməliyyatlar'), 'data' => array_values($x['daily'])]], 'colors' => [$palette[$i % count($palette)]]];
                            $pct = round($x['score'] / $maxScore * 100);
                        @endphp
                        <a href="{{ route('team.index', array_filter(['user' => $x['id'], 'days' => $days, 'from' => $days ? null : $r['from'], 'to' => $days ? null : $r['to']])) }}"
                           class="card card-hover p-5 group team-member" style="--i: {{ $i }}">
                            <div class="flex items-start gap-3">
                                <div class="relative shrink-0">
                                    <x-avatar :user="$x['user']" size="lg"/>
                                    @if($i < 3 && $x['score'] > 0)<span class="team-medal team-medal-{{ $i + 1 }}" aria-label="{{ __(':n-ci yer', ['n' => $i + 1]) }}">{{ $i + 1 }}</span>@endif
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="font-semibold truncate group-hover:text-brand-ink">{{ $x['user']->name }}</div>
                                    <div class="text-xs text-muted truncate">{{ $x['role'] ?? '—' }} · {{ $x['last_seen'] ? \Carbon\Carbon::parse($x['last_seen'])->locale($loc)->diffForHumans() : __('hələ daxil olmayıb') }}</div>
                                </div>
                                <div class="text-right shrink-0"><div class="font-mono text-xl font-semibold tabular-nums">{{ $x['score'] }}</div><div class="text-[10px] uppercase tracking-wider text-faint">{{ __('indeks') }}</div></div>
                            </div>
                            <div class="mt-3 h-2 rounded-full bg-surface-2 overflow-hidden" x-data="{ w: 0 }" x-init="requestAnimationFrame(() => w = {{ $pct }})">
                                <div class="h-full rounded-full team-bar" :style="`width: ${w}%`" style="background: {{ $palette[$i % count($palette)] }}"></div>
                            </div>
                            <div x-chart="{{ json_encode($spark) }}" class="mt-2 -mx-1 h-[54px]"></div>
                            <div class="mt-2 grid grid-cols-4 gap-2 text-center">
                                @foreach([[__('Əməliyyat'), $x['actions']], [__('Tapşırıq'), $x['tasks_done']], [__('Sifariş'), $x['orders']], [__('Addım'), $x['steps_done'] + $x['moves']]] as [$l, $v])
                                    <div class="rounded-xl bg-surface-2/70 py-2"><div class="font-mono font-semibold tabular-nums">{{ $v }}</div><div class="text-[10px] text-muted">{{ $l }}</div></div>
                                @endforeach
                            </div>
                            @if($x['projects'])
                                <div class="mt-3 flex flex-wrap gap-1.5">
                                    @foreach(array_slice($x['projects'], 0, 3) as $p)
                                        @if($p['project'])<span class="badge badge-slate max-w-full truncate" title="{{ $p['project']->name }}"><x-icon name="folder" class="size-3"/> {{ $p['project']->name }} · {{ $p['n'] }}</span>@endif
                                    @endforeach
                                    @if(count($x['projects']) > 3)<span class="badge badge-slate">+{{ count($x['projects']) - 3 }}</span>@endif
                                </div>
                            @endif
                            <div class="mt-3 flex items-center justify-between text-[11px] text-faint">
                                <span>{{ __('Aktiv gün') }}: {{ $x['active_days'] }} / {{ count($r['days']) }}</span>
                                <span>{{ __('Sistemdə') }}: {{ $hm($x['online_min']) }}</span>
                                @if($x['tasks_overdue'])<span class="text-danger">{{ __('Gecikən: :n', ['n' => $x['tasks_overdue']]) }}</span>@endif
                            </div>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="card"><x-empty icon="users" :title="__('Komanda üzvü yoxdur')"/></div>
            @endif
        </section>
    @endunless

    <div class="grid xl:grid-cols-2 gap-5 mb-5">
        {{-- the projects worked on --}}
        <section class="card p-5">
            <h2 class="font-semibold mb-3">{{ $m ? __('İşlədiyi layihələr') : __('Layihələr üzrə iş') }}</h2>
            @if($r['projects'])
                <ul class="space-y-3">
                    @foreach(array_slice($r['projects'], 0, 10) as $p)
                        <li x-data="{ w: 0 }" x-init="requestAnimationFrame(() => w = {{ round($p['n'] / $maxProject * 100) }})">
                            <div class="flex items-center gap-3">
                                <a href="{{ route('projects.show', $p['project']) }}" class="min-w-0 flex-1 truncate font-medium hover:text-brand-ink">{{ $p['project']->name }} <span class="text-xs font-mono text-faint">{{ $p['project']->code }}</span></a>
                                <div class="flex -space-x-2 shrink-0">
                                    @foreach(array_slice($p['users'], 0, 4) as $pu)<x-avatar :user="$pu['user']" size="xs" class="ring-2 ring-surface"/>@endforeach
                                </div>
                                <span class="font-mono text-sm tabular-nums w-10 text-right">{{ $p['n'] }}</span>
                            </div>
                            <div class="mt-1.5 h-1.5 rounded-full bg-surface-2 overflow-hidden"><div class="h-full rounded-full bg-brand team-bar" :style="`width: ${w}%`"></div></div>
                        </li>
                    @endforeach
                </ul>
            @else
                <x-empty icon="folder" :title="__('Bu dövrdə layihə üzrə iş yoxdur')"/>
            @endif
        </section>

        {{-- what was done, as it happened --}}
        <section class="card p-5">
            <h2 class="font-semibold mb-3">{{ __('Son fəaliyyət') }}</h2>
            @if($r['feed'])
                <ol class="relative space-y-3 max-h-[520px] overflow-y-auto pr-1 team-feed">
                    @foreach($r['feed'] as $f)
                        @php [$aLabel, $aTone, $aIcon] = $action[$f['action']] ?? [$f['action'], 'slate', 'circle']; @endphp
                        <li class="flex gap-3 team-feed-item" style="--i: {{ min($loop->index, 12) }}">
                            <x-avatar :user="$f['user']" size="sm" class="mt-0.5"/>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm"><span class="font-medium">{{ $f['user']?->name ?? '—' }}</span>
                                    <span class="badge badge-{{ $aTone }} ml-1"><x-icon :name="$aIcon" class="size-3"/> {{ $aLabel }}</span></div>
                                <div class="text-sm text-ink-2 truncate">
                                    @if($f['url'])<a href="{{ $f['url'] }}" class="hover:text-brand-ink hover:underline">{{ $f['label'] }}</a>@else{{ $f['label'] }}@endif
                                </div>
                                <div class="text-[11px] text-faint">{{ $f['area'] }}@if($f['project']) · {{ $f['project']->name }}@endif · <time datetime="{{ $f['at']->toIso8601String() }}" title="{{ $f['at']->format('d.m.Y H:i') }}">{{ $f['at']->locale($loc)->diffForHumans() }}</time></div>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @else
                <x-empty icon="history" :title="__('Bu dövrdə əməliyyat yoxdur')"/>
            @endif
        </section>
    </div>

    @if($m)
        <div class="grid xl:grid-cols-2 gap-5 mb-5">
            <section class="card p-5">
                <h2 class="font-semibold mb-3">{{ __('Tamamlanan tapşırıqlar') }}</h2>
                @forelse($r['tasks'] as $task)
                    <div class="flex items-center gap-3 py-2 border-b border-line last:border-0">
                        <x-icon name="check-circle" class="size-4 text-success shrink-0"/>
                        <span class="flex-1 min-w-0 truncate text-sm">{{ $task->title }}</span>
                        @if($task->due_date && $task->completed_at->toDateString() > $task->due_date->toDateString())<span class="badge badge-rose">{{ __('gecikmə ilə') }}</span>@endif
                        <span class="text-xs text-muted shrink-0">{{ $task->completed_at->format('d.m H:i') }}</span>
                    </div>
                @empty
                    <x-empty icon="list-checks" :title="__('Bu dövrdə tamamlanan tapşırıq yoxdur')"/>
                @endforelse
            </section>
            <section class="card p-5">
                <h2 class="font-semibold mb-3">{{ __('Yaratdığı sifarişlər') }}</h2>
                @forelse($r['orders'] as $o)
                    <a href="{{ route('deals.show', $o) }}" class="flex items-center gap-3 py-2 border-b border-line last:border-0 hover:text-brand-ink">
                        <x-icon name="package" class="size-4 text-muted shrink-0"/>
                        <span class="font-mono text-xs text-muted shrink-0">{{ $o->code }}</span>
                        <span class="flex-1 min-w-0 truncate text-sm">{{ $o->title }}</span>
                        <span class="text-xs text-muted shrink-0">{{ $o->created_at->format('d.m H:i') }}</span>
                    </a>
                @empty
                    <x-empty icon="package" :title="__('Bu dövrdə yaratdığı sifariş yoxdur')"/>
                @endforelse
            </section>
        </div>
    @endif
</x-layouts.app>
