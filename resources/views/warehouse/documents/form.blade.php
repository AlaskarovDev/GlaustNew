<x-layouts.app :title="__(\App\Models\StockDocument::TYPES[$type][0])">
    @php
        [$label, $prefix] = \App\Models\StockDocument::TYPES[$type];
        $priced = in_array($type, ['receipt', 'opening'], true);
        $count = $type === 'count';
        $help = [
            'receipt' => __('Alınan mal anbara daxil olur. Qiymət öz valyutasında yazılır — sənəd gününün CBAR kursu ilə AZN mayasına çevrilir və orta mayanı dəyişir.'),
            'issue' => __('Alıcıya göndərilən / satılan mal anbardan çıxır — orta maya ilə.'),
            'transfer' => __('Mal bir anbardan çıxıb o birinə keçir. Qəbul tarixi sonradırsa, arada «yolda» sayılır.'),
            'opening' => __('Sistemə keçəndə anbardakı ilkin qalıq və onun mayası.'),
            'count' => __('Anbarda sayılan miqdarı yazın — sistemdəki qalıqla fərq artıq (+) və ya əskik (−) kimi yazılır. Yazılmayan sətirlərə toxunulmur.'),
            'write_off' => __('Zədələnən, müddəti bitən və ya itən mal anbardan silinir — orta maya ilə.'),
            'consumption' => __('Daxili istifadə, nümunə və s. üçün sərf olunan mal — orta maya ilə.'),
        ][$type];
        $old = old('lines');
        $rows = $old !== null ? collect($old)->map(fn ($l, $i) => [
                'k' => 'o'.$i, 'product_id' => (string) ($l['product_id'] ?? ''), 'label' => collect($products)->firstWhere('id', (int) ($l['product_id'] ?? 0))['label'] ?? '',
                'new' => ! empty($l['new']['name']) ? $l['new'] : null, 'qty' => (string) ($l['qty'] ?? ''), 'price' => (string) ($l['price'] ?? ''), 'currency' => $l['currency'] ?? 'AZN',
                'counted_qty' => (string) ($l['counted_qty'] ?? ''), 'system' => $l['system'] ?? null, 'note' => $l['note'] ?? ''])->values()
            : collect($lines)->map(fn ($l, $i) => ['k' => 'l'.$i, 'product_id' => (string) ($l['product_id'] ?? ''), 'label' => $l['label'] ?? '', 'new' => $l['new'] ?? null,
                'qty' => (string) ($l['qty'] ?? ''), 'price' => (string) ($l['price'] ?? ''), 'currency' => $l['currency'] ?? 'AZN', 'counted_qty' => (string) ($l['counted_qty'] ?? ''),
                'system' => $l['system'] ?? null, 'note' => ''])->values();
        $h = fn ($k) => old($k, $header[$k] ?? null);
    @endphp
    <x-page-header :title="__($label)" icon="list" :back="route('warehouse.documents.index')" :subtitle="$help"/>

    <form method="POST" action="{{ route('warehouse.documents.store') }}" class="space-y-6"
          x-data="{
            rows: @js($rows), products: @js($products), seq: 0, priced: {{ $priced ? 'true' : 'false' }}, count: {{ $count ? 'true' : 'false' }},
            byLabel(l) { return this.products.find(p => p.label === l); },
            pick(r) { const p = this.byLabel(r.label); r.product_id = p ? String(p.id) : ''; if (p) r.new = null; },
            add() { this.rows.push({ k: 'n' + (++this.seq), product_id: '', label: '', new: null, qty: '', price: '', currency: this.rows[this.rows.length - 1]?.currency ?? 'AZN', counted_qty: '', system: null, note: '' });
                    this.$nextTick(() => this.$root.querySelector('tbody tr:last-child input')?.focus()); },
            num(v) { const n = parseFloat(String(v ?? '').replace(/[\s ]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; },
            sum(cur) { return this.rows.filter(r => (r.currency || 'AZN') === cur).reduce((s, r) => s + this.num(r.qty) * this.num(r.price), 0); },
            currencies() { return [...new Set(this.rows.map(r => r.currency || 'AZN'))]; },
            fmt: (v) => glaustFmt.fmt(v, 2),
          }">
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">
        @if($header['invoice_id'] ?? null)<input type="hidden" name="invoice_id" value="{{ $header['invoice_id'] }}">@endif
        @if($errors->any())<div class="card p-4 border-danger/40 bg-danger-soft/40 text-sm text-danger">{{ $errors->first() }}</div>@endif

        <section class="card p-5 grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <x-field :label="__('Tarix')" name="date" required><input type="date" name="date" value="{{ $h('date') }}" max="{{ today()->toDateString() }}" class="input font-mono" required
                @if($count) @change="location.href = '{{ route('warehouse.documents.create', ['type' => 'count']) }}&date=' + $event.target.value + '&warehouse_id=' + $root.querySelector('[name=warehouse_id]').value" @endif></x-field>
            <x-field :label="$type === 'transfer' ? __('Hansı anbardan') : __('Anbar')" name="warehouse_id" required>
                <select name="warehouse_id" class="input" required @if($count) @change="location.href = '{{ route('warehouse.documents.create', ['type' => 'count']) }}&warehouse_id=' + $event.target.value + '&date=' + $root.querySelector('[name=date]').value" @endif>
                    @foreach($warehouses as $w)<option value="{{ $w->id }}" @selected((string) $h('warehouse_id') === (string) $w->id)>{{ $w->label() }}</option>@endforeach
                </select></x-field>
            @if($type === 'transfer')
                <x-field :label="__('Hansı anbara')" name="to_warehouse_id" required>
                    <select name="to_warehouse_id" class="input" required><option value="">—</option>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected((string) old('to_warehouse_id') === (string) $w->id)>{{ $w->label() }}</option>@endforeach</select></x-field>
                <x-field :label="__('Qəbul tarixi')" name="received_date" :hint="__('Boş: göndərmə günü')"><input type="date" name="received_date" value="{{ old('received_date') }}" max="{{ today()->toDateString() }}" class="input font-mono"></x-field>
            @endif
            @if(in_array($type, ['receipt', 'issue'], true))
                <x-field :label="$type === 'receipt' ? __('Satıcı') : __('Alıcı')" name="counterparty_id">
                    <select name="counterparty_id" class="input"><option value="">—</option>@foreach($counterparties as $c)<option value="{{ $c->id }}" @selected((string) $h('counterparty_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></x-field>
                <x-field label="Sifariş" name="deal_id">
                    <select name="deal_id" class="input"><option value="">—</option>@foreach($deals as $d)<option value="{{ $d->id }}" @selected((string) $h('deal_id') === (string) $d->id)>{{ $d->code }}{{ $d->title ? ' · '.\Illuminate\Support\Str::limit($d->title, 40) : '' }}</option>@endforeach</select></x-field>
            @endif
            @if($type === 'write_off')
                <x-select name="reason" :label="__('Səbəb')" :options="collect(\App\Models\StockDocument::WRITE_OFF_REASONS)->map(fn ($l) => __($l))->all()" :value="old('reason', 'damaged')"/>
            @endif
            <x-field :label="$type === 'consumption' ? __('Məqsəd / qeyd') : __('Qeyd')" name="note" :class="$type === 'transfer' ? 'sm:col-span-2 lg:col-span-4' : 'sm:col-span-2 lg:col-span-2'"><input name="note" value="{{ $h('note') }}" class="input" maxlength="2000"></x-field>
        </section>

        <section class="card overflow-hidden">
            <header class="px-5 py-3 border-b border-line flex items-center justify-between gap-3">
                <h2 class="text-sm font-semibold">{{ __('Məhsullar') }} <span class="text-muted font-normal" x-text="'(' + rows.length + ')'"></span></h2>
                <span class="text-xs text-muted font-mono">{{ $prefix }}-{{ now()->format('Y') }}-…</span>
            </header>
            <datalist id="product-list"><template x-for="p in products" :key="p.id"><option :value="p.label"></option></template></datalist>
            <div class="overflow-x-auto">
                <table class="table-g text-[13px]">
                    <thead><tr><th class="w-10">N</th><th>{{ __('Məhsul') }}</th>
                        @if($count)<th class="!text-right">{{ __('Sistemdə') }}</th><th class="!text-right">{{ __('Sayılan') }}</th><th class="!text-right">{{ __('Fərq') }}</th>
                        @else<th class="!text-right">{{ __('Miqdar') }}</th>@endif
                        @if($priced)<th class="!text-right">{{ __('Vahid qiyməti') }}</th><th>{{ __('Valyuta') }}</th><th class="!text-right">{{ __('Cəmi') }}</th>@endif
                        <th class="w-10"></th></tr></thead>
                    <tbody>
                    <template x-for="(r, i) in rows" :key="r.k">
                        <tr :class="r.new && 'bg-brand-soft/30'">
                            <td class="font-mono text-xs" x-text="i + 1"></td>
                            <td class="min-w-[280px]">
                                <input type="hidden" :name="'lines[' + i + '][product_id]'" :value="r.product_id">
                                <template x-if="r.new">
                                    <div>
                                        <input type="hidden" :name="'lines[' + i + '][new][code]'" :value="r.new.code || ''"><input type="hidden" :name="'lines[' + i + '][new][name]'" :value="r.new.name">
                                        <input type="hidden" :name="'lines[' + i + '][new][hs]'" :value="r.new.hs || ''"><input type="hidden" :name="'lines[' + i + '][new][uom]'" :value="r.new.uom || ''">
                                        <div class="text-sm"><span class="badge badge-teal mr-1">{{ __('yeni') }}</span><span class="font-mono text-xs" x-text="r.new.code || ''"></span> <span x-text="r.new.name"></span></div>
                                        <div class="text-[11px] text-muted">{{ __('Kataloqda yoxdur — saxlananda əlavə olunacaq') }} · <button type="button" class="underline" @click="r.new = null">{{ __('mövcuddan seç') }}</button></div>
                                    </div>
                                </template>
                                <template x-if="!r.new">
                                    <div>
                                        <input list="product-list" x-model="r.label" @change="pick(r)" @blur="pick(r)" placeholder="{{ __('Məhsulu axtarın…') }}" class="input" :class="r.label && !r.product_id && 'is-invalid'" autocomplete="off">
                                        <div class="text-[11px] text-danger" x-show="r.label && !r.product_id">{{ __('Siyahıdan seçin və ya əvvəlcə məhsulu əlavə edin.') }}</div>
                                    </div>
                                </template>
                            </td>
                            @if($count)
                                <td class="num text-muted" x-text="r.system !== null && r.system !== undefined ? glaustFmt.fmt(r.system, 3) : '—'"></td>
                                <td><input :name="'lines[' + i + '][counted_qty]'" x-model="r.counted_qty" inputmode="decimal" class="input font-mono text-right w-32 ml-auto"></td>
                                <td class="num font-semibold" :class="num(r.counted_qty) - num(r.system) > 0 ? 'text-success' : (num(r.counted_qty) - num(r.system) < 0 ? 'text-danger' : 'text-faint')"
                                    x-text="r.counted_qty === '' ? '' : (num(r.counted_qty) - num(r.system) > 0 ? '+' : '') + glaustFmt.fmt(num(r.counted_qty) - num(r.system), 3)"></td>
                            @else
                                <td><input :name="'lines[' + i + '][qty]'" x-model="r.qty" inputmode="decimal" class="input font-mono text-right w-32 ml-auto" required></td>
                            @endif
                            @if($priced)
                                <td><input :name="'lines[' + i + '][price]'" x-model="r.price" inputmode="decimal" class="input font-mono text-right w-32 ml-auto"></td>
                                <td><select :name="'lines[' + i + '][currency]'" x-model="r.currency" class="input w-24">@foreach(config('glaust.currencies') as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select></td>
                                <td class="num font-semibold whitespace-nowrap" x-text="fmt(num(r.qty) * num(r.price)) + ' ' + (r.currency || '')"></td>
                            @endif
                            <td><button type="button" class="btn btn-ghost btn-icon btn-sm text-danger hover:!bg-danger-soft" @click="rows.splice(i, 1)" aria-label="{{ __('Sətri sil') }}"><x-icon name="trash" class="size-4"/></button></td>
                        </tr>
                    </template>
                    </tbody>
                    <tfoot><tr class="bg-surface-2">
                        <td colspan="{{ $count ? 5 : 3 }}" class="px-4 py-3"><button type="button" class="btn btn-secondary btn-sm" @click="add()"><x-icon name="plus" class="size-3.5"/> {{ __('Sətir əlavə et') }}</button>
                            @can('warehouse.create')<a href="{{ route('warehouse.products.create') }}" target="_blank" class="ml-3 text-xs text-brand-ink hover:underline">{{ __('+ yeni məhsul kataloqa') }}</a>@endcan</td>
                        @if($priced)<td colspan="2"></td><td class="px-4 py-3 text-right font-mono font-semibold whitespace-nowrap"><template x-for="c in currencies()" :key="c"><div x-text="fmt(sum(c)) + ' ' + c"></div></template></td>@endif
                        <td></td>
                    </tr></tfoot>
                </table>
            </div>
        </section>

        <div class="flex justify-end gap-2">
            <a href="{{ route('warehouse.documents.index') }}" class="btn btn-ghost">{{ __('Ləğv et') }}</a>
            <button class="btn btn-primary" :disabled="!rows.length"><x-icon name="check" class="size-4"/> {{ __('Sənədi yaz') }}</button>
        </div>
    </form>
</x-layouts.app>
