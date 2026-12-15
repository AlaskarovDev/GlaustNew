<x-layouts.app :title="__('Anbar sənədləri')">
    <x-page-header :title="__('Anbar sənədləri')" icon="list" :subtitle="__('Mədaxil, məxaric, transfer, açılış, sayım, silinmə və sərf — hər biri anbar qalığını dəyişir')">
        <x-slot:actions>@include('warehouse._new')</x-slot:actions>
    </x-page-header>
    @include('warehouse._tabs')
    <form method="GET" class="card p-4 mb-4 grid sm:grid-cols-2 lg:grid-cols-[200px_200px_150px_150px_minmax(0,1fr)_auto] gap-3 items-end">
        <x-field :label="__('Növ')" name="type"><select name="type" class="input"><option value="">{{ __('Hamısı') }}</option>@foreach(\App\Models\StockDocument::TYPES as $t => [$l])<option value="{{ $t }}" @selected(($filters['type'] ?? null) === $t)>{{ __($l) }}</option>@endforeach</select></x-field>
        <x-field :label="__('Anbar')" name="warehouse_id"><select name="warehouse_id" class="input"><option value="">{{ __('Hamısı') }}</option>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected((string) ($filters['warehouse_id'] ?? '') === (string) $w->id)>{{ $w->label() }}</option>@endforeach</select></x-field>
        <x-field :label="__('Başlanğıc')" name="from"><input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="input"></x-field>
        <x-field :label="__('Son')" name="to"><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="input"></x-field>
        <x-field :label="__('Axtar')" name="q"><input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Nömrə və ya qeyd…') }}" class="input"></x-field>
        <button class="btn btn-primary"><x-icon name="filter" class="size-4"/> {{ __('Göstər') }}</button>
    </form>
    <section class="card overflow-hidden">
        @if($docs->isEmpty())
            <x-empty icon="list" :title="__('Sənəd yoxdur')" :text="__('«Yeni sənəd» ilə mədaxil, açılış və ya başqa sənəd yaradın.')"/>
        @else
            <div class="overflow-x-auto"><table class="table-g table-stack text-[13px]">
                <thead><tr><th>{{ __('Tarix') }}</th><th>{{ __('Sənəd') }}</th><th>{{ __('Anbar') }}</th><th>{{ __('Kontragent / sifariş') }}</th><th class="!text-right">{{ __('Miqdar') }}</th><th class="!text-right">{{ __('Maya (AZN)') }}</th></tr></thead>
                <tbody>
                @foreach($docs as $d)
                    <tr @class(['opacity-50' => $d->isCancelled()])>
                        <td data-label="{{ __('Tarix') }}" class="font-mono text-xs whitespace-nowrap">{{ azdate($d->date) }}</td>
                        <td data-label="{{ __('Sənəd') }}"><a href="{{ route('warehouse.documents.show', $d) }}" class="font-mono font-medium text-ink hover:text-brand-ink">{{ $d->doc_no }}</a>
                            <div class="text-[11px] text-muted">{{ $d->typeLabel() }}@if($d->isCancelled()) · <span class="text-danger">{{ __('ləğv edilib') }}</span>@endif</div></td>
                        <td data-label="{{ __('Anbar') }}" class="text-xs">{{ $d->warehouse?->code }}@if($d->toWarehouse) → {{ $d->toWarehouse->code }}@endif</td>
                        <td data-label="{{ __('Kontragent / sifariş') }}" class="text-xs">{{ $d->counterparty?->name }}@if($d->deal)<div><a href="{{ route('deals.show', $d->deal) }}" class="text-brand-ink hover:underline">{{ $d->deal->code }}</a></div>@endif</td>
                        <td data-label="{{ __('Miqdar') }}" class="num">{{ num($d->total_qty, 3) }}</td>
                        <td data-label="{{ __('Maya (AZN)') }}" class="num font-semibold">{{ money($d->total_cost) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="px-4 py-3 border-t border-line">{{ $docs->links() }}</div>
        @endif
    </section>
</x-layouts.app>
