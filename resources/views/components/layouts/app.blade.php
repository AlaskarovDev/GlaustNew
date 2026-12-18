@props(['title' => null, 'wide' => false])
@use('App\Support\Navigation')
@php
    $user = auth()->user();
    $sidebar = Navigation::sidebar($user);
    $flash = collect(['success', 'error', 'info', 'warning'])
        ->filter(fn ($k) => session()->has($k))
        ->map(fn ($k) => ['type' => $k, 'message' => session($k)])->values();
    $theme = $user->theme ?: 'system';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $theme }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="{{ \App\Support\Csp::policy(true) }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ? $title.' · ' : '' }}TradeFlow</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @include('partials.pwa-head')
    <script nonce="{{ Vite::cspNonce() }}">
        (() => {
            let mode = @json($theme);
            try { mode = localStorage.getItem('glaust-theme') || mode; } catch (e) {}
            const dark = mode === 'dark' || (mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.dataset.theme = mode;
        })();
    </script>
    <script nonce="{{ Vite::cspNonce() }}">window.__i18n = @json(\App\Support\JsTranslations::all());</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data="{ nav: false, collapsed: false }" x-init="collapsed = glaustPref.get('glaust-nav') === '1'" class="overflow-x-hidden">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] btn btn-primary">{{ __('Əsas məzmuna keç') }}</a>

{{-- Mobile backdrop --}}
<div x-cloak x-show="nav" x-transition.opacity class="fixed inset-0 z-40 bg-night/60 backdrop-blur-sm lg:hidden" @click="nav = false"></div>

