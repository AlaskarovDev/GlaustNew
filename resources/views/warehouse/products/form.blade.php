<x-layouts.app :title="$product->exists ? __('Məhsulu redaktə et') : __('Yeni məhsul')">
    <x-page-header :title="$product->exists ? __('Məhsulu redaktə et') : __('Yeni məhsul')" icon="package" :back="$product->exists ? route('warehouse.products.show', $product) : route('warehouse.products.index')"/>
    <form method="POST" action="{{ $product->exists ? route('warehouse.products.update', $product) : route('warehouse.products.store') }}" class="card p-6 space-y-4 max-w-2xl">
        @csrf @if($product->exists) @method('PUT') @endif
        <div class="grid sm:grid-cols-[200px_minmax(0,1fr)] gap-4">
            <x-input name="code" :label="__('Kod (Product Code)')" :value="$product->code" maxlength="64" class="font-mono"/>
            <x-input name="name" :label="__('Ad')" :value="$product->name" required maxlength="255"/>
        </div>
        <div class="grid sm:grid-cols-3 gap-4">
            <x-input name="hs_code" :label="__('HS kod')" :value="$product->hs_code" maxlength="20" class="font-mono"/>
            <x-input name="uom" :label="__('Ölçü vahidi')" :value="$product->uom" maxlength="16" placeholder="kg, pcs…"/>
            <x-input name="min_qty" :label="__('Minimum qalıq')" :value="$product->min_qty !== null ? num($product->min_qty, 3) : ''" inputmode="decimal" :hint="__('Bundan az olanda «az qalıb»')"/>
        </div>
        <x-input name="notes" type="textarea" :label="__('Qeyd')" :value="$product->notes"/>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active ?? true))> {{ __('Aktiv (sənədlərdə seçilir)') }}</label>
        <div class="flex justify-end gap-2"><button class="btn btn-primary"><x-icon name="check" class="size-4"/> {{ __('Yadda saxla') }}</button></div>
    </form>
</x-layouts.app>
