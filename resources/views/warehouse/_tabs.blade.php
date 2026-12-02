<nav class="flex gap-6 border-b border-line mb-6 overflow-x-auto" aria-label="{{ __('Anbar') }}">
    @foreach([['warehouse.stock', __('Qalıqlar'), 'warehouse.stock'], ['warehouse.documents.index', __('Sənədlər'), 'warehouse.documents.*'], ['warehouse.products.index', __('Məhsullar'), 'warehouse.products.*'], ['warehouse.warehouses.index', __('Anbarlar'), 'warehouse.warehouses.*']] as [$r, $l, $a])
        <a href="{{ route($r) }}" @class(['tab-link', 'is-active' => request()->routeIs($a)])>{{ $l }}</a>
    @endforeach
</nav>
