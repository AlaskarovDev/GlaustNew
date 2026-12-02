<nav class="flex gap-6 border-b border-line mb-6 overflow-x-auto" aria-label="{{ __('Satınalma') }}">
    @foreach([['purchasing.orders.index', __('Sifarişlər'), 'purchasing.orders.*'], ['purchasing.receipts.index', __('Alış qəbulları'), 'purchasing.receipts.*'], ['purchasing.allocations.index', __('Maliyyət dağıtımı'), 'purchasing.allocations.*']] as [$r, $l, $a])
        <a href="{{ route($r) }}" @class(['tab-link', 'is-active' => request()->routeIs($a)])>{{ $l }}</a>
    @endforeach
</nav>
