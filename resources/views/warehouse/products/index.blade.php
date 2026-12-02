<x-layouts.app :title="__('Məhsullar')">
    <x-page-header :title="__('Məhsullar')" icon="package" :subtitle="__('Anbarda saxlanan mallar — kod satıcının fakturasındakı Product Code-dur; fakturadan qəbulda yeni mallar özü əlavə olunur')">
        <x-slot:actions>@can('warehouse.create')<a href="{{ route('warehouse.products.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4"/> {{ __('Məhsul əlavə et') }}</a>@endcan</x-slot:actions>
    </x-page-header>
    @include('warehouse._tabs')
    <form method="GET" class="card p-4 mb-4 flex gap-2"><input name="q" value="{{ $q }}" placeholder="{{ __('Kod, ad və ya HS kod…') }}" class="input flex-1 min-w-0" aria-label="{{ __('Axtar') }}"><button class="btn btn-primary btn-icon" aria-label="{{ __('Axtar') }}"><x-icon name="search" class="size-4"/></button></form>
    <section class="card overflow-hidden">
        @if($products->isEmpty())
            <x-empty icon="package" :title="__('Məhsul yoxdur')" :text="__('Məhsul əlavə edin və ya satıcının fakturasından anbara qəbul edin.')"/>
        @else
            <div class="overflow-x-auto"><table class="table-g table-stack text-[13px]">
                <thead><tr><th>{{ __('Kod') }}</th><th>{{ __('Məhsul') }}</th><th>HS</th><th>{{ __('Vahid') }}</th><th class="!text-right">{{ __('Bütün anbarlarda') }}</th><th class="!text-right">{{ __('Minimum') }}</th></tr></thead>
                <tbody>
                @foreach($products as $p)
                    @php $have = (float) ($onHand[$p->id] ?? 0); @endphp
                    <tr @class(['opacity-60' => ! $p->is_active])>
                        <td data-label="{{ __('Kod') }}" class="font-mono text-xs whitespace-nowrap">{{ $p->code ?: '—' }}</td>
                        <td data-label="{{ __('Məhsul') }}"><a href="{{ route('warehouse.products.show', $p) }}" class="font-medium text-ink hover:text-brand-ink">{{ $p->name }}</a></td>
                        <td data-label="HS" class="font-mono text-xs">{{ $p->hs_code }}</td>
                        <td data-label="{{ __('Vahid') }}" class="text-xs">{{ $p->uom }}</td>
                        <td data-label="{{ __('Bütün anbarlarda') }}" @class(['num font-semibold', 'text-saffron' => $p->min_qty !== null && $have <= (float) $p->min_qty, 'text-faint' => abs($have) < 0.0005])>{{ abs($have) < 0.0005 ? '—' : num($have, 3) }}</td>
                        <td data-label="{{ __('Minimum') }}" class="num text-muted">{{ $p->min_qty !== null ? num($p->min_qty, 3) : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="px-4 py-3 border-t border-line">{{ $products->links() }}</div>
        @endif
    </section>
</x-layouts.app>
