@if(request('print'))
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Üzləşmə aktı') }} · {{ $cp->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white text-ink p-6 sm:p-10" x-data x-init="setTimeout(() => window.print(), 400)">
    <div class="max-w-5xl mx-auto">
        <div class="flex items-start justify-between gap-6 mb-6">
            <div><h1 class="text-2xl font-semibold">{{ __('Üzləşmə aktı') }}</h1>
                <p class="text-sm text-muted">{{ ($from ? azdate($from) : __('başlanğıcdan')) }} — {{ azdate($to) }}@if($project) · {{ __('Layihə') }}: {{ $project->name }}@endif</p></div>
            <div class="text-right text-sm"><div class="font-semibold">{{ $company?->name }}</div><div class="text-muted">↔ {{ $cp->name }}</div></div>
        </div>
        @include('reconciliation._act')
        <div class="grid grid-cols-2 gap-10 mt-10 text-sm break-inside-avoid">
            @foreach([$company?->name, $cp->name] as $party)
                <div><div class="font-semibold">{{ $party }}</div><div class="mt-10 border-t border-ink/40 pt-1 text-xs text-muted">{{ __('İmza, möhür') }}</div></div>
            @endforeach
        </div>
        <button type="button" class="btn btn-secondary mt-6 no-print" @click="window.print()"><x-icon name="printer" class="size-4"/> {{ __('Çap et') }}</button>
    </div>
</body>
</html>
@else
<x-layouts.app :title="__('Üzləşmə aktı').' · '.$cp->name" wide>
    @php $q = array_filter(['project_id' => $projectId, 'from' => $from, 'to' => $to]); @endphp
    <x-page-header :title="__('Üzləşmə aktı')" icon="scale" :back="route('reconciliation.index')"
        :subtitle="$cp->name.($project ? ' · '.$project->name : ' · '.__('bütün layihələr')).' · '.($from ? azdate($from) : __('başlanğıcdan')).' — '.azdate($to)">
        <x-slot:actions>
            <a href="{{ route('reconciliation.show', [$cp] + $q + ['print' => 1]) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="size-4"/> {{ __('Çap / PDF') }}</a>
            @can('crm.export')<a href="{{ route('reconciliation.show', [$cp] + $q + ['format' => 'xlsx']) }}" class="btn btn-secondary"><x-icon name="sheet" class="size-4 text-success"/> Excel</a>@endcan
            <a href="{{ route('counterparties.show', $cp) }}" class="btn btn-ghost">{{ __('Kontragent kartı') }}</a>
        </x-slot:actions>
    </x-page-header>

    <form method="GET" class="card p-4 mb-6 grid sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_170px_170px_auto] gap-3 items-end">
        <x-field :label="__('Layihə')" name="project_id">
            <select name="project_id" class="input"><option value="">{{ __('Bütün layihələr') }}</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected($projectId === $p->id)>{{ $p->code }} · {{ $p->name }}</option>@endforeach</select>
        </x-field>
        <x-field :label="__('Başlanğıc')" name="from"><input type="date" name="from" value="{{ $from }}" class="input font-mono"></x-field>
        <x-field :label="__('Son')" name="to"><input type="date" name="to" value="{{ $to }}" max="{{ today()->toDateString() }}" class="input font-mono"></x-field>
        <button class="btn btn-primary"><x-icon name="filter" class="size-4"/> {{ __('Göstər') }}</button>
    </form>

    @include('reconciliation._act')
</x-layouts.app>
@endif
