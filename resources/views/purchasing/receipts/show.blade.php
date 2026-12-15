<x-layouts.app :title="$r->doc_no">
    <x-page-header :title="__('Alış qəbulu').' № '.$r->doc_no" icon="inbox" :back="route('purchasing.receipts.index')"
        :subtitle="$r->counterparty?->name.' · '.azdate($r->date).' · '.$r->warehouse?->label()">
        <x-slot:actions>
            @if(! $r->cancelled_at)
                @can('purchasing.create')<a href="{{ route('purchasing.allocations.create', ['receipt' => $r->id]) }}" class="btn btn-primary"><x-icon name="pie" class="size-4"/> {{ __('Xərc əlavə et və böl') }}</a>@endcan
            @endif
            @if($r->stockDocument)<a href="{{ route('warehouse.documents.show', $r->stockDocument) }}" class="btn btn-secondary"><x-icon name="layers" class="size-4"/> {{ $r->stockDocument->doc_no }}</a>@endif
        </x-slot:actions>
    </x-page-header>
    @if($r->cancelled_at)<div class="card p-4 mb-5 border-danger/40 bg-danger-soft/40 text-sm">{{ __('Ləğv edilib') }} · {{ azdate($r->cancelled_at, true) }}@if($r->cancel_reason) · {{ $r->cancel_reason }}@endif</div>@endif

    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
        <div class="card p-4"><div class="text-xs text-muted">{{ __('Mal (faktura)') }}</div><div class="text-xl font-semibold font-mono">{{ money($r->goods_amount, $r->currency) }}</div>
            <div class="text-[11px] text-muted">@if($r->currency !== 'AZN')× {{ rate_fmt($r->rate) }} CBAR = @endif{{ money($r->goods_azn) }}</div></div>
        <div class="card p-4"><div class="text-xs text-muted">{{ __('Bölünmüş xərclər') }}</div><div class="text-xl font-semibold font-mono">{{ money($r->extra_azn) }}</div>
            <div class="text-[11px] text-muted">{{ $r->goods_azn > 0 ? num($r->extra_azn / $r->goods_azn * 100, 1).'% '.__('mal dəyərinin') : '' }}</div></div>
        <div class="card p-4"><div class="text-xs text-muted">{{ __('Tam maya (AZN)') }}</div><div class="text-xl font-semibold font-mono text-brand-ink">{{ money($r->totalCostAzn()) }}</div></div>
        <div class="card p-4 text-sm"><div class="text-xs text-muted">{{ __('Sənədlər') }}</div>
            @if($r->supplier_invoice_no)<div>{{ __('Faktura') }} {{ $r->supplier_invoice_no }}@if($r->supplier_invoice_date) · {{ azdate($r->supplier_invoice_date) }}@endif</div>@endif
            @if($r->order)<a href="{{ route('purchasing.orders.show', $r->order) }}" class="block text-brand-ink hover:underline">{{ __('Sifariş') }} {{ $r->order->doc_no }}</a>@endif
            @if($r->deal)<a href="{{ route('deals.show', $r->deal) }}" class="block text-brand-ink hover:underline">Sifariş {{ $r->deal->code }}</a>@endif</div>
    </div>

    <section class="card overflow-hidden mb-6">
        <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('Malların mayası') }}</h2></header>
        <div class="overflow-x-auto"><table class="table-g text-[13px]">
            <thead><tr><th>N</th><th>{{ __('Məhsul') }}</th><th class="!text-right">{{ __('Miqdar') }}</th><th class="!text-right">{{ __('Qiymət') }}</th><th class="!text-right">{{ __('Mal (AZN)') }}</th><th class="!text-right">{{ __('Xərc payı (AZN)') }}</th><th class="!text-right">{{ __('Tam maya') }}</th><th class="!text-right">{{ __('Vahid maya') }}</th></tr></thead>
            <tbody>
            @foreach($r->lines as $l)
                <tr><td class="font-mono text-xs">{{ $l->row_no }}</td><td>{{ $l->product?->label() }}@if($l->weight_kg)<div class="text-[11px] text-muted">{{ num($l->weight_kg, 3) }} kq</div>@endif</td>
                    <td class="num">{{ num($l->qty, 3) }}</td><td class="num text-muted">{{ rate_fmt($l->price) }} {{ $r->currency }}</td><td class="num">{{ money($l->amount_azn) }}</td>
                    <td @class(['num', 'text-faint' => (float) $l->extra_azn == 0])>{{ money($l->extra_azn) }}</td><td class="num font-semibold">{{ money((float) $l->amount_azn + (float) $l->extra_azn) }}</td>
                    <td class="num font-semibold text-brand-ink">{{ rate_fmt($l->unit_cost_azn) }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr class="bg-surface-2 font-semibold"><td colspan="4" class="px-4 py-3">{{ __('Cəmi') }}</td><td class="px-4 py-3 text-right font-mono">{{ money($r->goods_azn) }}</td><td class="px-4 py-3 text-right font-mono">{{ money($r->extra_azn) }}</td><td class="px-4 py-3 text-right font-mono">{{ money($r->totalCostAzn()) }}</td><td></td></tr></tfoot>
        </table></div>
    </section>

    <div class="grid lg:grid-cols-2 gap-6 items-start">
        <section class="card overflow-hidden">
            <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('Bu qəbula bölünən xərclər') }}</h2></header>
            @forelse($allocations as $a)
                <a href="{{ route('purchasing.allocations.show', $a) }}" @class(['block px-5 py-2.5 border-b border-line text-sm hover:bg-surface-2', 'opacity-50' => $a->cancelled_at])>
                    <div class="flex justify-between gap-3"><span class="font-mono">{{ $a->doc_no }} · {{ azdate($a->date) }}</span><span class="font-mono">{{ money($shares->where('cost_allocation_id', $a->id)->sum('share_azn')) }}</span></div>
                    <div class="text-[11px] text-muted">{{ $a->costs->map(fn ($c) => __(\App\Models\CostAllocation::KINDS[$c->kind] ?? $c->kind))->unique()->implode(', ') }} · {{ __(\App\Models\CostAllocation::METHODS[$a->method]) }}@if($a->cancelled_at) · <span class="text-danger">{{ __('ləğv edilib') }}</span>@endif</div></a>
            @empty<p class="px-5 py-4 text-sm text-muted">{{ __('Hələ xərc bölünməyib.') }}</p>@endforelse
        </section>
        @can('purchasing.delete')@unless($r->cancelled_at)
            <form method="POST" action="{{ route('purchasing.receipts.cancel', $r) }}" class="card p-4 flex flex-wrap items-end gap-3" data-confirm="{{ __('Qəbul ləğv edilsin? Mal anbardan çıxacaq.') }}" data-confirm-action="{{ __('Ləğv et') }}">
                @csrf
                <x-field :label="__('Ləğv səbəbi')" name="reason" class="flex-1 min-w-[200px]"><input name="reason" class="input" maxlength="255"></x-field>
                <button class="btn btn-ghost text-danger hover:!bg-danger-soft"><x-icon name="x" class="size-4"/> {{ __('Qəbulu ləğv et') }}</button>
                @error('cancel')<p class="field-error w-full">{{ $message }}</p>@enderror @error('lines')<p class="field-error w-full">{{ $message }}</p>@enderror
            </form>
        @endunless @endcan
    </div>
</x-layouts.app>
