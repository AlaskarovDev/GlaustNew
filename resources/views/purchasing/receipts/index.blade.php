<x-layouts.app :title="__('Alış qəbulları')">
    <x-page-header :title="__('Alış qəbulları')" icon="inbox" :subtitle="__('Satıcıdan gələn mal anbara daxil olur — maya: qiymət × CBAR + bölünmüş xərclər')">
        <x-slot:actions>@can('purchasing.create')<a href="{{ route('purchasing.receipts.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4"/> {{ __('Yeni qəbul') }}</a>@endcan</x-slot:actions>
    </x-page-header>
    @include('purchasing._tabs')
    <section class="card overflow-hidden">
        @if($receipts->isEmpty())
            <x-empty icon="inbox" :title="__('Alış qəbulu yoxdur')" :text="__('Sifarişdən «Malı qəbul et» və ya birbaşa yeni qəbul yaradın.')"/>
        @else
            <div class="overflow-x-auto"><table class="table-g table-stack text-[13px]">
                <thead><tr><th>{{ __('Qəbul') }}</th><th>{{ __('Satıcı') }}</th><th>{{ __('Anbar') }}</th><th class="!text-right">{{ __('Mal') }}</th><th class="!text-right">{{ __('Xərclər (AZN)') }}</th><th class="!text-right">{{ __('Maya (AZN)') }}</th></tr></thead>
                <tbody>
                @foreach($receipts as $r)
                    <tr @class(['opacity-50' => $r->cancelled_at])>
                        <td data-label="{{ __('Qəbul') }}"><a href="{{ route('purchasing.receipts.show', $r) }}" class="font-mono font-medium text-ink hover:text-brand-ink">{{ $r->doc_no }}</a>
                            <div class="text-[11px] text-muted">{{ azdate($r->date) }}@if($r->supplier_invoice_no) · {{ $r->supplier_invoice_no }}@endif @if($r->order) · {{ $r->order->doc_no }}@endif @if($r->cancelled_at)<span class="text-danger"> · {{ __('ləğv edilib') }}</span>@endif</div></td>
                        <td data-label="{{ __('Satıcı') }}">{{ $r->counterparty?->name }}</td>
                        <td data-label="{{ __('Anbar') }}" class="text-xs">{{ $r->warehouse?->code }}</td>
                        <td data-label="{{ __('Mal') }}" class="num">{{ money($r->goods_amount, $r->currency) }}</td>
                        <td data-label="{{ __('Xərclər (AZN)') }}" @class(['num', 'text-faint' => (float) $r->extra_azn == 0])>{{ money($r->extra_azn) }}</td>
                        <td data-label="{{ __('Maya (AZN)') }}" class="num font-semibold">{{ money($r->totalCostAzn()) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="px-4 py-3 border-t border-line">{{ $receipts->links() }}</div>
        @endif
    </section>
</x-layouts.app>
