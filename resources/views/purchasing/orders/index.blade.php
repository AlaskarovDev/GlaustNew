<x-layouts.app :title="__('Satınalma sifarişləri')">
    <x-page-header :title="__('Satınalma sifarişləri')" icon="send" :subtitle="__('Satıcıya sifariş: nə, nə qədər, hansı qiymətə — qəbul edildikcə vəziyyəti özü dəyişir')">
        <x-slot:actions>@can('purchasing.create')<a href="{{ route('purchasing.orders.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4"/> {{ __('Yeni sifariş') }}</a>@endcan</x-slot:actions>
    </x-page-header>
    @include('purchasing._tabs')
    <section class="card overflow-hidden">
        @if($orders->isEmpty())
            <x-empty icon="send" :title="__('Sifariş yoxdur')" :text="__('Satıcıya ilk sifarişi yaradın.')"/>
        @else
            <div class="overflow-x-auto"><table class="table-g table-stack text-[13px]">
                <thead><tr><th>{{ __('Sifariş') }}</th><th>{{ __('Satıcı') }}</th><th>{{ __('Gözlənilir') }}</th><th class="!text-right">{{ __('Məbləğ') }}</th><th>{{ __('Vəziyyət') }}</th></tr></thead>
                <tbody>
                @foreach($orders as $o)
                    @php [$sl, $st] = \App\Models\PurchaseOrder::STATUSES[$o->status()]; @endphp
                    <tr>
                        <td data-label="{{ __('Sifariş') }}"><a href="{{ route('purchasing.orders.show', $o) }}" class="font-mono font-medium text-ink hover:text-brand-ink">{{ $o->doc_no }}</a><div class="text-[11px] text-muted">{{ azdate($o->date) }}@if($o->deal) · {{ $o->deal->code }}@endif</div></td>
                        <td data-label="{{ __('Satıcı') }}">{{ $o->counterparty?->name }}</td>
                        <td data-label="{{ __('Gözlənilir') }}" class="font-mono text-xs">{{ $o->expected_date ? azdate($o->expected_date) : '—' }}</td>
                        <td data-label="{{ __('Məbləğ') }}" class="num font-semibold">{{ money($o->total_amount, $o->currency) }}</td>
                        <td data-label="{{ __('Vəziyyət') }}"><span class="badge badge-{{ $st }}">{{ __($sl) }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="px-4 py-3 border-t border-line">{{ $orders->links() }}</div>
        @endif
    </section>
</x-layouts.app>
