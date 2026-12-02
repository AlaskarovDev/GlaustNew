<x-layouts.app :title="__('Anbarlar')">
    <x-page-header :title="__('Anbarlar')" icon="building" :subtitle="__('Şirkətin anbarları: əsas, regional, tranzit, gömrük, karantin')"/>
    @include('warehouse._tabs')
    <div class="grid xl:grid-cols-[minmax(0,1fr)_360px] gap-6 items-start">
        <section class="card overflow-hidden">
            @if($warehouses->isEmpty())
                <x-empty icon="building" :title="__('Anbar yoxdur')" :text="__('Sağdakı formadan ilk anbarı əlavə edin.')"/>
            @else
                <table class="table-g table-stack text-[13px]">
                    <thead><tr><th>{{ __('Anbar') }}</th><th>{{ __('Növ') }}</th><th>{{ __('Məsul şəxs') }}</th><th class="!text-right">{{ __('Mal') }}</th><th class="w-24"></th></tr></thead>
                    <tbody>
                    @foreach($warehouses as $w)
                        <tr @class(['opacity-60' => ! $w->is_active, 'bg-brand-soft/40' => $editing->exists && $editing->id === $w->id])>
                            <td data-label="{{ __('Anbar') }}"><a href="{{ route('warehouse.stock', ['warehouse_id' => $w->id]) }}" class="font-medium text-ink hover:text-brand-ink">{{ $w->name }}</a>
                                <div class="text-[11px] text-muted"><span class="font-mono">{{ $w->code }}</span>@if($w->address) · {{ $w->address }}@endif @unless($w->is_active)· {{ __('deaktiv') }}@endunless</div></td>
                            <td data-label="{{ __('Növ') }}" class="text-xs">{{ __(\App\Models\Warehouse::TYPES[$w->type] ?? $w->type) }}</td>
                            <td data-label="{{ __('Məsul şəxs') }}" class="text-xs">{{ $w->responsible ?: '—' }}</td>
                            <td data-label="{{ __('Mal') }}" class="num whitespace-nowrap">@if($s = $stock[$w->id] ?? null){{ money($s['value']) }}<div class="text-[11px] text-muted">{{ $s['items'] }} {{ __('məhsul') }}</div>@else<span class="text-faint">—</span>@endif</td>
                            <td class="text-right whitespace-nowrap">
                                @can('warehouse.update')<a href="{{ route('warehouse.warehouses.edit', $w) }}" class="btn btn-ghost btn-icon btn-sm" aria-label="{{ __('Redaktə et') }}"><x-icon name="pencil" class="size-4"/></a>@endcan
                                @can('warehouse.delete')<x-delete-form :action="route('warehouse.warehouses.destroy', $w)" label="" :message="__('Anbar silinsin?')"/>@endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </section>
        @can($editing->exists ? 'warehouse.update' : 'warehouse.create')
            <form method="POST" action="{{ $editing->exists ? route('warehouse.warehouses.update', $editing) : route('warehouse.warehouses.store') }}" class="card p-5 space-y-4">
                @csrf @if($editing->exists) @method('PUT') @endif
                <div class="flex items-center justify-between"><h2 class="text-sm font-semibold">{{ $editing->exists ? __('Anbarı redaktə et') : __('Yeni anbar') }}</h2>
                    @if($editing->exists)<a href="{{ route('warehouse.warehouses.index') }}" class="text-xs text-muted hover:text-ink">{{ __('Ləğv et') }}</a>@endif</div>
                <div class="grid grid-cols-[110px_minmax(0,1fr)] gap-3">
                    <x-input name="code" :label="__('Kod')" :value="$editing->code" required maxlength="16" placeholder="A1"/>
                    <x-input name="name" :label="__('Ad')" :value="$editing->name" required/>
                </div>
                <x-select name="type" :label="__('Növ')" :options="collect(\App\Models\Warehouse::TYPES)->map(fn ($l) => __($l))->all()" :value="$editing->type" required/>
                <x-input name="address" :label="__('Ünvan')" :value="$editing->address"/>
                <x-input name="responsible" :label="__('Məsul şəxs')" :value="$editing->responsible"/>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing->is_active))> {{ __('Aktiv') }}</label>
                <button class="btn btn-primary w-full"><x-icon name="check" class="size-4"/> {{ $editing->exists ? __('Yadda saxla') : __('Əlavə et') }}</button>
            </form>
        @endcan
    </div>
</x-layouts.app>
