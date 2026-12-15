<x-layouts.app :title="$doc->doc_no">
    @php $count = $doc->type === 'count'; $priced = in_array($doc->type, ['receipt', 'opening'], true); @endphp
    <x-page-header :title="$doc->typeLabel().' № '.$doc->doc_no" icon="list" :back="route('warehouse.documents.index')"
        :subtitle="azdate($doc->date).' · '.$doc->warehouse?->label().($doc->toWarehouse ? ' → '.$doc->toWarehouse->label() : '')"/>

    @if($doc->isCancelled())
        <div class="card p-4 mb-5 border-danger/40 bg-danger-soft/40 text-sm"><x-icon name="alert" class="size-4 text-danger inline"/> {{ __('Ləğv edilib') }}: {{ azdate($doc->cancelled_at, true) }}@if($doc->cancel_reason) · {{ $doc->cancel_reason }}@endif — {{ __('hərəkətləri qalıqlara təsir etmir.') }}</div>
    @endif

    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
        <div class="card p-4"><div class="text-xs text-muted">{{ __('Anbar') }}</div><div class="font-semibold">{{ $doc->warehouse?->label() }}</div>
            @if($doc->toWarehouse)<div class="text-sm">→ {{ $doc->toWarehouse->label() }}</div><div class="text-[11px] text-muted">{{ __('qəbul') }}: {{ azdate($doc->received_date) }}@if($doc->received_date && $doc->received_date->gt($doc->date)) · {{ __('arada yolda') }}@endif</div>@endif</div>
        <div class="card p-4"><div class="text-xs text-muted">{{ __('Kontragent') }}</div><div class="font-semibold">{{ $doc->counterparty?->name ?? '—' }}</div>
            @if($doc->deal)<a href="{{ route('deals.show', $doc->deal) }}" class="text-sm text-brand-ink hover:underline">Sifariş {{ $doc->deal->code }}</a>@endif
            @if($doc->invoice)<a href="{{ route('invoices.show', $doc->invoice) }}" class="block text-sm text-brand-ink hover:underline">{{ __('Faktura') }} № {{ $doc->invoice->number }}</a>@endif</div>
        <div class="card p-4"><div class="text-xs text-muted">{{ __('Miqdar') }}</div><div class="text-xl font-semibold font-mono">{{ num($doc->total_qty, 3) }}</div></div>
        <div class="card p-4"><div class="text-xs text-muted">{{ __('Maya (AZN)') }}</div><div class="text-xl font-semibold font-mono">{{ money($doc->total_cost) }}</div>
            @if($doc->reason)<div class="text-[11px] text-muted">{{ __(\App\Models\StockDocument::WRITE_OFF_REASONS[$doc->reason] ?? $doc->reason) }}</div>@endif</div>
    </div>

    <section class="card overflow-hidden mb-6">
        <div class="overflow-x-auto"><table class="table-g text-[13px]">
            <thead><tr><th>N</th><th>{{ __('Məhsul') }}</th>
                @if($count)<th class="!text-right">{{ __('Sistemdə') }}</th><th class="!text-right">{{ __('Sayılan') }}</th><th class="!text-right">{{ __('Fərq') }}</th>@else<th class="!text-right">{{ __('Miqdar') }}</th>@endif
                @if($priced)<th class="!text-right">{{ __('Qiymət') }}</th>@endif
                <th class="!text-right">{{ __('Maya (AZN)') }}</th><th class="!text-right">{{ __('Cəmi (AZN)') }}</th></tr></thead>
            <tbody>
            @foreach($doc->lines as $l)
                <tr>
                    <td class="font-mono text-xs">{{ $l->row_no }}</td>
                    <td><a href="{{ route('warehouse.products.show', $l->product_id) }}" class="hover:text-brand-ink">{{ $l->product?->name }}</a><div class="text-[11px] text-muted font-mono">{{ $l->product?->code }}</div>@if($l->note)<div class="text-[11px] text-muted">{{ $l->note }}</div>@endif</td>
                    @if($count)
                        <td class="num text-muted">{{ num($l->system_qty, 3) }}</td><td class="num">{{ num($l->counted_qty, 3) }}</td>
                        <td @class(['num font-semibold', 'text-success' => $l->qty > 0, 'text-danger' => $l->qty < 0])>{{ $l->qty > 0 ? '+' : '' }}{{ num($l->qty, 3) }}</td>
                    @else
                        <td class="num font-semibold">{{ num($l->qty, 3) }} {{ $l->product?->uom }}</td>
                    @endif
                    @if($priced)<td class="num text-muted whitespace-nowrap">{{ rate_fmt($l->price) }} {{ $l->currency }}@if($l->currency && $l->currency !== 'AZN')<div class="text-[10px]">× {{ rate_fmt($l->rate) }} CBAR</div>@endif</td>@endif
                    <td class="num text-muted">{{ $l->unit_cost !== null ? rate_fmt($l->unit_cost) : '—' }}</td>
                    <td class="num font-semibold">{{ money(abs((float) $l->qty) * (float) $l->unit_cost) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </section>

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        <div class="card p-4 text-sm space-y-1">
            @if($doc->note)<div><span class="text-muted">{{ __('Qeyd') }}:</span> {{ $doc->note }}</div>@endif
            <div class="text-muted text-xs">{{ __('Yaradıb') }}: {{ $doc->creator?->name ?? '—' }} · {{ azdate($doc->created_at, true) }}</div>
        </div>
        @can('warehouse.delete')
            @unless($doc->isCancelled())
                <form method="POST" action="{{ route('warehouse.documents.cancel', $doc) }}" class="card p-4 flex flex-wrap items-end gap-3" data-confirm="{{ __('Sənəd ləğv edilsin? Onun hərəkətləri qalıqlardan çıxacaq.') }}" data-confirm-action="{{ __('Ləğv et') }}">
                    @csrf
                    <x-field :label="__('Ləğv səbəbi')" name="reason" class="flex-1 min-w-[200px]"><input name="reason" class="input" maxlength="255"></x-field>
                    <button class="btn btn-ghost text-danger hover:!bg-danger-soft"><x-icon name="x" class="size-4"/> {{ __('Sənədi ləğv et') }}</button>
                </form>
            @endunless
        @endcan
    </div>
</x-layouts.app>
