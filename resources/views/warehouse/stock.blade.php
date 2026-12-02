<x-layouts.app :title="__('Anbar qalıqları')">
    @php $qs = array_filter(['date' => $date, 'warehouse_id' => $warehouseId, 'q' => $q, 'low' => request('low')]); @endphp
    <x-page-header :title="__('Anbar qalıqları')" icon="layers" :subtitle="__('Hər anbarda olan mal — istənilən günün sonuna, orta maya ilə (AZN)')">
        <x-slot:actions>
            @can('warehouse.export')<a href="{{ route('warehouse.stock', $qs + ['format' => 'xlsx']) }}" class="btn btn-secondary"><x-icon name="sheet" class="size-4 text-success"/> Excel</a>@endcan
            @include('warehouse._new')
        </x-slot:actions>
    </x-page-header>
    @include('warehouse._tabs')

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-4 mb-6 stagger">
        <div class="card p-4" style="--i:0"><div class="text-xs text-muted">{{ __('Anbardakı malın dəyəri') }}</div><div class="text-xl font-semibold font-mono">{{ money($total) }}</div><div class="text-[11px] text-muted">{{ azdate($date) }} · {{ __('orta maya ilə') }}</div></div>
        <div class="card p-4" style="--i:1"><div class="text-xs text-muted">{{ __('Məhsul sətri') }}</div><div class="text-xl font-semibold font-mono">{{ $rows->count() }}</div><div class="text-[11px] text-muted">{{ $rows->pluck('product.id')->unique()->count() }} {{ __('məhsul') }}</div></div>
        <div class="card p-4" style="--i:2"><div class="text-xs text-muted">{{ __('Az qalıb') }}</div><div @class(['text-xl font-semibold font-mono', 'text-saffron' => $lowCount])>{{ $lowCount }}</div>
            <a href="{{ route('warehouse.stock', array_merge($qs, ['low' => 1])) }}" class="text-[11px] text-brand-ink hover:underline">{{ __('minimum qalıqdan az olanlar') }}</a></div>
        <div class="card p-4" style="--i:3"><div class="text-xs text-muted">{{ __('Yolda (transfer)') }}</div><div class="text-xl font-semibold font-mono">{{ $onTheRoad->count() }}</div>
            @foreach($onTheRoad->take(2) as $t)<a href="{{ route('warehouse.documents.show', $t) }}" class="block text-[11px] text-brand-ink hover:underline truncate">{{ $t->doc_no }} · {{ $t->warehouse?->code }} → {{ $t->toWarehouse?->code }} ({{ azdate($t->received_date) }})</a>@endforeach</div>
    </div>

    <form method="GET" class="card p-4 mb-4 grid sm:grid-cols-2 lg:grid-cols-[180px_240px_minmax(0,1fr)_auto] gap-3 items-end">
        <x-field :label="__('Tarixə')" name="date"><input type="date" name="date" value="{{ $date }}" max="{{ today()->toDateString() }}" class="input font-mono"></x-field>
        <x-field :label="__('Anbar')" name="warehouse_id">
            <select name="warehouse_id" class="input"><option value="">{{ __('Bütün anbarlar') }}</option>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected($warehouseId === $w->id)>{{ $w->label() }}</option>@endforeach</select>
        </x-field>
        <x-field :label="__('Axtar')" name="q"><input name="q" value="{{ $q }}" placeholder="{{ __('Kod və ya ad…') }}" class="input"></x-field>
        <div class="flex gap-2">@if(request('low'))<input type="hidden" name="low" value="1">@endif<button class="btn btn-primary"><x-icon name="filter" class="size-4"/> {{ __('Göstər') }}</button>
            @if($qs !== ['date' => $date])<a href="{{ route('warehouse.stock') }}" class="btn btn-ghost">{{ __('Sıfırla') }}</a>@endif</div>
    </form>

    <section class="card overflow-hidden">
        @if($rows->isEmpty())
            <x-empty icon="layers" :title="__('Anbarda mal yoxdur')" :text="__('Mədaxil, açılış qalığı və ya satıcının fakturasından «Anbara qəbul et» ilə mal daxil edin.')"/>
        @else
            <div class="overflow-x-auto">
                <table class="table-g table-stack text-[13px]">
                    <thead><tr><th>{{ __('Məhsul') }}</th><th>{{ __('Anbar') }}</th><th class="!text-right">{{ __('Qalıq') }}</th><th class="!text-right">{{ __('Orta maya') }}</th><th class="!text-right">{{ __('Dəyər') }}</th></tr></thead>
                    <tbody>
                    @foreach($rows as $r)
                        <tr>
                            <td data-label="{{ __('Məhsul') }}"><a href="{{ route('warehouse.products.show', [$r['product'], 'warehouse_id' => $r['warehouse_id']]) }}" class="font-medium text-ink hover:text-brand-ink">{{ $r['product']->name }}</a>
                                <div class="text-[11px] text-muted font-mono">{{ $r['product']->code }}@if($r['product']->hs_code) · HS {{ $r['product']->hs_code }}@endif</div></td>
                            <td data-label="{{ __('Anbar') }}" class="text-xs">{{ $warehouses[$r['warehouse_id']]?->label() }}</td>
                            <td data-label="{{ __('Qalıq') }}" @class(['num font-semibold whitespace-nowrap', 'text-saffron' => $r['low']])>{{ num($r['qty'], 3) }} {{ $r['product']->uom }}@if($r['low'])<div class="text-[10px] font-normal">{{ __('az qalıb') }} (min {{ num($r['product']->min_qty, 3) }})</div>@endif</td>
                            <td data-label="{{ __('Orta maya') }}" class="num text-muted whitespace-nowrap">{{ rate_fmt($r['cost']) }}</td>
                            <td data-label="{{ __('Dəyər') }}" class="num font-semibold whitespace-nowrap">{{ money($r['value']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr class="bg-surface-2 font-semibold"><td class="px-4 py-3" colspan="4">{{ __('Cəmi') }}</td><td class="px-4 py-3 text-right font-mono">{{ money($total) }}</td></tr></tfoot>
                </table>
            </div>
        @endif
    </section>
</x-layouts.app>
