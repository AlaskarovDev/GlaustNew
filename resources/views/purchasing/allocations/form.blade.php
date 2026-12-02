<x-layouts.app :title="__('Yeni maliyyət dağıtımı')">
    @php
        $oldCosts = old('costs', [['kind' => 'freight', 'description' => '', 'counterparty_id' => '', 'amount' => '', 'currency' => 'AZN']]);
        $kinds = collect(\App\Models\CostAllocation::KINDS)->map(fn ($l) => __($l));
    @endphp
    <x-page-header :title="__('Yeni maliyyət dağıtımı')" icon="pie" :back="route('purchasing.allocations.index')" :subtitle="__('Xərcləri yazın, hansı qəbullara və necə bölünəcəyini seçin — hər malın payı aşağıda görünür')"/>
    <form method="POST" action="{{ route('purchasing.allocations.store') }}" class="space-y-6"
          x-data="{
            receipts: @js($receipts), sel: @js(array_map('strval', old('receipts', $selected))), method: @js(old('method', 'value')),
            costs: @js(array_values($oldCosts)), q: '',
            num(v) { const n = parseFloat(String(v ?? '').replace(/[\s ]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; },
            lines() { return this.receipts.filter(r => this.sel.includes(String(r.id))).flatMap(r => r.lines.map(l => ({ ...l, receipt: r.label }))); },
            base(l) { return this.method === 'qty' ? l.qty : (this.method === 'weight' ? l.weight : (this.method === 'equal' ? 1 : l.value)); },
            totalAzn() { return this.costs.reduce((s, c) => s + (c.currency === 'AZN' ? this.num(c.amount) : 0), 0); },
            foreign() { return this.costs.some(c => c.currency !== 'AZN' && this.num(c.amount) > 0); },
            share(l) { const sum = this.lines().reduce((s, x) => s + this.base(x), 0); return sum > 0 ? this.totalAzn() * this.base(l) / sum : 0; },
            fmt: (v) => glaustFmt.fmt(v, 2),
          }">
        @csrf
        @if($errors->any())<div class="card p-4 border-danger/40 bg-danger-soft/40 text-sm text-danger">{{ $errors->first() }}</div>@endif

        <div class="grid xl:grid-cols-2 gap-6 items-start">
            <section class="card overflow-hidden">
                <header class="px-5 py-3 border-b border-line flex items-center justify-between gap-3"><h2 class="text-sm font-semibold">{{ __('1. Xərclər') }}</h2>
                    <x-input name="date" type="date" :value="today()" required max="{{ today()->toDateString() }}" class="w-40" aria-label="{{ __('Tarix') }}"/></header>
                <div class="divide-y divide-line">
                    <template x-for="(c, i) in costs" :key="i">
                        <div class="p-4 grid grid-cols-2 sm:grid-cols-[150px_minmax(0,1fr)_120px_90px_auto] gap-2 items-end">
                            <select :name="'costs[' + i + '][kind]'" x-model="c.kind" class="input" aria-label="{{ __('Növ') }}">@foreach($kinds as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                            <input :name="'costs[' + i + '][description]'" x-model="c.description" class="input" placeholder="{{ __('Təsvir (məs. CMR №)') }}">
                            <input :name="'costs[' + i + '][amount]'" x-model="c.amount" inputmode="decimal" class="input font-mono text-right" placeholder="0,00" required>
                            <select :name="'costs[' + i + '][currency]'" x-model="c.currency" class="input">@foreach(config('glaust.currencies') as $cur)<option value="{{ $cur }}">{{ $cur }}</option>@endforeach</select>
                            <button type="button" class="btn btn-ghost btn-icon btn-sm text-danger" @click="costs.splice(i, 1)" x-show="costs.length > 1" aria-label="{{ __('Sil') }}"><x-icon name="trash" class="size-4"/></button>
                            <select :name="'costs[' + i + '][counterparty_id]'" x-model="c.counterparty_id" class="input col-span-2 sm:col-span-5" aria-label="{{ __('Kimə (daşıyıcı, broker…)') }}">
                                <option value="">{{ __('— Kimə ödənilir (məcburi deyil) —') }}</option>@foreach($counterparties as $cp)<option value="{{ $cp->id }}">{{ $cp->name }}</option>@endforeach</select>
                        </div>
                    </template>
                </div>
                <footer class="px-4 py-3 border-t border-line flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" @click="costs.push({ kind: 'other', description: '', counterparty_id: '', amount: '', currency: 'AZN' })"><x-icon name="plus" class="size-3.5"/> {{ __('Xərc əlavə et') }}</button>
                    <span class="text-sm">{{ __('Cəmi') }}: <span class="font-mono font-semibold" x-text="fmt(totalAzn()) + ' ₼'"></span><span class="text-[11px] text-muted" x-show="foreign()"> + {{ __('valyuta (CBAR ilə çevriləcək)') }}</span></span>
                </footer>
                <div class="px-4 pb-4"><input name="note" value="{{ old('note') }}" class="input" placeholder="{{ __('Qeyd') }}"></div>
            </section>

            <section class="card overflow-hidden">
                <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('2. Hansı qəbullara') }}</h2></header>
                <div class="p-3"><input x-model="q" class="input" placeholder="{{ __('Qəbul, satıcı və ya faktura axtar…') }}"></div>
                <div class="max-h-72 overflow-auto px-2 pb-2">
                    <template x-for="r in receipts.filter(r => !q || r.label.toLowerCase().includes(q.toLowerCase()) || sel.includes(String(r.id)))" :key="r.id">
                        <label class="flex items-start gap-2.5 px-3 py-2 rounded-md hover:bg-surface-2 cursor-pointer text-sm">
                            <input type="checkbox" name="receipts[]" :value="r.id" class="mt-0.5" :checked="sel.includes(String(r.id))" @change="sel = $event.target.checked ? [...sel, String(r.id)] : sel.filter(x => x !== String(r.id))">
                            <span><span x-text="r.label"></span> <span class="text-[11px] text-muted" x-text="'· ' + r.lines.length + ' {{ __('mal') }}'"></span></span>
                        </label>
                    </template>
                    <p x-show="!receipts.length" class="px-3 py-3 text-sm text-muted">{{ __('Aktiv alış qəbulu yoxdur.') }}</p>
                </div>
                <div class="px-4 py-3 border-t border-line">
                    <div class="field-label">{{ __('3. Necə bölünsün') }}</div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-1 p-1 rounded-lg bg-surface-2 border border-line">
                        @foreach(\App\Models\CostAllocation::METHODS as $k => $l)
                            <label class="text-center h-9 grid place-items-center rounded-md text-xs font-medium cursor-pointer" :class="method === '{{ $k }}' ? 'bg-surface shadow-sm text-ink' : 'text-muted'"><input type="radio" name="method" value="{{ $k }}" x-model="method" class="sr-only">{{ __($l) }}</label>
                        @endforeach
                    </div>
                    <p class="text-[11px] text-muted mt-1" x-show="method === 'weight' && lines().some(l => !l.weight)">{{ __('Bəzi sətirlərdə çəki yoxdur — çəkiyə görə bölmək olmaz.') }}</p>
                </div>
            </section>
        </div>

        <section class="card overflow-hidden" x-show="lines().length">
            <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('Ön baxış: hər malın payı') }} <span class="text-[11px] font-normal text-muted" x-show="foreign()">({{ __('valyutalı xərclər saxlananda əlavə olunacaq') }})</span></h2></header>
            <div class="overflow-x-auto"><table class="table-g text-[13px]">
                <thead><tr><th>{{ __('Qəbul') }}</th><th>{{ __('Məhsul') }}</th><th class="!text-right">{{ __('Miqdar') }}</th><th class="!text-right">{{ __('Mal (AZN)') }}</th><th class="!text-right">{{ __('Çəki') }}</th><th class="!text-right">{{ __('Pay (AZN)') }}</th><th class="!text-right">{{ __('Vahidə düşən') }}</th></tr></thead>
                <tbody><template x-for="l in lines()" :key="l.id"><tr>
                    <td class="text-xs text-muted" x-text="l.receipt.split(' · ').slice(1, 2).join('')"></td><td x-text="l.product"></td>
                    <td class="num" x-text="glaustFmt.fmt(l.qty, 3)"></td><td class="num" x-text="fmt(l.value)"></td><td class="num text-muted" x-text="l.weight ? glaustFmt.fmt(l.weight, 3) : '—'"></td>
                    <td class="num font-semibold" x-text="fmt(share(l))"></td><td class="num text-brand-ink" x-text="l.qty ? glaustFmt.fmt(share(l) / l.qty, 4) : '—'"></td>
                </tr></template></tbody>
            </table></div>
        </section>

        <div class="flex justify-end gap-2"><a href="{{ route('purchasing.allocations.index') }}" class="btn btn-ghost">{{ __('Ləğv et') }}</a><button class="btn btn-primary" :disabled="!sel.length"><x-icon name="check" class="size-4"/> {{ __('Böl və mayaya əlavə et') }}</button></div>
    </form>
</x-layouts.app>
