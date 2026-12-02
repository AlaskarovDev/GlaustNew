<x-layouts.app :title="__('Maliyyət dağıtımı')">
    <x-page-header :title="__('Maliyyət dağıtımı')" icon="pie" :subtitle="__('Daşınma, gömrük, sığorta və digər xərclər alış qəbullarının mallarına bölünür — malın mayası və anbarın orta mayası artır')">
        <x-slot:actions>@can('purchasing.create')<a href="{{ route('purchasing.allocations.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4"/> {{ __('Yeni dağıtım') }}</a>@endcan</x-slot:actions>
    </x-page-header>
    @include('purchasing._tabs')
    <section class="card overflow-hidden">
        @if($allocations->isEmpty())
            <x-empty icon="pie" :title="__('Dağıtım yoxdur')" :text="__('Alış qəbulunun səhifəsindən «Xərc əlavə et və böl» ilə başlayın.')"/>
        @else
            <div class="overflow-x-auto"><table class="table-g table-stack text-[13px]">
                <thead><tr><th>{{ __('Sənəd') }}</th><th>{{ __('Xərclər') }}</th><th>{{ __('Qəbullar') }}</th><th>{{ __('Üsul') }}</th><th class="!text-right">{{ __('Cəmi (AZN)') }}</th></tr></thead>
                <tbody>
                @foreach($allocations as $a)
                    <tr @class(['opacity-50' => $a->cancelled_at])>
                        <td data-label="{{ __('Sənəd') }}"><a href="{{ route('purchasing.allocations.show', $a) }}" class="font-mono font-medium text-ink hover:text-brand-ink">{{ $a->doc_no }}</a><div class="text-[11px] text-muted">{{ azdate($a->date) }}@if($a->cancelled_at)<span class="text-danger"> · {{ __('ləğv edilib') }}</span>@endif</div></td>
                        <td data-label="{{ __('Xərclər') }}" class="text-xs">{{ $a->costs->map(fn ($c) => __(\App\Models\CostAllocation::KINDS[$c->kind] ?? $c->kind))->unique()->implode(', ') }}</td>
                        <td data-label="{{ __('Qəbullar') }}" class="text-xs font-mono">{{ $a->lines->map(fn ($l) => $l->receiptLine?->receipt?->doc_no)->filter()->unique()->implode(', ') }}</td>
                        <td data-label="{{ __('Üsul') }}" class="text-xs">{{ __(\App\Models\CostAllocation::METHODS[$a->method]) }}</td>
                        <td data-label="{{ __('Cəmi (AZN)') }}" class="num font-semibold">{{ money($a->total_azn) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="px-4 py-3 border-t border-line">{{ $allocations->links() }}</div>
        @endif
    </section>
</x-layouts.app>
