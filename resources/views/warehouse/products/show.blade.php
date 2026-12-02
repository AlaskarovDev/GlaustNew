<x-layouts.app :title="$product->name">
    <x-page-header :title="$product->name" icon="package" :back="route('warehouse.products.index')"
        :subtitle="collect([$product->code ? __('Kod').' '.$product->code : null, $product->hs_code ? 'HS '.$product->hs_code : null, $product->uom])->filter()->implode(' · ')">
        <x-slot:actions>
            @can('warehouse.update')<a href="{{ route('warehouse.products.edit', $product) }}" class="btn btn-secondary"><x-icon name="pencil" class="size-4"/> {{ __('Redaktə et') }}</a>@endcan
            @can('warehouse.delete')@if($card->isEmpty())<x-delete-form :action="route('warehouse.products.destroy', $product)" :label="__('Sil')" :message="__('Məhsul silinsin?')"/>@endif @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
        <div class="card p-4"><div class="text-xs text-muted">{{ __('Bütün anbarlarda') }}</div><div class="text-xl font-semibold font-mono">{{ num($byWarehouse->sum('qty'), 3) }} {{ $product->uom }}</div></div>
        <div class="card p-4"><div class="text-xs text-muted">{{ __('Orta maya (bu gün)') }}</div><div class="text-xl font-semibold font-mono">{{ rate_fmt($byWarehouse->first()['cost'] ?? ($card->last()['avg'] ?? 0)) }} ₼</div></div>
        <div class="card p-4 sm:col-span-2"><div class="text-xs text-muted mb-1">{{ __('Anbarlar üzrə') }}</div>
            @forelse($byWarehouse as $r)
                <div class="flex justify-between text-sm"><span>{{ $warehouses->firstWhere('id', $r['warehouse_id'])?->label() }}</span><span class="font-mono">{{ num($r['qty'], 3) }} · {{ money($r['value']) }}</span></div>
            @empty<div class="text-sm text-faint">—</div>@endforelse
        </div>
    </div>

    <section class="card overflow-hidden">
        <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 border-b border-line">
            <h2 class="text-sm font-semibold">{{ __('Mal kartı') }}</h2>
            <form method="GET" class="flex gap-2"><select name="warehouse_id" class="input" @change="$el.form.submit()" aria-label="{{ __('Anbar') }}"><option value="">{{ __('Bütün anbarlar') }}</option>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected($warehouseId === $w->id)>{{ $w->label() }}</option>@endforeach</select></form>
        </header>
        @if($card->isEmpty())
            <div class="px-5 py-8 text-sm text-muted text-center">{{ __('Hərəkət yoxdur.') }}</div>
        @else
            <div class="overflow-x-auto"><table class="table-g text-[13px]">
                <thead><tr><th>{{ __('Tarix') }}</th><th>{{ __('Sənəd') }}</th><th>{{ __('Anbar') }}</th><th class="!text-right">{{ __('Giriş') }}</th><th class="!text-right">{{ __('Çıxış') }}</th><th class="!text-right">{{ __('Anbarda qalıq') }}</th><th class="!text-right">{{ __('Cəmi qalıq') }}</th><th class="!text-right">{{ __('Orta maya') }}</th></tr></thead>
                <tbody>
                @foreach($card->reverse() as $c)
                    @php $m = $c['m']; $q = (float) $m->qty; @endphp
                    <tr>
                        <td class="font-mono text-xs whitespace-nowrap">{{ azdate($m->date) }}</td>
                        <td><a href="{{ route('warehouse.documents.show', $m->stock_document_id) }}" class="font-mono text-xs text-brand-ink hover:underline">{{ $m->document?->doc_no }}</a> <span class="text-[11px] text-muted">{{ $m->document?->typeLabel() }}</span></td>
                        <td class="text-xs">{{ $m->warehouse?->code }}</td>
                        <td class="num text-success">{{ $q > 0 ? num($q, 3) : '' }}@if($q > 0 && $m->unit_cost !== null)<div class="text-[10px] text-muted">× {{ rate_fmt($m->unit_cost) }}</div>@endif</td>
                        <td class="num text-danger">{{ $q < 0 ? num(-$q, 3) : '' }}</td>
                        <td class="num font-semibold">{{ num($c['wh'], 3) }}</td>
                        <td class="num text-muted">{{ num($c['all'], 3) }}</td>
                        <td class="num text-muted">{{ rate_fmt($c['avg']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
</x-layouts.app>
