<x-layouts.app :title="$order->doc_no">
    @php [$sl, $st] = \App\Models\PurchaseOrder::STATUSES[$status]; @endphp
    <x-page-header :title="__('Satınalma sifarişi').' № '.$order->doc_no" icon="send" :back="route('purchasing.orders.index')" :subtitle="$order->counterparty?->name.' · '.azdate($order->date)">
        <x-slot:actions>
            @if(in_array($status, ['open', 'partial'], true))
                @can('purchasing.create')<a href="{{ route('purchasing.receipts.create', ['order' => $order->id]) }}" class="btn btn-primary"><x-icon name="inbox" class="size-4"/> {{ __('Malı qəbul et') }}</a>@endcan
            @endif
            @can('purchasing.update')
                @if($status !== 'cancelled' && $status !== 'received')
                    <form method="POST" action="{{ route('purchasing.orders.close', $order) }}">@csrf<button class="btn btn-secondary">{{ $order->closed_at ? __('Yenidən aç') : __('Sifarişi bağla') }}</button></form>
                @endif
                @if($status === 'open')
                    <form method="POST" action="{{ route('purchasing.orders.close', $order) }}" data-confirm="{{ __('Sifariş ləğv edilsin?') }}" data-confirm-action="{{ __('Ləğv et') }}">@csrf<input type="hidden" name="action" value="cancel"><button class="btn btn-ghost text-danger">{{ __('Ləğv et') }}</button></form>
                @endif
            @endcan
        </x-slot:actions>
    </x-page-header>
    <div class="flex flex-wrap gap-2 -mt-3 mb-6"><span class="badge badge-{{ $st }}">{{ __($sl) }}</span>
        @if($order->expected_date)<span class="badge badge-slate">{{ __('Gözlənilir') }}: {{ azdate($order->expected_date) }}</span>@endif
        @if($order->warehouse)<span class="badge badge-slate">{{ $order->warehouse->label() }}</span>@endif
        @if($order->deal)<a href="{{ route('deals.show', $order->deal) }}" class="badge badge-teal">Sifariş {{ $order->deal->code }}</a>@endif</div>

    <section class="card overflow-hidden mb-6">
        <div class="overflow-x-auto"><table class="table-g text-[13px]">
            <thead><tr><th>N</th><th>{{ __('Məhsul') }}</th><th class="!text-right">{{ __('Sifariş') }}</th><th class="!text-right">{{ __('Qəbul edilib') }}</th><th class="!text-right">{{ __('Qalır') }}</th><th class="!text-right">{{ __('Qiymət') }}</th><th class="!text-right">{{ __('Məbləğ') }}</th></tr></thead>
            <tbody>
            @foreach($order->lines as $l)
                @php $g = $got[$l->id] ?? 0; $left = max(0, (float) $l->qty - $g); @endphp
                <tr><td class="font-mono text-xs">{{ $l->row_no }}</td><td>{{ $l->product?->label() }}</td><td class="num">{{ num($l->qty, 3) }}</td>
                    <td @class(['num', 'text-success' => $g > 0])>{{ num($g, 3) }}</td><td @class(['num font-semibold', 'text-saffron' => $left > 0.0005])>{{ num($left, 3) }}</td>
                    <td class="num text-muted">{{ rate_fmt($l->price) }}</td><td class="num font-semibold">{{ money($l->amount, $order->currency) }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr class="bg-surface-2 font-semibold"><td colspan="6" class="px-4 py-3">{{ __('Cəmi') }}</td><td class="px-4 py-3 text-right font-mono">{{ money($order->total_amount, $order->currency) }}</td></tr></tfoot>
        </table></div>
    </section>

    <section class="card overflow-hidden">
        <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('Bu sifarişə qəbullar') }}</h2></header>
        @forelse($order->receipts as $r)
            <a href="{{ route('purchasing.receipts.show', $r) }}" @class(['flex justify-between gap-3 px-5 py-2.5 border-b border-line text-sm hover:bg-surface-2', 'opacity-50' => $r->cancelled_at])>
                <span><span class="font-mono">{{ $r->doc_no }}</span> · {{ azdate($r->date) }}@if($r->supplier_invoice_no) · {{ $r->supplier_invoice_no }}@endif @if($r->cancelled_at)<span class="text-danger"> · {{ __('ləğv edilib') }}</span>@endif</span>
                <span class="font-mono">{{ money($r->goods_amount, $r->currency) }}</span></a>
        @empty<p class="px-5 py-4 text-sm text-muted">{{ __('Hələ qəbul yoxdur.') }}</p>@endforelse
    </section>
</x-layouts.app>
