{{-- Lines of an order / a receipt: the product (from the catalogue), quantity, price in the document's currency (+ weight on a receipt). --}}
@php
    $old = old('lines');
    $rows = collect($old ?? $lines)->map(fn ($l, $i) => ['k' => 'r'.$i, 'product_id' => (string) ($l['product_id'] ?? ''),
        'label' => $l['label'] ?? (collect($products)->firstWhere('id', (int) ($l['product_id'] ?? 0))['label'] ?? ''),
        'qty' => (string) ($l['qty'] ?? ''), 'price' => (string) ($l['price'] ?? ''), 'weight_kg' => (string) ($l['weight_kg'] ?? ''), 'purchase_order_line_id' => $l['purchase_order_line_id'] ?? null])->values();
@endphp
<section class="card overflow-hidden" x-data="{
        rows: @js($rows), products: @js($products), seq: 0,
        pick(r) { const p = this.products.find(p => p.label === r.label); r.product_id = p ? String(p.id) : ''; },
        add() { this.rows.push({ k: 'n' + (++this.seq), product_id: '', label: '', qty: '', price: '', weight_kg: '', purchase_order_line_id: null }); },
        num(v) { const n = parseFloat(String(v ?? '').replace(/[\s ]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; },
        total() { return this.rows.reduce((s, r) => s + this.num(r.qty) * this.num(r.price), 0); },
     }">
    <header class="px-5 py-3 border-b border-line flex items-center justify-between"><h2 class="text-sm font-semibold">{{ __('Mallar') }} <span class="text-muted font-normal" x-text="'(' + rows.length + ')'"></span></h2>
        <a href="{{ route('warehouse.products.create') }}" target="_blank" class="text-xs text-brand-ink hover:underline">{{ __('+ yeni məhsul kataloqa') }}</a></header>
    <datalist id="pl-products"><template x-for="p in products" :key="p.id"><option :value="p.label"></option></template></datalist>
    <div class="overflow-x-auto"><table class="table-g text-[13px]">
        <thead><tr><th class="w-10">N</th><th>{{ __('Məhsul') }}</th><th class="!text-right">{{ __('Miqdar') }}</th><th class="!text-right">{{ __('Qiymət') }}</th>@if($weight ?? false)<th class="!text-right">{{ __('Çəki, kq') }}</th>@endif<th class="!text-right">{{ __('Məbləğ') }}</th><th class="w-10"></th></tr></thead>
        <tbody>
        <template x-for="(r, i) in rows" :key="r.k">
            <tr>
                <td class="font-mono text-xs" x-text="i + 1"></td>
                <td class="min-w-[280px]"><input type="hidden" :name="'lines[' + i + '][product_id]'" :value="r.product_id">
                    <template x-if="r.purchase_order_line_id"><input type="hidden" :name="'lines[' + i + '][purchase_order_line_id]'" :value="r.purchase_order_line_id"></template>
                    <input list="pl-products" x-model="r.label" @change="pick(r)" @blur="pick(r)" class="input" :class="r.label && !r.product_id && 'is-invalid'" placeholder="{{ __('Məhsulu axtarın…') }}" autocomplete="off">
                    <div class="text-[11px] text-danger" x-show="r.label && !r.product_id">{{ __('Siyahıdan seçin.') }}</div></td>
                <td><input :name="'lines[' + i + '][qty]'" x-model="r.qty" inputmode="decimal" class="input font-mono text-right w-28 ml-auto" required></td>
                <td><input :name="'lines[' + i + '][price]'" x-model="r.price" inputmode="decimal" class="input font-mono text-right w-32 ml-auto" required></td>
                @if($weight ?? false)<td><input :name="'lines[' + i + '][weight_kg]'" x-model="r.weight_kg" inputmode="decimal" class="input font-mono text-right w-28 ml-auto"></td>@endif
                <td class="num font-semibold whitespace-nowrap" x-text="glaustFmt.fmt(num(r.qty) * num(r.price), 2)"></td>
                <td><button type="button" class="btn btn-ghost btn-icon btn-sm text-danger hover:!bg-danger-soft" @click="rows.splice(i, 1)" aria-label="{{ __('Sətri sil') }}"><x-icon name="trash" class="size-4"/></button></td>
            </tr>
        </template>
        </tbody>
        <tfoot><tr class="bg-surface-2">
            <td colspan="{{ ($weight ?? false) ? 5 : 4 }}" class="px-4 py-3"><button type="button" class="btn btn-secondary btn-sm" @click="add()"><x-icon name="plus" class="size-3.5"/> {{ __('Sətir əlavə et') }}</button></td>
            <td class="px-4 py-3 text-right font-mono font-semibold" x-text="glaustFmt.fmt(total(), 2)"></td><td></td>
        </tr></tfoot>
    </table></div>
</section>
