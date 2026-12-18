<x-layouts.app :title="__('Komanda göstəriciləri')" wide>
    @php
        $loc = app()->getLocale();
        $t = $r['team'];
        $m = $r['member'];
        $multi = $chosen->count() > 1;
        $hereId = tenant()->id;
        $period = azdate($r['from']).' — '.azdate($r['to']);
        $scope = ($m ? $m['user']->name : __('Bütün komanda')).' · '.($multi ? __('Bütün şirkətlər') : $chosen->first()->name);
        $keep = fn (array $extra = []) => array_filter(array_merge(['user' => $userId, 'company' => $company], $extra), fn ($v) => $v !== null && $v !== '');
        $range = $days ? ['days' => $days] : ['from' => $r['from'], 'to' => $r['to']];
        $hm = function (int $min) { $h = intdiv($min, 60); return $h ? $h.' '.__('saat').($min % 60 ? ' '.($min % 60).' '.__('dəq') : '') : $min.' '.__('dəq'); };
        $trend = $t['previous_actions'] ? round(($t['actions'] - $t['previous_actions']) / $t['previous_actions'] * 100) : null;
        $maxScore = max(1, ...array_map(fn ($x) => $x['score'], $r['members'] ?: [['score' => 0]]));
        $dayLabels = array_map(fn ($d) => \Carbon\Carbon::parse($d)->locale($loc)->isoFormat(count($r['days']) > 45 ? 'D MMM' : 'D MMM, dd'), $r['days']);
        $palette = ['#0f9d8a', '#6366f1', '#e9a23b', '#e5484d', '#0ea5e9', '#8b5cf6', '#84cc16', '#64748b'];

        // every area keeps its colour and icon on the whole page
        $areaStyle = [
            'Sifarişlər' => ['#0f9d8a', 'package'], 'Fakturalar və sənədlər' => ['#6366f1', 'receipt'], 'Bank və ödənişlər' => ['#e9a23b', 'bank'],
            'Xərclər' => ['#e5484d', 'wallet'], 'CRM' => ['#0ea5e9', 'users'], 'Müqavilələr' => ['#8b5cf6', 'signature'], 'Logistika' => ['#65a30d', 'truck'],
            'Layihələr' => ['#14b8a6', 'folder'], 'Tapşırıqlar' => ['#ec4899', 'list-checks'], 'Anbar və satınalma' => ['#b45309', 'layers'],
            'Mühasibat' => ['#475569', 'scale'], 'Tənzimləmələr' => ['#94a3b8', 'settings'], 'Digər' => ['#a8a29e', 'circle'],
        ];
        $areaStyle = collect($areaStyle)->mapWithKeys(fn ($v, $k) => [__($k) => $v])->all();
        $color = fn (string $area) => $areaStyle[$area][0] ?? '#a8a29e';
        $aicon = fn (string $area) => $areaStyle[$area][1] ?? 'circle';
        $areaNames = array_keys($r['areas']);

        // daily activity: the member alone (by area), or the five most active and «the rest»
        $active = array_values(array_filter($r['members'], fn ($x) => $x['actions'] > 0));
        if ($m) {
            $series = array_map(fn ($a) => ['name' => $a, 'data' => array_values($r['areas_daily'][$a])], array_slice($areaNames, 0, 6));
            $seriesColors = array_map($color, array_slice($areaNames, 0, 6));
        } else {
            $series = array_map(fn ($x) => ['name' => $x['user']->name, 'data' => array_values($x['daily'])], array_slice($active, 0, 5));
            if (count($active) > 5) {
                $series[] = ['name' => __('Digərləri'), 'data' => array_values(array_map(fn (...$v) => array_sum($v), ...array_map(fn ($x) => array_values($x['daily']), array_slice($active, 5))))];
            }
            $seriesColors = $palette;
        }
        $timeline = ['type' => 'area', 'height' => 300, 'series' => $series ?: [['name' => __('Əməliyyatlar'), 'data' => array_fill(0, count($r['days']), 0)]],
            'categories' => $dayLabels, 'stacked' => true, 'colors' => $seriesColors, 'xaxis' => ['tickAmount' => min(12, count($r['days'])), 'labels' => ['rotate' => 0, 'hideOverlappingLabels' => true]]];
        $areasChart = ['type' => 'donut', 'height' => 280, 'series' => array_values($r['areas']), 'labels' => $areaNames, 'legend' => false, 'totalLabel' => __('Əməliyyat'), 'colors' => array_map($color, $areaNames)];
        $weekdays = [1 => __('B.e.'), 2 => __('Ç.a.'), 3 => __('Ç.'), 4 => __('C.a.'), 5 => __('C.'), 6 => __('Ş.'), 7 => __('B.')];
        $heat = ['type' => 'heatmap', 'height' => 260, 'colors' => ['#0f9d8a'], 'legend' => false,
            'series' => array_reverse(array_map(fn ($d) => ['name' => $weekdays[$d], 'data' => array_map(fn ($h) => ['x' => str_pad((string) $h, 2, '0', STR_PAD_LEFT), 'y' => $r['heat'][$d][$h]], range(0, 23))], range(1, 7)))];
        $busiest = collect($r['heat'])->flatMap(fn ($hours, $d) => collect($hours)->map(fn ($n, $h) => ['d' => $d, 'h' => $h, 'n' => $n]))->sortByDesc('n')->first();
        $action = ['created' => [__('Yaratdı'), 'teal', 'plus'], 'updated' => [__('Dəyişdi'), 'blue', 'pencil'], 'deleted' => [__('Sildi'), 'rose', 'trash'], 'restored' => [__('Bərpa etdi'), 'amber', 'refresh']];
        $maxProject = max(1, ...array_map(fn ($p) => $p['n'], $r['projects'] ?: [['n' => 0]]));
        $src = $m ?? $t;
        $byArea = $m ? $m['by_area'] : $r['areas'];

        // the tiles: what the team really did — the busiest areas first; tasks, orders, steps only when there are any
        $tiles = [['zap', __('Əməliyyatlar'), $src['actions'], $trend !== null && ! $m ? ($trend >= 0 ? '+' : '').$trend.'% '.__('əvvəlki dövrə görə') : __('bütün bölmələrdə'), '#0f9d8a', null]];
        foreach (array_slice($byArea, 0, 4, true) as $a => $n) {
            $tiles[] = [$aicon($a), $a, $n, __(':p% işin', ['p' => round($n / max(1, $src['actions']) * 100)]), $color($a), $r['areas_daily'][$a] ?? null];
        }
        if ($src['orders']) { $tiles[] = ['package', __('Yeni sifariş'), $src['orders'], __('yaradılıb'), '#0f766e', null]; }
        if ($src['tasks_done']) { $tiles[] = ['check-circle', __('Tamamlanan tapşırıq'), $src['tasks_done'], __('vaxtında: :p%', ['p' => round($src['tasks_on_time'] / $src['tasks_done'] * 100)]), '#16a34a', null]; }
        if ($src['steps_done'] + $src['moves']) { $tiles[] = ['list-checks', __('İş addımı'), $src['steps_done'] + $src['moves'], __(':s addım · :m keçid', ['s' => $src['steps_done'], 'm' => $src['moves']]), '#d97706', null]; }
        if ($src['tasks_overdue']) { $tiles[] = ['alert', __('Gecikən tapşırıq'), $src['tasks_overdue'], __(':n açıq tapşırıqdan', ['n' => $src['tasks_open']]), '#e5484d', null]; }
        $tiles[] = ['timer', __('Sistemdə vaxt'), null, $src['logged_min'] ? __('tapşırıqlara yazılıb: :t', ['t' => $hm($src['logged_min'])]) : __(':n giriş', ['n' => $src['sessions']]), '#0ea5e9', null];

        // who did what: members × areas
        $matrixAreas = array_slice($areaNames, 0, 8);
        $matrixMax = max(1, ...array_map(fn ($x) => max([0, ...array_values($x['by_area'])]), $r['members'] ?: [['by_area' => []]]));
        $star = $active[0] ?? null;
        $podium = array_slice($active, 0, 3);
    @endphp

    <x-page-header :title="__('Komanda göstəriciləri')" :subtitle="$scope.' · '.$period"/>

    {{-- the filters: the company (or all), one member or all; the last 2 / 5 / 7 / 30 days or the dates chosen --}}
    <form method="GET" action="{{ route('team.index') }}" class="card p-4 mb-5 sticky top-2 z-20 backdrop-blur supports-[backdrop-filter]:bg-surface/85"
          x-data="{ custom: {{ $days ? 'false' : 'true' }} }">
        <div class="flex flex-wrap items-end gap-3">
            @if($companies->count() > 1)
                <label class="min-w-52 flex-1 sm:flex-none"><span class="field-label">{{ __('Şirkət') }}</span>
                    <select name="company" class="input" @change="$el.form.requestSubmit()">
                        @foreach($companies as $c)<option value="{{ $c->id === $hereId ? '' : $c->id }}" @selected(! $multi && $chosen->first()->id === $c->id)>{{ $c->name }}</option>@endforeach
                        <option value="all" @selected($multi)>{{ __('Bütün şirkətlər') }} ({{ $companies->count() }})</option>
                    </select></label>
            @endif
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
                    <button type="button" class="btn btn-sm team-chip" :class="custom ? 'btn-primary' : 'btn-secondary'" @click="custom = !custom" :aria-expanded="custom">
                        <x-icon name="calendar" class="size-4"/> {{ __('Tarixi seç') }}</button>
                </div>
            </div>
            <div class="flex flex-wrap items-end gap-2" x-show="custom" x-transition.opacity x-cloak>
                <label><span class="field-label">{{ __('Başlanğıc') }}</span><input type="date" name="from" value="{{ $days ? '' : $r['from'] }}" max="{{ today()->toDateString() }}" class="input" :disabled="!custom"></label>
                <label><span class="field-label">{{ __('Son') }}</span><input type="date" name="to" value="{{ $days ? '' : $r['to'] }}" max="{{ today()->toDateString() }}" class="input" :disabled="!custom"></label>
                <button class="btn btn-primary"><x-icon name="filter" class="size-4"/> {{ __('Göstər') }}</button>
            </div>
            @if($days)<input type="hidden" name="days" value="{{ $days }}" :disabled="custom">@endif
            @if($userId)<a href="{{ route('team.index', array_filter(['company' => $company] + $range)) }}" class="btn btn-sm btn-ghost text-danger ml-auto">{{ __('Bütün komandaya qayıt') }}</a>@endif
        </div>
    </form>

    {{-- the result first --}}
    <section class="team-hero relative overflow-hidden rounded-3xl text-white p-6 sm:p-8 mb-5 shadow-lg">
        <div class="team-orb team-orb-a" aria-hidden="true"></div>
        <div class="team-orb team-orb-b" aria-hidden="true"></div>
        <div class="team-grid-glow" aria-hidden="true"></div>
        <div class="relative grid lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] gap-8 items-center">
            <div class="min-w-0">
                @if($m)
                    <div class="flex items-center gap-4">
                        <div class="relative shrink-0">
                            <x-avatar :user="$m['user']" size="xl" class="ring-4 ring-white/25 shadow-lg"/>
                            @if($m['online'])<span class="team-online team-online-lg" title="{{ __('İndi onlayn') }}"></span>@endif
                        </div>
                        <div class="min-w-0">
                            <div class="text-[12px] uppercase tracking-[.18em] text-white/70">{{ $m['role'] ?? __('Komanda üzvü') }}</div>
                            <div class="text-2xl sm:text-3xl font-semibold truncate">{{ $m['user']->name }}</div>
                            <div class="mt-1 text-[13px] text-white/75">{{ $m['online'] ? __('İndi onlayn') : __('Son fəallıq').': '.($m['last_seen'] ? \Carbon\Carbon::parse($m['last_seen'])->locale($loc)->diffForHumans() : '—') }}</div>
                        </div>
                    </div>
                @else
                    <div class="text-[12px] uppercase tracking-[.18em] text-white/70">{{ __('Komandanın fəallığı') }}</div>
                    <div class="font-mono font-semibold tracking-tight tabular-nums text-5xl sm:text-6xl leading-none mt-2">
                        <span x-data x-countup.int="{{ $t['actions'] }}">{{ $t['actions'] }}</span></div>
                    <div class="mt-2 text-[13px] text-white/75">{{ __('əməliyyat') }} · {{ $period }}</div>
                @endif
                <div class="mt-4 flex flex-wrap items-center gap-2 text-[13px]">
                    @if($trend !== null && ! $m)
                        <span @class(['inline-flex items-center gap-1 rounded-full px-3 py-1.5 font-medium', 'bg-emerald-400/20 text-emerald-100' => $trend >= 0, 'bg-rose-400/25 text-rose-100' => $trend < 0])>
                            <x-icon :name="$trend >= 0 ? 'trending-up' : 'trending-down'" class="size-4"/> {{ $trend >= 0 ? '+' : '' }}{{ $trend }}%</span>
                        <span class="text-white/70">{{ __('əvvəlki eyni dövrə görə') }} ({{ $t['previous_actions'] }})</span>
                    @endif
                    @foreach(array_slice($byArea, 0, $m ? 4 : 3, true) as $a => $n)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/12 px-3 py-1.5"><span class="size-2 rounded-full" style="background: {{ $color($a) }}"></span>{{ $a }} · {{ $n }}</span>
                    @endforeach
                </div>
            </div>

            @if($m)
                {{-- the member's score against the most active one --}}
                <div class="flex items-center gap-6 justify-center lg:justify-end">
                    <div class="relative size-32 rounded-full grid place-items-center shrink-0 team-ring" style="--p: {{ round(min(100, $m['score'] / $maxScore * 100)) }}">
                        <div class="absolute inset-[10px] rounded-full bg-[#0d4f4c]"></div>
                        <div class="relative text-center leading-tight"><div class="font-mono text-3xl font-semibold"><span x-data x-countup.int="{{ $m['score'] }}">{{ $m['score'] }}</span></div><div class="text-[10px] uppercase tracking-wider text-white/60">{{ __('fəallıq indeksi') }}</div></div>
                    </div>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                        <div><dt class="text-[11px] text-white/60">{{ __('Əməliyyat') }}</dt><dd class="font-mono text-xl font-semibold">{{ $m['actions'] }}</dd></div>
                        <div><dt class="text-[11px] text-white/60">{{ __('Aktiv gün') }}</dt><dd class="font-mono text-xl font-semibold">{{ $m['active_days'] }}<span class="text-white/50 text-sm">/{{ count($r['days']) }}</span></dd></div>
                        <div><dt class="text-[11px] text-white/60">{{ __('Layihə') }}</dt><dd class="font-mono text-xl font-semibold">{{ count($m['projects']) }}</dd></div>
                        <div><dt class="text-[11px] text-white/60">{{ __('Sistemdə') }}</dt><dd class="font-mono text-xl font-semibold">{{ $hm($m['online_min']) }}</dd></div>
                    </dl>
                </div>
            @elseif($star)
                {{-- the star of the period and the podium --}}
                <div class="flex items-end gap-5 justify-center lg:justify-end">
                    <a href="{{ route('team.index', $keep(['user' => $star['id']] + $range)) }}" class="team-star group text-center">
                        <div class="text-[11px] uppercase tracking-[.18em] text-amber-200/90 mb-2 flex items-center justify-center gap-1"><x-icon name="crown" class="size-3.5"/> {{ __('Dövrün ulduzu') }}</div>
                        <div class="relative inline-block">
                            <span class="team-star-halo" aria-hidden="true"></span>
                            <x-avatar :user="$star['user']" size="xl" class="relative ring-4 ring-amber-300/70 shadow-xl"/>
                            @if($star['online'])<span class="team-online team-online-lg"></span>@endif
                        </div>
                        <div class="mt-2 font-semibold truncate max-w-40 group-hover:underline">{{ $star['user']->name }}</div>
                        <div class="text-[12px] text-white/70">{{ $star['score'] }} {{ __('indeks') }} · {{ $star['actions'] }} {{ __('əməliyyat') }}</div>
                    </a>
                    @if(count($podium) > 1)
                        <div class="flex items-end gap-2" aria-label="{{ __('İlk üçlük') }}">
                            @foreach([1, 0, 2] as $place)
                                @if(isset($podium[$place]))
                                    @php $p = $podium[$place]; $h = [96, 70, 52][$place]; @endphp
                                    <a href="{{ route('team.index', $keep(['user' => $p['id']] + $range)) }}" class="flex flex-col items-center gap-1.5 w-16 group" title="{{ $p['user']->name }} · {{ $p['score'] }}">
                                        <x-avatar :user="$p['user']" size="sm" class="ring-2 ring-white/40 group-hover:ring-white"/>
                                        <div class="team-podium team-podium-{{ $place + 1 }} w-full rounded-t-xl grid place-items-start justify-center pt-1.5 font-mono font-semibold" style="--h: {{ $h }}px">{{ $place + 1 }}</div>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </section>

    {{-- the figures that move --}}
    <div class="grid grid-cols-2 sm:grid-cols-[repeat(auto-fill,minmax(190px,1fr))] gap-3 mb-5 stagger">
        @foreach($tiles as $i => [$icon, $label, $value, $hint, $tone, $daily])
            @php $spark = $daily ? ['type' => 'area', 'height' => 42, 'sparkline' => true, 'series' => [['name' => $label, 'data' => array_values($daily)]], 'colors' => [$tone]] : null; @endphp
            <div class="card card-hover p-4 team-tile" style="--i: {{ $i }}; --tone: {{ $tone }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted truncate">{{ $label }}</span>
                    <span class="team-tile-icon"><x-icon :name="$icon" class="size-4"/></span>
                </div>
                <div class="mt-2 font-mono text-2xl font-semibold tabular-nums">
                    @if($value === null){{ $hm($src['online_min']) }}@else<span x-data x-countup.int="{{ $value }}">{{ $value }}</span>@endif
                </div>
                @if($spark)<div x-chart="{{ json_encode($spark) }}" class="-mx-1 h-[42px]"></div>@endif
                <div class="mt-1 text-[11px] text-faint truncate" title="{{ $hint }}">{{ $hint }}</div>
            </div>
        @endforeach
    </div>

    @unless($m)
        {{-- who did what: every member against every area --}}
        <section class="card p-5 mb-5">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="font-semibold">{{ __('Kim nə ilə məşğul olub') }}</h2>
                    <p class="text-xs text-muted">{{ __('Hər xana: üzvün həmin bölmədə etdiyi əməliyyatlar (yaratdı, dəyişdi, sildi). Rəng nə qədər tünddürsə, iş bir o qədər çoxdur.') }}</p>
                </div>
            </div>
            @if($matrixAreas && $active)
                <div class="overflow-x-auto -mx-5 px-5">
                    <table class="w-full text-sm border-separate border-spacing-1.5 min-w-[640px]">
                        <thead>
                            <tr>
                                <th class="text-left font-medium text-muted text-xs pb-1">{{ __('Üzv') }}</th>
                                @foreach($matrixAreas as $a)
                                    <th class="font-medium text-xs text-muted pb-1 align-bottom"><div class="flex flex-col items-center gap-1"><span class="grid place-items-center size-7 rounded-lg" style="color: {{ $color($a) }}; background: color-mix(in oklab, {{ $color($a) }} 14%, transparent)"><x-icon :name="$aicon($a)" class="size-4"/></span><span class="leading-tight max-w-20">{{ $a }}</span></div></th>
                                @endforeach
                                <th class="font-medium text-xs text-muted pb-1 text-right">{{ __('Cəmi') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($active as $ri => $x)
                                <tr>
                                    <td class="pr-2">
                                        <a href="{{ route('team.index', $keep(['user' => $x['id']] + $range)) }}" class="flex items-center gap-2 min-w-0 hover:text-brand-ink">
                                            <span class="relative shrink-0"><x-avatar :user="$x['user']" size="sm"/>@if($x['online'])<span class="team-online"></span>@endif</span>
                                            <span class="truncate font-medium max-w-40">{{ $x['user']->name }}</span>
                                        </a>
                                    </td>
                                    @foreach($matrixAreas as $ci => $a)
                                        @php $n = $x['by_area'][$a] ?? 0; $pct = $n ? round(12 + $n / $matrixMax * 78) : 0; @endphp
                                        <td class="team-cell text-center rounded-lg h-10 font-mono tabular-nums {{ $n ? 'font-semibold' : 'text-faint' }}"
                                            style="--d: {{ $ri * 40 + $ci * 25 }}ms; {{ $n ? 'background: color-mix(in oklab, '.$color($a).' '.$pct.'%, transparent);'.($pct > 55 ? ' color: #fff;' : '') : '' }}"
                                            title="{{ $x['user']->name }} · {{ $a }}: {{ $n }}">{{ $n ?: '·' }}</td>
                                    @endforeach
                                    <td class="text-right font-mono font-semibold tabular-nums pl-2">{{ $x['actions'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-empty icon="users" :title="__('Bu dövrdə əməliyyat yoxdur')"/>
            @endif
        </section>
    @endunless

    {{-- when and where --}}
    <div class="grid xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] gap-5 mb-5">
        <section class="card p-5">
            <div class="flex items-center justify-between gap-3 mb-2">
                <h2 class="font-semibold">{{ __('Gündəlik fəallıq') }}</h2>
                <span class="text-xs text-muted">{{ $m ? __('bölmələr üzrə') : __('ən fəal 5 üzv') }}</span>
            </div>
            <div x-chart="{{ json_encode($timeline) }}" class="min-h-[300px]"></div>
        </section>
        <section class="card p-5">
            <h2 class="font-semibold mb-2">{{ __('Bölmələr üzrə') }}</h2>
            @if($r['areas'])
                <div x-chart="{{ json_encode($areasChart) }}" class="min-h-[280px]"></div>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach(array_slice($r['areas'], 0, 6, true) as $name => $n)
                        <li x-data="{ w: 0 }" x-init="requestAnimationFrame(() => w = {{ round($n / max(1, max($r['areas'])) * 100) }})">
                            <div class="flex items-center gap-2"><x-icon :name="$aicon($name)" class="size-4 shrink-0" style="color: {{ $color($name) }}"/><span class="truncate flex-1">{{ $name }}</span><span class="font-mono tabular-nums text-muted">{{ $n }}</span></div>
                            <div class="mt-1 h-1 rounded-full bg-surface-2 overflow-hidden"><div class="h-full rounded-full team-bar" :style="`width: ${w}%`" style="background: {{ $color($name) }}"></div></div>
                        </li>
                    @endforeach
                </ul>
            @else
                <x-empty icon="pie" :title="__('Bu dövrdə əməliyyat yoxdur')"/>
            @endif
        </section>
    </div>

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
                            $extra = array_filter([__('Sifariş') => $x['orders'], __('Tapşırıq') => $x['tasks_done'], __('Addım') => $x['steps_done'] + $x['moves'], __('Gecikən') => $x['tasks_overdue']]);
                        @endphp
                        <a href="{{ route('team.index', $keep(['user' => $x['id']] + $range)) }}" @class(['card card-hover p-5 group team-member', 'opacity-60' => ! $x['actions']]) style="--i: {{ $i }}">
                            <div class="flex items-start gap-3">
                                <div class="relative shrink-0">
                                    <x-avatar :user="$x['user']" size="lg"/>
                                    @if($x['online'])<span class="team-online" title="{{ __('İndi onlayn') }}"></span>@endif
                                    @if($i < 3 && $x['score'] > 0)<span class="team-medal team-medal-{{ $i + 1 }}" aria-label="{{ __(':n-ci yer', ['n' => $i + 1]) }}">{{ $i + 1 }}</span>@endif
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="font-semibold truncate group-hover:text-brand-ink">{{ $x['user']->name }}</div>
                                    <div class="text-xs text-muted truncate">{{ $x['role'] ?? '—' }} · {{ $x['online'] ? __('indi onlayn') : ($x['last_seen'] ? \Carbon\Carbon::parse($x['last_seen'])->locale($loc)->diffForHumans() : __('hələ daxil olmayıb')) }}</div>
                                </div>
                                <div class="text-right shrink-0"><div class="font-mono text-xl font-semibold tabular-nums">{{ $x['score'] }}</div><div class="text-[10px] uppercase tracking-wider text-faint">{{ __('indeks') }}</div></div>
                            </div>
                            <div class="mt-3 h-2 rounded-full bg-surface-2 overflow-hidden" x-data="{ w: 0 }" x-init="requestAnimationFrame(() => w = {{ $pct }})">
                                <div class="h-full rounded-full team-bar" :style="`width: ${w}%`" style="background: linear-gradient(90deg, {{ $palette[$i % count($palette)] }}, color-mix(in oklab, {{ $palette[$i % count($palette)] }} 55%, #fde68a))"></div>
                            </div>
                            @if($x['actions'])
                                <div x-chart="{{ json_encode($spark) }}" class="mt-2 -mx-1 h-[54px]"></div>
                                {{-- where the member's work went, as one striped bar --}}
                                <div class="mt-1 flex h-2.5 rounded-full overflow-hidden gap-px" aria-label="{{ __('Bölmələr üzrə') }}">
                                    @foreach($x['by_area'] as $a => $n)
                                        <span class="team-seg h-full" style="flex: {{ $n }}; background: {{ $color($a) }}; --d: {{ $loop->index * 60 }}ms" title="{{ $a }}: {{ $n }}"></span>
                                    @endforeach
                                </div>
                                <div class="mt-2.5 flex flex-wrap gap-x-3 gap-y-1 text-xs">
                                    @foreach(array_slice($x['by_area'], 0, 4, true) as $a => $n)
                                        <span class="inline-flex items-center gap-1.5 text-ink-2"><span class="size-2 rounded-full" style="background: {{ $color($a) }}"></span>{{ $a }} <span class="font-mono font-semibold">{{ $n }}</span></span>
                                    @endforeach
                                </div>
                            @else
                                <div class="mt-4 text-sm text-faint">{{ __('Bu dövrdə əməliyyat yoxdur') }}</div>
                            @endif
                            @if($extra)
                                <div class="mt-3 flex flex-wrap gap-1.5">
                                    @foreach($extra as $l => $v)<span @class(['badge', 'badge-rose' => $l === __('Gecikən'), 'badge-teal' => $l !== __('Gecikən')])>{{ $l }}: {{ $v }}</span>@endforeach
                                </div>
                            @endif
                            @if($x['projects'])
                                <div class="mt-3 flex flex-wrap gap-1.5">
                                    @foreach(array_slice($x['projects'], 0, 3) as $p)
                                        @if($p['project'])<span class="badge badge-slate max-w-full truncate" title="{{ $p['project']->name }}{{ $multi ? ' · '.$p['company'] : '' }}"><x-icon name="folder" class="size-3"/> {{ $p['project']->name }} · {{ $p['n'] }}</span>@endif
                                    @endforeach
                                    @if(count($x['projects']) > 3)<span class="badge badge-slate">+{{ count($x['projects']) - 3 }}</span>@endif
                                </div>
                            @endif
                            <div class="mt-3 pt-3 border-t border-line flex items-center justify-between text-[11px] text-faint">
                                <span>{{ __('Aktiv gün') }}: {{ $x['active_days'] }} / {{ count($r['days']) }}</span>
                                <span>{{ __('Sistemdə') }}: {{ $hm($x['online_min']) }}</span>
                            </div>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="card"><x-empty icon="users" :title="__('Komanda üzvü yoxdur')"/></div>
            @endif
        </section>
    @endunless

    <section class="card p-5 mb-5">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-2">
            <h2 class="font-semibold">{{ __('Ən fəal saatlar') }}</h2>
            @if($busiest && $busiest['n'])<span class="badge badge-teal">{{ __('Pik: :d, :h:00–:h2:00', ['d' => $weekdays[$busiest['d']], 'h' => str_pad((string) $busiest['h'], 2, '0', STR_PAD_LEFT), 'h2' => str_pad((string) (($busiest['h'] + 1) % 24), 2, '0', STR_PAD_LEFT)]) }}</span>@endif
        </div>
        <div x-chart="{{ json_encode($heat) }}" class="min-h-[260px]"></div>
    </section>

    <div class="grid xl:grid-cols-2 gap-5 mb-5">
        {{-- the projects worked on --}}
        <section class="card p-5">
            <h2 class="font-semibold mb-3">{{ $m ? __('İşlədiyi layihələr') : __('Layihələr üzrə iş') }}</h2>
            @if($r['projects'])
                <ul class="space-y-3">
                    @foreach(array_slice($r['projects'], 0, 10) as $p)
                        <li x-data="{ w: 0 }" x-init="requestAnimationFrame(() => w = {{ round($p['n'] / $maxProject * 100) }})">
                            <div class="flex items-center gap-3">
                                <div class="min-w-0 flex-1 truncate">
                                    @if($p['company']['id'] === $hereId)<a href="{{ route('projects.show', $p['project']) }}" class="font-medium hover:text-brand-ink">{{ $p['project']->name }}</a>@else<span class="font-medium">{{ $p['project']->name }}</span>@endif
                                    <span class="text-xs font-mono text-faint">{{ $p['project']->code }}</span>
                                    @if($multi)<span class="badge badge-slate ml-1">{{ $p['company']['name'] }}</span>@endif
                                </div>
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
                            <span class="mt-1 w-1 self-stretch rounded-full shrink-0" style="background: {{ $color($f['area']) }}"></span>
                            <x-avatar :user="$f['user']" size="sm" class="mt-0.5"/>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm"><span class="font-medium">{{ $f['user']?->name ?? '—' }}</span>
                                    <span class="badge badge-{{ $aTone }} ml-1"><x-icon :name="$aIcon" class="size-3"/> {{ $aLabel }}</span></div>
                                <div class="text-sm text-ink-2 truncate">
                                    @if($f['url'])<a href="{{ $f['url'] }}" class="hover:text-brand-ink hover:underline">{{ $f['label'] }}</a>@else{{ $f['label'] }}@endif
                                </div>
                                <div class="text-[11px] text-faint">{{ $f['area'] }}@if($f['project']) · {{ $f['project']->name }}@endif @if($multi)· {{ $f['company']['name'] }}@endif · <time datetime="{{ $f['at']->toIso8601String() }}" title="{{ $f['at']->format('d.m.Y H:i') }}">{{ $f['at']->locale($loc)->diffForHumans() }}</time></div>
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
                    @php $local = $o->local ?? ($chosen->first()->id === $hereId); @endphp
                    <a @if($local) href="{{ route('deals.show', $o) }}" @endif class="flex items-center gap-3 py-2 border-b border-line last:border-0 {{ $local ? 'hover:text-brand-ink' : '' }}">
                        <x-icon name="package" class="size-4 text-muted shrink-0"/>
                        <span class="font-mono text-xs text-muted shrink-0">{{ $o->code }}</span>
                        <span class="flex-1 min-w-0 truncate text-sm">{{ $o->title }}</span>
                        @if($o->company_name && $multi)<span class="badge badge-slate">{{ $o->company_name }}</span>@endif
                        <span class="text-xs text-muted shrink-0">{{ $o->created_at->format('d.m H:i') }}</span>
                    </a>
                @empty
                    <x-empty icon="package" :title="__('Bu dövrdə yaratdığı sifariş yoxdur')"/>
                @endforelse
            </section>
        </div>
    @endif
</x-layouts.app>