{{-- Sidebar --}}
<aside class="no-print fixed inset-y-0 left-0 z-50 flex flex-col bg-night text-slate-300 border-r border-night-line transition-[width,transform] duration-300 ease-out -translate-x-full lg:translate-x-0"
       :class="{ 'translate-x-0': nav, 'lg:w-[76px]': collapsed, 'w-[264px]': true }"
       aria-label="{{ __('Əsas naviqasiya') }}">
    <div class="flex items-center gap-3 h-16 px-5 border-b border-night-line shrink-0">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3 min-w-0">
            <span class="relative grid place-items-center size-9 shrink-0 rounded-[11px] bg-gradient-to-br from-teal-400 to-teal-700 text-night font-bold shadow-[0_0_24px_-4px_#2dd4bf]">
                <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M4 8.5h13.5M14 5l3.5 3.5L14 12"/><path d="M20 15.5H6.5M10 12l-3.5 3.5L10 19"/></svg>
            </span>
            <span class="leading-tight min-w-0" :class="collapsed && 'lg:hidden'">
                <span class="block text-[15px] font-semibold text-white tracking-tight">{{ __('TradeFlow') }}</span>
            </span>
        </a>
        <button type="button" class="ml-auto lg:hidden text-slate-400 hover:text-white" @click="nav = false" aria-label="{{ __('Menyunu bağla') }}">
            <x-icon name="x" class="size-5"/>
        </button>
    </div>

    {{-- The company being worked in, large; a click opens the company choice right here, under it --}}
    @php
        $myCompanies = $user->companies()->get(['companies.id', 'companies.name', 'companies.subscription_status']);
        $canOpenCompany = $user->isCompanyAdmin() || $user->is_super_admin;
        $initials = collect(preg_split('/\s+/u', trim(preg_replace('/["«»“”]|\b(MMC|MƏHDUD|MƏSULİYYƏTLİ|CƏMİYYƏTİ|LLC|ASC)\b/u', '', $company->name))))
            ->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'Ş';
    @endphp
    <div x-data="{ open: false, adding: false }" class="mx-3 mt-3 shrink-0" @keydown.escape.window="open = false">
    <button type="button" @click="collapsed = false; open = !open" class="w-full flex items-center gap-3 rounded-xl border border-night-line bg-white/[.04] hover:bg-white/[.07] transition-colors text-left"
            :class="collapsed ? 'lg:justify-center lg:p-2 p-3' : 'p-3'" :aria-expanded="open" title="{{ __('Şirkəti seç') }}" aria-label="{{ __('Seçilmiş şirkət') }}: {{ $company->name }}">
        <span class="grid place-items-center size-10 shrink-0 rounded-lg bg-teal-500/15 text-teal-300 text-sm font-bold tracking-wide">{{ $initials }}</span>
        <span class="min-w-0" :class="collapsed && 'lg:hidden'">
            <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">{{ __('Seçilmiş şirkət') }}</span>
            <span class="block text-[17px] leading-snug font-bold text-white break-words line-clamp-2">{{ $company->name }}</span>
        </span>
        <x-icon name="chevron-down" class="size-4 text-slate-500 ml-auto shrink-0 transition-transform" ::class="[collapsed && 'lg:hidden', open && 'rotate-180']"/>
    </button>
    <div x-show="open && !collapsed" x-collapse x-cloak class="mt-1.5 rounded-xl border border-night-line bg-white/[.03] p-1.5">
        @foreach($myCompanies as $c)
            @if($c->id === $company->id)
                <div class="flex items-center gap-2.5 px-3 h-10 rounded-lg bg-teal-500/15 text-teal-200 text-sm font-medium" aria-current="true">
                    <x-icon name="building" class="size-4 shrink-0"/><span class="truncate">{{ $c->name }}</span><x-icon name="check" class="size-4 ml-auto shrink-0"/>
                </div>
            @else
                <form method="POST" action="{{ route('company.switch', $c) }}">@csrf
                    <button class="w-full flex items-center gap-2.5 px-3 h-10 rounded-lg text-sm text-slate-300 hover:bg-white/[.06] hover:text-white text-left">
                        <x-icon name="building" class="size-4 text-slate-500 shrink-0"/><span class="truncate">{{ $c->name }}</span>
                        <x-icon name="arrow-right" class="size-4 ml-auto text-slate-500 shrink-0"/>
                    </button>
                </form>
            @endif
        @endforeach
        @if($canOpenCompany)
            <button type="button" x-show="!adding" @click="adding = true; $nextTick(() => $refs.sideCompany.focus())" class="w-full flex items-center gap-2.5 px-3 h-9 rounded-lg text-sm text-teal-300 hover:bg-white/[.06]">
                <x-icon name="plus" class="size-4"/> {{ __('Yeni şirkət') }}
            </button>
            <form x-show="adding" x-cloak method="POST" action="{{ route('company.store') }}" class="p-2 space-y-2">@csrf
                <input x-ref="sideCompany" name="name" required maxlength="190" placeholder="{{ __('Şirkətin adı') }}" aria-label="{{ __('Şirkətin adı') }}"
                       class="w-full h-9 px-3 rounded-lg bg-white/[.06] border border-night-line text-sm text-white placeholder:text-slate-500 focus:outline-none focus:border-teal-400">
                <input name="voen" maxlength="20" placeholder="{{ __('VÖEN') }}" aria-label="{{ __('VÖEN') }}"
                       class="w-full h-9 px-3 rounded-lg bg-white/[.06] border border-night-line text-sm text-white font-mono placeholder:text-slate-500 focus:outline-none focus:border-teal-400">
                <div class="flex gap-2 justify-end">
                    <button type="button" class="h-8 px-3 rounded-lg text-xs text-slate-400 hover:text-white" @click="adding = false">{{ __('Ləğv et') }}</button>
                    <button class="h-8 px-3 rounded-lg text-xs font-semibold bg-teal-500 text-night hover:bg-teal-400">{{ __('Yarat') }}</button>
                </div>
            </form>
        @endif
    </div>
    </div>

    <nav class="nav-scroll flex-1 overflow-y-auto overscroll-contain px-3 py-4 space-y-5" x-init="$nextTick(() => setTimeout(() => $el.querySelector('.nav-sublink[aria-current=page], .nav-link[aria-current=page]')?.scrollIntoView({ block: 'nearest' }), 250))">
        @foreach($sidebar as $section)
            <div>
                @if($section['label'])
                    <div class="px-3 mb-1.5 text-[11px] font-semibold uppercase tracking-[.09em] text-slate-600" :class="collapsed && 'lg:invisible'">{{ $section['label'] }}</div>
                @endif
                <ul class="space-y-0.5">
                    @foreach($section['items'] as $item)
                        @php $active = request()->routeIs(...explode('|', $item['active'])); @endphp
                        @if(! empty($item['children']))
                            {{-- Group with sub-items; opens by itself when one of them is the current page. --}}
                            <li x-data="{ open: {{ $active ? 'true' : 'false' }} }">
                                <button type="button" @click="collapsed ? (window.location = @js(route($item['route'], $item['params'] ?? []))) : (open = !open)"
                                        @class(['nav-link w-full', 'is-active' => $active]) :aria-expanded="open" :class="collapsed && 'lg:justify-center lg:px-0'" :title="collapsed ? @js($item['label']) : null">
                                    <x-icon :name="$item['icon']" class="size-[19px] shrink-0"/>
                                    <span class="truncate flex-1 text-left" :class="collapsed && 'lg:hidden'">{{ $item['label'] }}</span>
                                    <x-icon name="chevron-down" class="size-4 shrink-0 opacity-60 transition-transform duration-200" ::class="[open && 'rotate-180', collapsed && 'lg:hidden']"/>
                                </button>
                                <ul x-show="open && !collapsed" x-collapse @if(! $active) x-cloak @endif class="nav-sub">
                                    @foreach($item['children'] as $child)
                                        @php
                                            $childActive = isset($child['active']) ? request()->routeIs($child['active'])
                                                : (request()->routeIs($child['route']) && collect($child['params'] ?? [])->every(fn ($v, $k) => (string) request()->route($k) === (string) $v));
                                        @endphp
                                        <li>
                                            <a href="{{ route($child['route'], $child['params'] ?? []) }}" @class(['nav-sublink', 'is-active' => $childActive]) @if($childActive) aria-current="page" @endif>
                                                <x-icon :name="$child['icon']" class="size-4 shrink-0"/><span class="truncate">{{ $child['label'] }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @else
                            <li>
                                <a href="{{ route($item['route'], $item['params'] ?? []) }}" @class(['nav-link', 'is-active' => $active]) @if($active) aria-current="page" @endif
                                   :class="collapsed && 'lg:justify-center lg:px-0'" :title="collapsed ? @js($item['label']) : null">
                                    <x-icon :name="$item['icon']" class="size-[19px] shrink-0"/>
                                    <span class="truncate" :class="collapsed && 'lg:hidden'">{{ $item['label'] }}</span>
                                </a>
                            </li>
                        @endif
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div class="shrink-0 border-t border-night-line p-3 space-y-2">
        @if($company->subscription_status === 'trial' && $company->trial_ends_at)
            <div class="rounded-xl bg-white/[0.04] border border-white/[0.06] px-3 py-2.5 text-xs" :class="collapsed && 'lg:hidden'">
                <div class="flex items-center gap-2 text-amber-300 font-medium"><x-icon name="sparkles" class="size-4"/> {{ __('Sınaq müddəti') }}</div>
                <div class="mt-1 text-slate-400">{{ max(0, (int) now()->startOfDay()->diffInDays($company->trial_ends_at, false)) }} {{ __('gün qalıb ·') }} {{ $company->plan?->name }}</div>
            </div>
        @endif
        <button type="button" class="hidden lg:flex nav-link w-full" @click="collapsed = !collapsed; glaustPref.set('glaust-nav', collapsed ? '1' : '0')"
                :class="collapsed && 'lg:justify-center lg:px-0'" :aria-label="collapsed ? {{ \Illuminate\Support\Js::from(__('Menyunu genişləndir')) }} : 'Menyunu daralt'">
            <x-icon name="chevrons-left" class="size-[19px] shrink-0 transition-transform duration-300" ::class="collapsed && 'rotate-180'"/>
            <span :class="collapsed && 'lg:hidden'">{{ __('Daralt') }}</span>
        </button>
    </div>
</aside>

{{-- Main column --}}
<div class="transition-[padding] duration-300 ease-out lg:pl-[264px]" :class="collapsed && 'lg:!pl-[76px]'">

    {{-- Header --}}
    <header class="no-print sticky top-0 z-30 h-16 bg-canvas/85 backdrop-blur-xl border-b border-line">
        <div class="h-full flex items-center gap-2 sm:gap-3 px-4 sm:px-6">
            <button type="button" class="btn btn-ghost btn-icon lg:hidden -ml-2" @click="nav = true" aria-label="{{ __('Menyunu aç') }}">
                <x-icon name="menu" class="size-5"/>
            </button>

            {{-- Live CBAR ticker --}}
            <div x-data="ticker" class="ticker-wrap @container flex-1 min-w-0 flex items-center gap-3" aria-live="polite">
                <a href="{{ route('currency.index') }}" class="hidden md:flex items-center gap-2 shrink-0 h-8 pl-2 pr-2.5 rounded-lg bg-surface border border-line text-xs font-medium text-ink-2 hover:border-line-strong transition-colors"
                   title="{{ __('Azərbaycan Respublikası Mərkəzi Bankının rəsmi məzənnələri') }}">
                    <span class="relative flex size-2">
                        <span class="absolute inline-flex size-full rounded-full opacity-60" :class="stale || !ok ? 'bg-saffron' : 'bg-brand animate-ping'"></span>
                        <span class="relative inline-flex size-2 rounded-full" :class="stale || !ok ? 'bg-saffron' : 'bg-brand'"></span>
                    </span>
                    CBAR <span class="font-mono text-muted" x-text="dateLabel"></span>
                </a>

                {{-- desktop: scrolling strip --}}
                <div class="hidden md:block flex-1 min-w-0 overflow-hidden ticker-mask ticker-scroll">
                    <template x-if="loading">
                        <div class="flex gap-6"><div class="skeleton h-4 w-28"></div><div class="skeleton h-4 w-28"></div><div class="skeleton h-4 w-28"></div></div>
                    </template>
                    <template x-if="!loading && !items.length">
                        <div class="text-sm text-muted flex items-center gap-2"><x-icon name="alert" class="size-4 text-saffron"/> {{ __('CBAR əlçatan deyil') }}</div>
                    </template>
                    <div x-show="!loading && items.length" class="ticker-track flex w-max" :style="`--ticker-duration: ${duration}`">
                        <template x-for="copy in [0, 1]" :key="copy">
                            <ul class="flex shrink-0" :aria-hidden="copy === 1">
                                <template x-for="item in items" :key="copy + item.code">
                                    <li class="flex items-center gap-2 pr-7 text-sm whitespace-nowrap">
                                        <span class="font-semibold text-ink" x-text="item.code"></span>
                                        <span class="font-mono tabular text-ink-2" x-text="rate(item.rate)"></span>
                                        <span class="inline-flex items-center gap-0.5 font-mono text-xs tabular"
                                              :class="{ 'text-success': item.trend === 'up', 'text-danger': item.trend === 'down', 'text-faint': item.trend === 'flat' }">
                                            <span x-text="item.trend === 'up' ? '▲' : (item.trend === 'down' ? '▼' : '•')"></span>
                                            <span x-text="change(item.change)"></span>
                                        </span>
                                    </li>
                                </template>
                            </ul>
                        </template>
                    </div>
                </div>
                <template x-if="stale && date">
                    <span class="hidden xl:inline-flex badge badge-amber shrink-0" x-text="{{ \Illuminate\Support\Js::from(__('Son məlumat: ')) }} + dateLabel"></span>
                </template>

                {{-- mobile: one flipping currency; hidden when the header has no room for the whole chip (narrow phones) --}}
                <a href="{{ route('currency.index') }}" class="hidden @[8.5rem]:flex md:!hidden shrink-0 items-center gap-2 h-8 px-2.5 rounded-lg bg-surface border border-line min-w-0 overflow-hidden">
                    <template x-for="(item, i) in items" :key="item.code">
                        <span x-show="i === focus" class="flip-in flex items-center gap-1.5 text-[13px] whitespace-nowrap">
                            <span class="font-semibold" x-text="item.code"></span>
                            <span class="font-mono tabular" x-text="rate(item.rate)"></span>
                            <span class="font-mono text-[11px]" :class="{ 'text-success': item.trend === 'up', 'text-danger': item.trend === 'down', 'text-faint': item.trend === 'flat' }"
                                  x-text="item.trend === 'up' ? '▲' : (item.trend === 'down' ? '▼' : '•')"></span>
                        </span>
                    </template>
                    <span x-show="!items.length" class="text-xs text-muted">{{ __('₼ CBAR') }}</span>
                </a>
            </div>

            {{-- Search / command palette --}}
            <button type="button" @click="$dispatch('glaust:palette')" class="hidden sm:flex items-center gap-2 h-9 pl-3 pr-2 rounded-[10px] border border-line bg-surface text-sm text-muted hover:border-line-strong transition-colors w-56 xl:w-64">
                <x-icon name="search" class="size-4"/>
                <span>{{ __('Axtar və ya əmr…') }}</span>
                <span class="ml-auto flex gap-0.5"><span class="kbd">{{ __('Ctrl') }}</span><span class="kbd">K</span></span>
            </button>
            <button type="button" @click="$dispatch('glaust:palette')" class="btn btn-ghost btn-icon sm:hidden" aria-label="{{ __('Axtar') }}">
                <x-icon name="search" class="size-5"/>
            </button>

            {{-- Firma seçimi: the companies the user works in; each has its own data and panel --}}
            <div x-data="{ open: false, adding: false }" class="relative" @keydown.escape.window="open = false" @click.outside="open = false; adding = false">
                <button type="button" @click="open = !open" class="flex items-center gap-1.5 h-9 pl-2.5 pr-2 rounded-[10px] border border-line bg-surface text-sm font-medium text-ink hover:border-line-strong transition-colors max-w-[46vw] sm:max-w-[220px]"
                        :aria-expanded="open" aria-label="{{ __('Şirkəti seç') }}" title="{{ __('Şirkəti seç') }}">
                    <x-icon name="building" class="size-4 text-brand shrink-0"/>
                    <span class="truncate hidden sm:inline">{{ $company->name }}</span>
                    <x-icon name="chevron-down" class="size-4 text-muted shrink-0"/>
                </button>
                <div x-cloak x-show="open" x-transition.origin.top.right class="fixed sm:absolute left-3 right-3 sm:left-auto sm:right-0 top-[68px] sm:top-12 sm:w-80 max-h-[calc(100dvh-84px)] overflow-y-auto card !shadow-[var(--shadow-pop)] p-1.5 animate-pop z-40">
                    <div class="px-3 pt-2 pb-1.5 text-[11px] font-semibold uppercase tracking-wider text-faint">{{ __('Şirkətlərim') }}</div>
                    @foreach($myCompanies as $c)
                        @if($c->id === $company->id)
                            <div class="flex items-center gap-2.5 px-3 h-10 rounded-lg bg-brand-soft text-brand-ink text-sm font-medium" aria-current="true">
                                <x-icon name="building" class="size-4 shrink-0"/><span class="truncate">{{ $c->name }}</span><x-icon name="check" class="size-4 ml-auto shrink-0"/>
                            </div>
                        @else
                            <form method="POST" action="{{ route('company.switch', $c) }}">@csrf
                                <button class="w-full flex items-center gap-2.5 px-3 h-10 rounded-lg text-sm text-ink-2 hover:bg-surface-2 text-left">
                                    <x-icon name="building" class="size-4 text-muted shrink-0"/><span class="truncate">{{ $c->name }}</span>
                                    <x-icon name="arrow-right" class="size-4 ml-auto text-faint shrink-0"/>
                                </button>
                            </form>
                        @endif
                    @endforeach
                    <p class="px-3 py-1.5 text-[11px] text-muted">{{ __('Hər şirkətin öz məlumatları, paneli və hesabatları var.') }}</p>
                    @if($canOpenCompany)
                        <div class="border-t border-line mt-1 pt-1">
                            <button type="button" x-show="!adding" @click="adding = true; $nextTick(() => $refs.newCompany.focus())" class="w-full flex items-center gap-2.5 px-3 h-9 rounded-lg text-sm text-brand-ink hover:bg-surface-2">
                                <x-icon name="plus" class="size-4"/> {{ __('Yeni şirkət') }}
                            </button>
                            <form x-show="adding" x-cloak method="POST" action="{{ route('company.store') }}" class="p-2 space-y-2">@csrf
                                <label class="block"><span class="field-label">{{ __('Şirkətin adı') }}</span><input x-ref="newCompany" name="name" required maxlength="190" class="input w-full"></label>
                                <label class="block"><span class="field-label">{{ __('VÖEN') }}</span><input name="voen" maxlength="20" class="input w-full font-mono"></label>
                                <div class="flex gap-2 justify-end">
                                    <button type="button" class="btn btn-ghost btn-sm" @click="adding = false">{{ __('Ləğv et') }}</button>
                                    <button class="btn btn-primary btn-sm"><x-icon name="plus" class="size-4"/> {{ __('Yarat') }}</button>
                                </div>
                            </form>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Install the app (PWA) --}}
            <div x-data="pwaInstall" x-show="!installed" x-cloak>
                <button type="button" @click="install()" class="flex items-center gap-1.5 h-9 px-2.5 rounded-[10px] text-sm font-medium text-brand-ink bg-brand-soft hover:brightness-95 transition"
                        title="{{ __('TradeFlow-u kompüterə və ya telefona tətbiq kimi yüklə') }}" aria-label="{{ __('Tətbiqi yüklə') }}">
                    <x-icon name="download" class="size-[18px]"/>
                    <span class="hidden lg:inline">{{ __('Yüklə') }}</span>
                </button>
            </div>

            {{-- Today: tasks + reminders --}}
            <div x-data="myDay" class="relative flex items-center gap-1" @keydown.escape.window="open = false" @click.outside="open = false">
                <button type="button" @click="toggle('tasks')" class="relative flex items-center gap-2 h-9 pl-2.5 pr-3 rounded-[10px] text-sm font-medium transition-colors"
                        :class="open && tab === 'tasks' ? 'bg-brand-soft text-brand-ink' : 'text-ink-2 hover:bg-surface-2'" aria-label="{{ __('Bugünkü işlərim') }}" :aria-expanded="open && tab === 'tasks'">
                    <x-icon name="calendar-check" class="size-[19px]"/>
                    <span class="hidden md:inline">{{ __('Bugün') }}</span>
                    <span x-show="counts.tasks > 0" x-cloak class="grid place-items-center min-w-5 h-5 px-1 rounded-full text-[11px] font-semibold font-mono"
                          :class="counts.overdue > 0 ? 'bg-danger text-white' : 'bg-saffron text-night'" x-text="counts.tasks"></span>
                </button>
                <button type="button" @click="toggle('reminders')" class="relative grid place-items-center size-9 rounded-[10px] transition-colors"
                        :class="open && tab === 'reminders' ? 'bg-brand-soft text-brand-ink' : 'text-ink-2 hover:bg-surface-2'" aria-label="{{ __('Xatırlatmalar') }}" :aria-expanded="open && tab === 'reminders'">
                    <span :class="ringing && 'animate-ring'" class="origin-top"><x-icon name="bell" class="size-[19px]"/></span>
                    <span x-show="counts.reminders > 0" x-cloak class="absolute top-1.5 right-1.5 size-2.5 rounded-full bg-saffron ring-2 ring-canvas animate-pulse-dot"></span>
                    <span class="sr-only" x-text="counts.reminders + {{ \Illuminate\Support\Js::from(__(' xatırlatma')) }}"></span>
                </button>

                {{-- Panel --}}
                <div x-cloak x-show="open" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-2 scale-[.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                     x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0 -translate-y-1"
                     class="fixed sm:absolute left-3 right-3 sm:left-auto sm:right-0 top-[68px] sm:top-12 sm:w-[420px] card !shadow-[var(--shadow-pop)] overflow-hidden origin-top-right">
                    <div class="flex items-center gap-1 p-1.5 border-b border-line bg-surface-2">
                        <button type="button" @click="tab = 'tasks'" class="flex-1 h-8 rounded-lg text-sm font-medium transition-colors" :class="tab === 'tasks' ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink'">
                            {{ __('İşlərim') }} <span class="font-mono text-xs" x-text="'(' + counts.tasks + ')'"></span>
                        </button>
                        <button type="button" @click="tab = 'reminders'" class="flex-1 h-8 rounded-lg text-sm font-medium transition-colors" :class="tab === 'reminders' ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink'">
                            {{ __('Xatırlatmalar') }} <span class="font-mono text-xs" x-text="'(' + counts.reminders + ')'"></span>
                        </button>
                    </div>
                    <div class="max-h-[min(70vh,520px)] overflow-y-auto overscroll-contain">
                        <template x-if="loading"><div class="p-4 space-y-3"><div class="skeleton h-12"></div><div class="skeleton h-12"></div></div></template>

                        {{-- tasks --}}
                        <div x-show="tab === 'tasks' && !loading">
                            <template x-for="group in [['overdue', {{ \Illuminate\Support\Js::from(__('Gecikmiş')) }}, 'text-danger'], ['today', {{ \Illuminate\Support\Js::from(__('Bu gün')) }}, 'text-brand-ink'], ['upcoming', {{ \Illuminate\Support\Js::from(__('Yaxın 3 gün')) }}, 'text-muted']]" :key="group[0]">
                                <div x-show="tasks[group[0]].length">
                                    <div class="px-4 pt-3 pb-1 text-[11px] font-semibold uppercase tracking-wider" :class="group[2]" x-text="group[1] + ' · ' + tasks[group[0]].length"></div>
                                    <ul>
                                        <template x-for="(task, i) in tasks[group[0]]" :key="task.id">
                                            <li class="group flex items-start gap-3 px-4 py-2.5 hover:bg-surface-2 transition-colors rise" :style="`--i:${i}`">
                                                <button type="button" @click="complete(task)" class="mt-0.5 grid place-items-center size-5 shrink-0 rounded-full border-2 transition-all"
                                                        :class="task.done ? 'bg-success border-success text-white scale-110' : 'border-line-strong hover:border-brand text-transparent hover:text-brand'" :aria-label="'Tamamla: ' + task.title">
                                                    <x-icon name="check" class="size-3" :stroke="3"/>
                                                </button>
                                                <a :href="task.url" class="min-w-0 flex-1">
                                                    <div class="text-sm font-medium text-ink truncate transition-all" :class="task.done && 'line-through text-faint'" x-text="task.title"></div>
                                                    <div class="mt-0.5 flex items-center gap-2 text-xs text-muted">
                                                        <span x-show="task.project" class="truncate" x-text="task.project"></span>
                                                        <span class="font-mono shrink-0" :class="group[0] === 'overdue' && 'text-danger'" x-text="task.due"></span>
                                                    </div>
                                                </a>
                                                <span class="badge shrink-0" :class="'badge-' + task.priority_color" x-text="task.priority"></span>
                                            </li>
                                        </template>
                                    </ul>
                                </div>
                            </template>
                            <div x-show="!tasks.overdue.length && !tasks.today.length && !tasks.upcoming.length" class="px-6 py-10 text-center">
                                <div class="mx-auto grid place-items-center size-12 rounded-2xl bg-success-soft text-success mb-3"><x-icon name="check-circle" class="size-6"/></div>
                                <div class="text-sm font-medium text-ink">{{ __('Bu gün üçün iş yoxdur') }}</div>
                                <div class="text-xs text-muted mt-1">{{ __('Hər şey qaydasındadır.') }}</div>
                            </div>
                        </div>

                        {{-- reminders --}}
                        <div x-show="tab === 'reminders' && !loading">
                            <ul>
                                <template x-for="(r, i) in reminders" :key="r.id">
                                    <li class="px-4 py-3 border-b border-line last:border-0 rise" :style="`--i:${i}`">
                                        <div class="flex items-start gap-3">
                                            <span class="mt-0.5 grid place-items-center size-8 shrink-0 rounded-lg" :class="r.overdue ? 'bg-danger-soft text-danger' : 'bg-saffron-soft text-saffron'">
                                                <x-icon name="bell" class="size-4"/>
                                            </span>
                                            <div class="min-w-0 flex-1">
                                                <a :href="r.url || '#'" class="block text-sm font-medium text-ink hover:text-brand-ink" x-text="r.title"></a>
                                                <div class="text-xs text-muted mt-0.5" x-text="r.body"></div>
                                                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                                    <span class="badge badge-slate" x-text="r.source"></span>
                                                    <span class="text-[11px] font-mono" :class="r.overdue ? 'text-danger' : 'text-faint'" x-text="r.when"></span>
                                                    <span class="ml-auto flex gap-1">
                                                        <button type="button" @click="snooze(r, 60)" class="btn btn-ghost btn-sm !h-7 !px-2" title="{{ __('1 saat ertələ') }}"><x-icon name="snooze" class="size-3.5"/> {{ __('1 saat') }}</button>
                                                        <button type="button" @click="snooze(r, 1440)" class="btn btn-ghost btn-sm !h-7 !px-2" title="{{ __('Sabaha ertələ') }}">{{ __('Sabah') }}</button>
                                                        <button type="button" @click="read(r)" class="btn btn-secondary btn-sm !h-7 !px-2"><x-icon name="check" class="size-3.5"/> {{ __('Oxundu') }}</button>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </li>
                                </template>
                            </ul>
                            <div x-show="!reminders.length" class="px-6 py-10 text-center">
                                <div class="mx-auto grid place-items-center size-12 rounded-2xl bg-brand-soft text-brand mb-3"><x-icon name="bell" class="size-6"/></div>
                                <div class="text-sm font-medium text-ink">{{ __('Aktiv xatırlatma yoxdur') }}</div>
                            </div>
                        </div>
                    </div>
                    <a href="{{ route('my-work') }}" class="flex items-center justify-center gap-1.5 h-11 border-t border-line text-sm font-medium text-brand-ink hover:bg-surface-2 transition-colors">
                        {{ __('Hamısına bax') }} <x-icon name="arrow-right" class="size-4"/>
                    </a>
                </div>
            </div>

            {{-- User menu --}}
            <div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false" @click.outside="open = false">
                <button type="button" @click="open = !open" class="flex items-center gap-2 h-9 pl-1 pr-1 sm:pr-2 rounded-[10px] hover:bg-surface-2 transition-colors" :aria-expanded="open" aria-label="{{ __('Profil menyusu') }}">
                    <x-avatar :user="$user" size="sm"/>
                    <x-icon name="chevron-down" class="hidden sm:block size-4 text-muted"/>
                </button>
                <div x-cloak x-show="open" x-transition.origin.top.right class="absolute right-0 top-12 w-64 card !shadow-[var(--shadow-pop)] p-1.5 animate-pop">
                    <div class="px-3 py-2.5 border-b border-line mb-1">
                        <div class="text-sm font-semibold text-ink truncate">{{ $user->name }}</div>
                        <div class="text-xs text-muted truncate">{{ $user->email }}</div>
                        <div class="mt-1.5"><span class="badge badge-teal">{{ $user->role?->name }}</span></div>
                    </div>
                    <a href="{{ route('profile.edit') }}" class="flex items-center gap-2.5 px-3 h-9 rounded-lg text-sm text-ink-2 hover:bg-surface-2"><x-icon name="user" class="size-4"/> {{ __('Profil və təhlükəsizlik') }}</a>
                    @if($user->is_super_admin)
                        <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 px-3 h-9 rounded-lg text-sm text-ink-2 hover:bg-surface-2"><x-icon name="shield" class="size-4"/> {{ __('Platforma idarəetməsi') }}</a>
                    @endif
                    <button type="button" @click="open = false; $dispatch('glaust:shortcuts')" class="w-full flex items-center gap-2.5 px-3 h-9 rounded-lg text-sm text-ink-2 hover:bg-surface-2"><x-icon name="keyboard" class="size-4"/> {{ __('Qısa yollar') }} <span class="ml-auto kbd">?</span></button>
                    <div class="px-3 pt-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-faint">{{ __('Tema') }}</div>
                    <div class="grid grid-cols-3 gap-1 px-1 pb-1">
                        @foreach(['light' => ['sun', __('Açıq')], 'dark' => ['moon', __('Qaranlıq')], 'system' => ['monitor', __('Sistem')]] as $mode => [$icon, $label])
                            <button type="button" @click="$store.theme.set('{{ $mode }}')" class="flex flex-col items-center gap-1 py-2 rounded-lg text-[11px] font-medium transition-colors"
                                    :class="$store.theme.mode === '{{ $mode }}' ? 'bg-brand-soft text-brand-ink' : 'text-muted hover:bg-surface-2'">
                                <x-icon :name="$icon" class="size-4"/>{{ $label }}
                            </button>
                        @endforeach
                    </div>
                    <div class="px-3 pt-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-faint">{{ __('Dil') }}</div>
                    <x-locale-switcher compact class="px-1 pb-1"/>
                    <div class="border-t border-line mt-1 pt-1">
                        <form method="POST" action="{{ route('logout') }}">@csrf
                            <button class="w-full flex items-center gap-2.5 px-3 h-9 rounded-lg text-sm text-danger hover:bg-danger-soft"><x-icon name="log-out" class="size-4"/> {{ __('Çıxış') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    @if(session()->has('impersonator_id'))
        <div role="status" class="sticky top-0 z-30 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 px-4 py-2 text-sm bg-saffron-soft text-ink border-b border-line">
            <x-icon name="eye" class="size-4"/>
            <span>{!! __('Siz <b>:v1</b> kimi daxil olmusunuz — etdiyiniz hər şey onun adından yazılır.', ['v1' => e(auth()->user()->name)]) !!}</span>
            <form method="POST" action="{{ route('impersonation.stop') }}">@csrf
                <button class="btn btn-sm btn-secondary !h-7"><x-icon name="arrow-left" class="size-3.5"/> {{ __('Öz hesabıma qayıt') }}</button></form>
        </div>
    @endif
    <main id="main" class="page-enter px-4 sm:px-6 lg:px-8 py-6 lg:py-8 {{ $wide ? '' : 'max-w-[1500px]' }} mx-auto min-w-0">
        {{ $slot }}
    </main>
</div>

{{-- Command palette --}}
<div x-data="palette" x-cloak x-show="open" class="fixed inset-0 z-[70] flex items-start justify-center p-4 pt-[12vh]" @keydown.escape.window="open = false" role="dialog" aria-modal="true" aria-label="{{ __('Komanda paneli') }}">
    <div x-show="open" x-transition.opacity class="absolute inset-0 bg-night/50 backdrop-blur-sm" @click="open = false"></div>
    <div x-show="open" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95 -translate-y-2" x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         class="relative w-full max-w-xl card !shadow-[var(--shadow-pop)] overflow-hidden" x-trap.noscroll="open">
        <div class="flex items-center gap-3 px-4 h-14 border-b border-line">
            <x-icon name="search" class="size-5 text-muted"/>
            <input x-ref="input" x-model="query" @input="search()" @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="go()"
                   class="flex-1 bg-transparent outline-none text-[15px] text-ink placeholder:text-faint" placeholder="{{ __('Layihə, müştəri, müqavilə, yük axtar və ya əmr yaz…') }}" aria-label="{{ __('Axtarış') }}">
            <span x-show="searching" class="size-4 rounded-full border-2 border-brand border-t-transparent animate-spin"></span>
            <span class="kbd">{{ __('Esc') }}</span>
        </div>
        <ul x-ref="list" class="max-h-[50vh] overflow-y-auto p-2">
            <template x-for="(item, i) in results" :key="item.url + i">
                <li>
                    <a :href="item.url" @mouseenter="active = i" :data-active="active === i"
                       class="flex items-center gap-3 px-3 h-11 rounded-lg text-sm transition-colors" :class="active === i ? 'bg-brand-soft text-brand-ink' : 'text-ink-2'">
                        <span class="text-[11px] font-medium uppercase tracking-wider w-16 shrink-0 text-faint" x-text="item.group"></span>
                        <span class="truncate font-medium" x-text="item.label"></span>
                        <span class="ml-auto text-xs text-muted truncate max-w-[40%]" x-text="item.meta || ''"></span>
                        <span x-show="item.keys" class="kbd" x-text="item.keys"></span>
                    </a>
                </li>
            </template>
            <li x-show="query.length >= 2 && !searching && !results.length" class="px-3 py-8 text-center text-sm text-muted">{{ __('Heç nə tapılmadı') }}</li>
        </ul>
        <div class="flex items-center gap-4 px-4 h-10 border-t border-line bg-surface-2 text-xs text-muted">
            <span class="flex items-center gap-1"><span class="kbd">↑</span><span class="kbd">↓</span> {{ __('seç') }}</span>
            <span class="flex items-center gap-1"><span class="kbd">{{ __('Enter') }}</span> {{ __('aç') }}</span>
            <span class="ml-auto flex items-center gap-1"><span class="kbd">?</span> {{ __('qısa yollar') }}</span>
        </div>
    </div>
</div>

{{-- Keyboard shortcuts help --}}
{{-- How to install where the browser has no install dialog (Safari on iPhone / iPad / Mac, or the offer not given yet) --}}
<div x-data="pwaInstall" @glaust:pwa-help.window="help = true" x-cloak x-show="help" class="fixed inset-0 z-[70] grid place-items-center p-4" role="dialog" aria-modal="true" aria-label="{{ __('Tətbiqi yüklə') }}">
    <div x-show="help" x-transition.opacity class="absolute inset-0 bg-night/50 backdrop-blur-sm" @click="help = false"></div>
    <div x-show="help" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
         class="relative w-full max-w-md card !shadow-[var(--shadow-pop)] p-6" x-trap.noscroll="help" @keydown.escape.window="help = false">
        <div class="flex items-start justify-between gap-3 mb-4">
            <div class="flex items-center gap-3">
                <img src="{{ asset('icons/icon-192.png') }}" alt="" class="size-11 rounded-xl">
                <div>
                    <h2 class="text-lg font-semibold">{{ __('Tətbiqi yüklə') }}</h2>
                    <p class="text-xs text-muted">{{ __('TradeFlow ayrıca pəncərədə, ana ekrandan açılacaq') }}</p>
                </div>
            </div>
            <button type="button" class="btn btn-ghost btn-icon" @click="help = false" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-5"/></button>
        </div>
        <ol class="space-y-2.5 text-sm text-ink-2 list-decimal pl-5">
            <li x-show="platform === 'ios'">{{ __('Safari-də aşağıdakı «Paylaş» düyməsinə toxunun (kvadrat və yuxarı ox).') }}</li>
            <li x-show="platform === 'ios'">{{ __('«Ana ekrana əlavə et» (Add to Home Screen) seçin.') }}</li>
            <li x-show="platform === 'ios'">{{ __('«Əlavə et» düyməsinə toxunun — TradeFlow ikonu ana ekranda görünəcək.') }}</li>
            <li x-show="platform === 'mac-safari'">{{ __('Safari menyusunda «Fayl» (File) açın.') }}</li>
            <li x-show="platform === 'mac-safari'">{{ __('«Dock-a əlavə et» (Add to Dock) seçin və təsdiqləyin.') }}</li>
            <li x-show="platform === 'android'">{{ __('Chrome-da sağ yuxarıdakı ⋮ menyusunu açın.') }}</li>
            <li x-show="platform === 'android'">{{ __('«Tətbiqi quraşdır» və ya «Ana ekrana əlavə et» seçin.') }}</li>
            <li x-show="platform === 'desktop'">{{ __('Chrome və ya Edge-də ünvan sətrinin sağındakı quraşdırma ikonuna basın.') }}</li>
            <li x-show="platform === 'desktop'">{{ __('Görünmürsə: brauzer menyusu → «Yayımla, saxla və paylaş» → «Səhifəni tətbiq kimi quraşdır».') }}</li>
        </ol>
        <p class="mt-4 text-xs text-muted">{{ __('Quraşdırılmış tətbiq həmin hesabla işləyir; məlumatlar həmişə serverdən gəlir.') }}</p>
    </div>
</div>

<div x-data="shortcuts" @glaust:shortcuts.window="help = true" x-cloak x-show="help" class="fixed inset-0 z-[70] grid place-items-center p-4" role="dialog" aria-modal="true" aria-label="{{ __('Klaviatura qısa yolları') }}">
    <div x-show="help" x-transition.opacity class="absolute inset-0 bg-night/50 backdrop-blur-sm" @click="help = false"></div>
    <div x-show="help" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
         class="relative w-full max-w-2xl card !shadow-[var(--shadow-pop)] p-6" x-trap.noscroll="help">
        <div class="flex items-center justify-between mb-5">
            <h2 class="text-lg font-semibold flex items-center gap-2"><x-icon name="keyboard" class="size-5 text-brand"/> {{ __('Klaviatura qısa yolları') }}</h2>
            <button type="button" class="btn btn-ghost btn-icon" @click="help = false" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-5"/></button>
        </div>
        <div class="grid sm:grid-cols-2 gap-x-8 gap-y-1">
            <div class="flex items-center justify-between py-1.5 text-sm"><span class="text-ink-2">{{ __('Axtarış / komanda paneli') }}</span><span class="flex gap-1"><span class="kbd">{{ __('Ctrl') }}</span><span class="kbd">K</span></span></div>
            <div class="flex items-center justify-between py-1.5 text-sm"><span class="text-ink-2">{{ __('Bu pəncərə') }}</span><span class="kbd">?</span></div>
            <template x-for="s in map" :key="s.keys">
                <div class="flex items-center justify-between py-1.5 text-sm border-t border-line/60">
                    <span class="text-ink-2" x-text="s.label"></span>
                    <span class="flex gap-1"><template x-for="k in s.keys.split(' ')"><span class="kbd" x-text="k.toUpperCase()"></span></template></span>
                </div>
            </template>
        </div>
        <p class="mt-5 text-xs text-muted">{{ __('Hərfləri ardıcıl basın: məsələn') }} <span class="kbd">N</span> {{ __('sonra') }} <span class="kbd">P</span> {{ __('— yeni layihə.') }}</p>
    </div>
</div>

{{-- Confirm dialog --}}
<div x-data x-cloak x-show="$store.confirm.open" class="fixed inset-0 z-[80] grid place-items-center p-4" role="alertdialog" aria-modal="true" @keydown.escape.window="$store.confirm.cancel()">
    <div x-show="$store.confirm.open" x-transition.opacity class="absolute inset-0 bg-night/50 backdrop-blur-sm" @click="$store.confirm.cancel()"></div>
    <div x-show="$store.confirm.open" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
         class="relative w-full max-w-md card !shadow-[var(--shadow-pop)] p-6" x-trap="$store.confirm.open">
        <div class="flex gap-4">
            <span class="grid place-items-center size-11 shrink-0 rounded-xl bg-danger-soft text-danger"><x-icon name="alert" class="size-5"/></span>
            <div>
                <h2 class="text-base font-semibold" x-text="$store.confirm.title"></h2>
                <p class="mt-1 text-sm text-muted" x-text="$store.confirm.message"></p>
            </div>
        </div>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" @click="$store.confirm.cancel()">{{ __('Ləğv et') }}</button>
            <button type="button" class="btn btn-danger" @click="$store.confirm.accept()" x-text="$store.confirm.action"></button>
        </div>
    </div>
</div>

{{-- Toasts --}}
<div x-data class="no-print fixed bottom-4 right-4 left-4 sm:left-auto z-[90] flex flex-col items-end gap-2 pointer-events-none" aria-live="polite">
    <template x-for="t in $store.toasts.items" :key="t.id">
        <div x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-3" x-transition:enter-end="opacity-100 translate-y-0"
             class="pointer-events-auto w-full sm:w-auto sm:min-w-[300px] max-w-md card !shadow-[var(--shadow-pop)] flex items-start gap-3 px-4 py-3 animate-pop">
            <span class="mt-0.5 size-2 shrink-0 rounded-full" :class="{ 'bg-success': t.type === 'success', 'bg-danger': t.type === 'error', 'bg-saffron': t.type === 'warning', 'bg-brand': t.type === 'info' }"></span>
            <span class="text-sm text-ink flex-1" x-text="t.message"></span>
            <button type="button" class="text-faint hover:text-ink" @click="$store.toasts.remove(t.id)" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-4"/></button>
        </div>
    </template>
</div>

@include('partials.assistant')
@can('crm.create')
    @include('counterparties._quick-create')
@endcan
@if(auth()->check() && tenant() && \App\Models\MailAccount::mine())
    @include('partials.mail-pop')
@endif

<script type="application/json" id="glaust-commands">@json(Navigation::commands($user))</script>
<script type="application/json" id="glaust-shortcuts">@json(Navigation::shortcuts($user))</script>
<script type="application/json" id="glaust-flash">@json($flash)</script>
@stack('scripts')
</body>
</html>
