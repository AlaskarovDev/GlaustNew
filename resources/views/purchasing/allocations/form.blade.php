<x-layouts.app :title="__('Yeni maliyyət dağıtımı')">
<x-page-header :title="__('Yeni maliyyət dağıtımı')" icon="pie" :back="route('purchasing.allocations.index')" :subtitle="__('Xərc sənədlərini, hansı qəbullara və necə bölünəcəyini seçin — hər malın payı aşağıda görünür')"/>
    <form method="POST" action="{{ route('purchasing.allocations.store') }}" class="space-y-6"
          x-data="{
            receipts: @js($receipts), sel: @js(array_map('strval', old('receipts', $selected))), method: @js(old('method', 'value')),
            expenses: @js($expenses), picked: @js(array_map('strval', old('expenses', $pickedExpenses))), q: '', eq: '',
            num(v) { const n = parseFloat(String(v ?? '').replace(/[\s ]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; },
            lines() { return this.receipts.filter(r => this.sel.includes(String(r.id))).flatMap(r => r.lines.map(l => ({ ...l, receipt: r.label }))); },
            base(l) { return this.method === 'qty' ? l.qty : (this.method === 'weight' ? l.weight : (this.method === 'equal' ? 1 : l.value)); },
            totalAzn() { return this.expenses.filter(e => this.picked.includes(String(e.id))).reduce((s, e) => s + e.azn, 0); },
            shownExpenses() { const q = this.eq.trim().toLowerCase(); return this.expenses.filter(e => this.picked.includes(String(e.id)) || !q || [e.doc, e.party, e.text, e.date].join(' ').toLowerCase().includes(q)); },
            share(l) { const sum = this.lines().reduce((s, x) => s + this.base(x), 0); return sum > 0 ? this.totalAzn() * this.base(l) / sum : 0; },
            fmt: (v) => glaustFmt.fmt(v, 2),
          }">
        @csrf
        @if($errors->any())<div class="card p-4 border-danger/40 bg-danger-soft/40 text-sm text-danger">{{ $errors->first() }}</div>@endif

        <div class="grid xl:grid-cols-2 gap-6 items-start">
            <section class="card overflow-hidden">
                <header class="px-5 py-3 border-b border-line flex flex-wrap items-center justify-between gap-3"><h2 class="text-sm font-semibold">{{ __('1. Xərc sənədləri') }}</h2>
                    <div class="flex items-center gap-2">
                        @can('expenses.create')<a href="{{ route('expenses.create', ['back' => url()->full()]) }}" class="btn btn-secondary btn-sm"><x-icon name="plus" class="size-3.5"/> {{ __('Yeni xərc sənədi') }}</a>@endcan
                        <x-input name="date" type="date" :value="today()" required max="{{ today()->toDateString() }}" class="w-40" aria-label="{{ __('Tarix') }}"/>
                    </div></header>
                <p class="px-5 pt-3 text-[11px] text-muted">{{ __('Malın gətirilməsinə aid xərc sənədlərini seçin (daşınma, gömrük, sığorta, xidmət fakturası…). Seçilən sənədin məbləği malın mayasına keçir və MZ-də xərc kimi sayılmır.') }}</p>
                <div class="p-3"><input x-model="eq" class="input" placeholder="{{ __('Sənəd, kontragent və ya təsvir axtar…') }}"></div>
                <div class="max-h-80 overflow-auto px-2 pb-2">
                    <template x-for="e in shownExpenses()" :key="e.id">
                        <label class="flex items-start gap-2.5 px-3 py-2 rounded-md hover:bg-surface-2 cursor-pointer text-sm">
                            <input type="checkbox" name="expenses[]" :value="e.id" class="mt-1" :checked="picked.includes(String(e.id))" @change="picked = $event.target.checked ? [...picked, String(e.id)] : picked.filter(x => x !== String(e.id))">
                            <span class="flex-1 min-w-0"><span class="font-medium" x-text="e.doc"></span> <span class="text-[11px] text-muted" x-text="'· ' + e.date"></span>
                                <span class="block text-[11px] text-muted truncate" x-text="[e.party, e.text].filter(Boolean).join(' · ')"></span></span>
                            <span class="text-right font-mono text-xs whitespace-nowrap"><span x-text="e.amount"></span><span class="block text-[10px] text-faint" x-text="fmt(e.azn) + ' ₼'"></span></span>
                        </label>
                    </template>
                    <p x-show="!expenses.length" class="px-3 py-3 text-sm text-muted">{{ __('Dağıdılmamış xərc sənədi yoxdur — «Yeni xərc sənədi» ilə əlavə edin.') }}</p>
                </div>
                <footer class="px-4 py-3 border-t border-line flex items-center justify-between gap-2 text-sm">
                    <span class="text-muted" x-text="picked.length + ' {{ __('sənəd seçilib') }}'"></span>
                    <span>{{ __('Cəmi') }}: <span class="font-mono font-semibold" x-text="fmt(totalAzn()) + ' ₼'"></span></span>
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
            <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('Ön baxış: hər malın payı') }} </h2></header>
            <div class="overflow-x-auto"><table class="table-g text-[13px]">
                <thead><tr><th>{{ __('Qəbul') }}</th><th>{{ __('Məhsul') }}</th><th class="!text-right">{{ __('Miqdar') }}</th><th class="!text-right">{{ __('Mal (AZN)') }}</th><th class="!text-right">{{ __('Çəki') }}</th><th class="!text-right">{{ __('Pay (AZN)') }}</th><th class="!text-right">{{ __('Vahidə düşən') }}</th></tr></thead>
                <tbody><template x-for="l in lines()" :key="l.id"><tr>
                    <td class="text-xs text-muted" x-text="l.receipt.split(' · ').slice(1, 2).join('')"></td><td x-text="l.product"></td>
                    <td class="num" x-text="glaustFmt.fmt(l.qty, 3)"></td><td class="num" x-text="fmt(l.value)"></td><td class="num text-muted" x-text="l.weight ? glaustFmt.fmt(l.weight, 3) : '—'"></td>
                    <td class="num font-semibold" x-text="fmt(share(l))"></td><td class="num text-brand-ink" x-text="l.qty ? glaustFmt.fmt(share(l) / l.qty, 4) : '—'"></td>
                </tr></template></tbody>
            </table></div>
        </section>

        <div class="flex justify-end gap-2"><a href="{{ route('purchasing.allocations.index') }}" class="btn btn-ghost">{{ __('Ləğv et') }}</a><button class="btn btn-primary" :disabled="!sel.length || !picked.length"><x-icon name="check" class="size-4"/> {{ __('Böl və mayaya əlavə et') }}</button></div>
    </form>
</x-layouts.app>
