<x-layouts.app :title="$a->doc_no">
    <x-page-header :title="__('Maliyyət dağıtımı').' № '.$a->doc_no" icon="pie" :back="route('purchasing.allocations.index')"
        :subtitle="azdate($a->date).' · '.__(\App\Models\CostAllocation::METHODS[$a->method]).' · '.money($a->total_azn)"/>
    @if($a->cancelled_at)<div class="card p-4 mb-5 border-danger/40 bg-danger-soft/40 text-sm">{{ __('Ləğv edilib') }} · {{ azdate($a->cancelled_at, true) }}@if($a->cancel_reason) · {{ $a->cancel_reason }}@endif — {{ __('mayaya təsir etmir.') }}</div>@endif

    <div class="grid lg:grid-cols-[minmax(0,1fr)_380px] gap-6 items-start mb-6">
        <section class="card overflow-hidden">
            <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('Xərclər') }}</h2></header>
            <table class="table-g text-[13px]">
                <thead><tr><th>{{ __('Növ') }}</th><th>{{ __('Sənəd / kimdən') }}</th><th class="!text-right">{{ __('Məbləğ') }}</th><th class="!text-right">AZN</th></tr></thead>
                <tbody>
                @foreach($a->costs as $c)
                    <tr><td>{{ __(\App\Models\CostAllocation::KINDS[$c->kind] ?? $c->kind) }}</td><td class="text-xs">@if($c->expense)<a href="{{ route('expenses.edit', $c->expense) }}" class="text-brand-ink hover:underline">{{ $c->description }}</a>@else{{ $c->description }}@endif @if($c->counterparty)<div class="text-muted">{{ $c->counterparty->name }}</div>@endif</td>
                        <td class="num">{{ money($c->amount, $c->currency) }}@if($c->currency !== 'AZN')<div class="text-[10px] text-muted">× {{ rate_fmt($c->rate) }} CBAR</div>@endif</td><td class="num font-semibold">{{ money($c->amount_azn) }}</td></tr>
                @endforeach
                </tbody>
                <tfoot><tr class="bg-surface-2 font-semibold"><td colspan="3" class="px-4 py-3">{{ __('Cəmi') }}</td><td class="px-4 py-3 text-right font-mono">{{ money($a->total_azn) }}</td></tr></tfoot>
            </table>
        </section>
        @can('purchasing.delete')@unless($a->cancelled_at)
            <form method="POST" action="{{ route('purchasing.allocations.cancel', $a) }}" class="card p-4 space-y-3" data-confirm="{{ __('Dağıtım ləğv edilsin? Malların mayası geri qayıdacaq.') }}" data-confirm-action="{{ __('Ləğv et') }}">
                @csrf
                <x-field :label="__('Ləğv səbəbi')" name="reason"><input name="reason" class="input" maxlength="255"></x-field>
                <button class="btn btn-ghost text-danger hover:!bg-danger-soft w-full"><x-icon name="x" class="size-4"/> {{ __('Dağıtımı ləğv et') }}</button>
            </form>
        @endunless @endcan
    </div>

    <section class="card overflow-hidden">
        <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('Mallara bölünmə') }}</h2></header>
        <div class="overflow-x-auto"><table class="table-g text-[13px]">
            <thead><tr><th>{{ __('Qəbul') }}</th><th>{{ __('Məhsul') }}</th><th class="!text-right">{{ __('Əsas') }}</th><th class="!text-right">%</th><th class="!text-right">{{ __('Pay (AZN)') }}</th><th class="!text-right">{{ __('Vahidə düşən') }}</th><th class="!text-right">{{ __('İndiki vahid maya') }}</th></tr></thead>
            <tbody>
            @php $sumBase = max((float) $a->lines->sum('base'), 0.0001); @endphp
            @foreach($a->lines as $l)
                @php $rl = $l->receiptLine; @endphp
                <tr><td><a href="{{ route('purchasing.receipts.show', $rl->purchase_receipt_id) }}" class="font-mono text-xs text-brand-ink hover:underline">{{ $rl->receipt?->doc_no }}</a></td>
                    <td>{{ $rl->product?->label() }}</td><td class="num text-muted">{{ num($l->base, $a->method === 'value' ? 2 : 3) }}</td><td class="num text-muted">{{ num($l->base / $sumBase * 100, 1) }}</td>
                    <td class="num font-semibold">{{ money($l->share_azn) }}</td><td class="num">{{ rate_fmt((float) $l->share_azn / max((float) $rl->qty, 0.0005)) }}</td><td class="num text-brand-ink">{{ rate_fmt($rl->unit_cost_azn) }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </section>
</x-layouts.app>
