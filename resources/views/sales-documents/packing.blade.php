{{-- Packing List (the PL sheet): header as on the proforma, then pallets — each with its colli / size, its products and weights. --}}
@php
    $canEdit = auth()->user()->can('projects.update');
    $palletsData = collect(old('pallets', $doc->pallets()))->map(fn ($p) => [
        'title' => (string) ($p['title'] ?? ''), 'packing' => (string) ($p['packing'] ?? ''), 'weight' => isset($p['weight']) && $p['weight'] !== null ? (string) (float) $p['weight'] : '',
        'items' => collect($p['items'] ?? [])->map(fn ($i) => [
            'code' => (string) ($i['code'] ?? ''), 'description' => (string) ($i['description'] ?? ''), 'package' => (string) ($i['package'] ?? ''),
            'quantity' => isset($i['quantity']) && $i['quantity'] !== null ? (string) (float) $i['quantity'] : '', 'qty_unit' => (string) ($i['qty_unit'] ?? ''),
            'total' => isset($i['total']) && $i['total'] !== null ? (string) (float) $i['total'] : '', 'total_unit' => (string) ($i['total_unit'] ?? ''),
            'weight' => isset($i['weight']) && $i['weight'] !== null ? (string) (float) $i['weight'] : '',
        ])->values(),
    ])->values();
    // what the proforma sells, to check the pallets add up to it
    $expected = collect($proforma?->lines ?? [])->map(fn ($l) => ['description' => (string) $l['description'], 'quantity' => (float) $l['quantity'], 'uom' => (string) ($l['uom'] ?? '')])->values();
@endphp
<x-layouts.app :title="'Packing List '.$doc->number" wide>
    <x-page-header :title="'Packing List № '.$doc->number" :back="route('deals.show', [$doc->deal, 'tab' => 'invoices'])"
                   :subtitle="__('Qablaşdırma siyahısı').' · '.($doc->counterparty?->name ?? '').' · Trade '.$doc->deal?->code">
        <x-slot:actions>
            @if($proforma)<a href="{{ route('sales-documents.show', $proforma) }}" class="btn btn-secondary"><x-icon name="contract" class="size-4"/> Proforma</a>@endif
            <a href="{{ route('sales-documents.pdf', [$doc, 'inline' => 1]) }}" target="_blank" rel="noopener" class="btn btn-secondary"><x-icon name="eye" class="size-4"/> {{ __('PDF-ə bax') }}</a>
            <a href="{{ route('sales-documents.pdf', $doc) }}" class="btn btn-primary"><x-icon name="file-pdf" class="size-4"/> {{ __('PDF yüklə') }}</a>
        </x-slot:actions>
    </x-page-header>

    <div class="rounded-xl border border-brand/25 bg-brand-soft/50 px-4 py-3 mb-4 flex flex-wrap items-start gap-3 text-sm">
        <x-icon name="pencil" class="size-4 text-brand-ink mt-0.5 shrink-0"/>
        <div class="flex-1 min-w-[220px]">
            <b class="text-brand-ink">{{ __('Redaktə edilə bilən sənəd.') }}</b>
            {{ __('Proforma ilə birlikdə avtomatik yaradılıb: məhsullar 1-ci paletdədir. Paletləri, colli/ölçüləri, miqdarları və çəkiləri daxil edin — oxşar paletləri «Paleti kopyala» ilə tez əlavə edin.') }}
        </div>
        <span class="text-xs text-muted">{{ __('Son dəyişiklik:') }} {{ azdate($doc->updated_at, true) }}{{ $doc->editor ? ' · '.$doc->editor->name : '' }}</span>
    </div>

    @php
        $aiActive = $aiRun && in_array($aiRun->status, ['queued', 'running'], true) && $aiRun->created_at->gt(now()->subMinutes(20));
        $tableData = $doc->hasTable() ? $doc->packing_table : null;
        $roleLabels = ['no' => 'No', 'description' => 'Description', 'hs_code' => 'HS Code', 'quantity' => 'QTY', 'uom' => 'UOM', 'net' => 'Netto',
            'gross' => 'Brutto', 'pallets' => 'Pallets', 'packages' => 'Packages', 'other' => __('İstehsalçının')];
    @endphp
    @if($canEdit)
        <section class="card p-5 mb-4" x-data="{
                files: [], busy: @js($aiActive), status: @js($aiActive ? $aiRun->status : ''), message: @js($aiRun?->status === 'failed' ? $aiRun->error : ''), seconds: 0, over: false,
                pick(list) { this.files = Array.from(list || []).slice(0, 10); this.message = ''; },
                size(b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; },
                async start() {
                    if (!this.files.length || this.busy) return;
                    const fd = new FormData();
                    this.files.forEach((f) => fd.append('files[]', f));
                    fd.append('_token', document.querySelector('meta[name=csrf-token]').content);
                    this.busy = true; this.status = 'uploading'; this.message = '';
                    try {
                        const r = await fetch(@js(route('packing-ai.start', $doc)), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
                        const j = await r.json();
                        if (!j.ok) { this.busy = false; this.status = 'failed'; this.message = j.message || @js(__('Xəta baş verdi.')); return; }
                        this.poll(j.url);
                    } catch (e) { this.busy = false; this.status = 'failed'; this.message = @js(__('Bağlantı xətası — yenidən cəhd edin.')); }
                },
                poll(url) {
                    const tick = async () => {
                        try {
                            const j = await (await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })).json();
                            this.status = j.status; this.seconds = j.seconds;
                            if (j.status === 'done') { location.reload(); return; }
                            if (j.status === 'failed' || j.status === 'undone') { this.busy = false; this.message = j.message; return; }
                        } catch (e) {}
                        setTimeout(tick, 4000);
                    };
                    tick();
                },
             }" @if($aiActive) x-init="poll(@js(route('packing-ai.status', $aiRun)))" @endif>
            <div class="flex flex-wrap items-start gap-4">
                <span class="grid place-items-center size-10 rounded-xl bg-brand-soft text-brand-ink shrink-0"><x-icon name="sparkles" class="size-5"/></span>
                <div class="flex-1 min-w-[240px]">
                    <h2 class="text-sm font-semibold">{{ __('İstehsalçının Packing List-indən — AI ilə') }}</h2>
                    <p class="text-xs text-muted mt-0.5">{{ __('İstehsalçının bir və ya bir neçə faylını seçin (PDF, şəkil, Excel — istənilən formada). Claude onu bizim formaya salır: başlıq bizim rekvizitlərlə, istehsalçının bütün sütun və sətirləri saxlanılır, altda imza.') }}</p>
                </div>
                @if($tableData)
                    <div class="flex gap-2">
                        @if($aiRun?->status === 'done')
                            <form method="POST" action="{{ route('packing-ai.undo', $doc) }}">@csrf <button class="btn btn-ghost btn-sm"><x-icon name="history" class="size-4"/> {{ __('AI dəyişikliyini geri al') }}</button></form>
                        @endif
                        <form method="POST" action="{{ route('packing-ai.clear', $doc) }}">@csrf <button class="btn btn-ghost btn-sm text-danger"><x-icon name="trash" class="size-4"/> {{ __('Cədvəli sil, paletlərə qayıt') }}</button></form>
                    </div>
                @endif
            </div>
            @unless($aiReady)
                <div class="mt-3 rounded-lg bg-saffron/10 px-3 py-2 text-xs">{{ __('Claude API açarı daxil edilməyib.') }}
                    @can('settings.view')<a href="{{ route('settings.ai') }}" class="text-brand-ink font-medium hover:underline">{{ __('Tənzimləmələr → AI') }} →</a>@endcan</div>
            @endunless
            <div class="mt-4 grid md:grid-cols-[minmax(0,1fr)_auto] gap-3 items-stretch">
                <label @dragover.prevent="over = true" @dragleave.prevent="over = false" @drop.prevent="over = false; pick($event.dataTransfer.files)"
                       :class="over ? 'border-brand bg-brand-soft/40' : 'border-line-strong'"
                       class="flex items-center gap-3 rounded-xl border-2 border-dashed px-4 py-3 cursor-pointer hover:border-brand transition-colors">
                    <x-icon name="upload" class="size-5 text-muted shrink-0"/>
                    <span class="text-sm min-w-0">
                        <template x-if="!files.length"><span class="text-muted">{{ __('Faylları buraya atın və ya seçin') }} <span class="text-faint">· PDF, PNG, JPG, XLSX · {{ __('10 fayla qədər, hər biri 20 MB') }}</span></span></template>
                        <template x-if="files.length"><span class="flex flex-wrap gap-1.5"><template x-for="f in files" :key="f.name"><span class="badge badge-slate !h-6"><span x-text="f.name"></span>&nbsp;<span class="text-faint" x-text="size(f.size)"></span></span></template></span></template>
                    </span>
                    <input type="file" multiple class="sr-only" accept=".pdf,.png,.jpg,.jpeg,.webp,.gif,.xlsx,.xls,.csv,.ods" @change="pick($event.target.files)" :disabled="busy">
                </label>
                <button type="button" class="btn btn-primary" @click="start()" :disabled="busy || !files.length || !@js($aiReady)">
                    <x-icon name="sparkles" class="size-4"/> <span x-text="busy ? @js(__('Hazırlanır…')) : @js(__('AI ilə düzəlt'))"></span>
                </button>
            </div>
            <div x-show="busy" x-cloak class="mt-3 flex items-center gap-3 text-sm">
                <span class="size-4 rounded-full border-2 border-brand border-t-transparent animate-spin"></span>
                <span x-text="status === 'uploading' ? @js(__('Fayllar yüklənir…')) : (status === 'queued' ? @js(__('Növbədədir — bir dəqiqəyə qədər başlayacaq…')) : @js(__('Claude siyahını oxuyur və bizim formaya salır…')))"></span>
                <span class="text-xs text-muted font-mono" x-show="seconds" x-text="Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0')"></span>
                <span class="text-xs text-muted">{{ __('Səhifəni bağlaya bilərsiniz — hazır olanda burada görünəcək.') }}</span>
            </div>
            <div x-show="message" x-cloak class="mt-3 rounded-lg bg-danger-soft/60 text-danger text-sm px-3 py-2" x-text="message"></div>
        </section>
    @endif

    <form method="POST" action="{{ route('sales-documents.update', $doc) }}" class="space-y-6" x-data="{
            pallets: @js($palletsData),
            expected: @js($expected),
            num(v) { const n = parseFloat(String(v ?? '').replace(/[\s ]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; },
            fmt: (v) => glaustFmt.fmt(v, 2),
            blankItem() { return { code: '', description: '', package: '', quantity: '', qty_unit: 'stck', total: '', total_unit: 'kg', weight: '' }; },
            addPallet() { this.pallets.push({ title: 'Pallet №' + (this.pallets.length + 1), packing: '', weight: '', items: [this.blankItem()] }); },
            copyPallet(i) { const c = JSON.parse(JSON.stringify(this.pallets[i])); c.title = 'Pallet №' + (this.pallets.length + 1); this.pallets.splice(this.pallets.length, 0, c); },
            removePallet(i) { if (this.pallets.length > 1) this.pallets.splice(i, 1); },
            addItem(p) { p.items.push(this.blankItem()); },
            removeItem(p, j) { if (p.items.length > 1) p.items.splice(j, 1); },
            // Total = quantity × package size when the package is like «200 kg»
            fillTotal(it) { const m = String(it.package).match(/^\s*([\d.,]+)\s*([a-zA-Zа-яА-Я²]+)?/); if (m && it.quantity !== '') { it.total = String(Math.round(this.num(it.quantity) * this.num(m[1]) * 1000) / 1000); if (m[2]) it.total_unit = m[2]; } },
            weight() { return Math.round(this.pallets.reduce((s, p) => s + this.num(p.weight), 0) * 100) / 100; },
            packed() { return Math.round(this.pallets.reduce((s, p) => s + p.items.reduce((t, i) => t + this.num(i.weight), 0), 0) * 100) / 100; },
            packedTotal(desc) { const d = desc.trim().toLowerCase(); return Math.round(this.pallets.reduce((s, p) => s + p.items.filter((i) => i.description.trim().toLowerCase() === d).reduce((t, i) => t + this.num(i.total), 0), 0) * 1000) / 1000; },
         }">
        @csrf @method('PUT')
        <fieldset @disabled(! $canEdit) class="space-y-6 min-w-0">
            <div class="grid lg:grid-cols-2 gap-6">
                <section class="card p-5 space-y-4">
                    <h2 class="text-sm font-semibold">{{ __('Rekvizitlər') }}</h2>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <x-field label="Inv. Number" name="number" required><input name="number" value="{{ old('number', $doc->number) }}" class="input font-mono" required></x-field>
                        <x-field label="Inv. Date" name="doc_date" required><input type="date" name="doc_date" value="{{ old('doc_date', $doc->doc_date->toDateString()) }}" class="input" required></x-field>
                        <x-field label="Contract N" name="contract_number"><input name="contract_number" value="{{ old('contract_number', $doc->contract_number) }}" class="input font-mono"></x-field>
                        <x-field label="Cont. Date" name="contract_date"><input name="contract_date" value="{{ old('contract_date', $doc->contract_date) }}" placeholder="09.02.2023" class="input font-mono"></x-field>
                    </div>
                    <x-field :label="__('Başlıq (şirkətin adı)')" name="heading"><input name="heading" value="{{ old('heading', $doc->heading) }}" class="input"></x-field>
                    <x-field label="Signature" name="seller_signatory" :hint="__('Şirkət tənzimləmələrindəki direktordan avtomatik')"><input name="seller_signatory" value="{{ old('seller_signatory', $doc->seller_signatory) }}" placeholder="General Director …" class="input"></x-field>
                </section>
                <section class="card p-5 grid sm:grid-cols-2 gap-4">
                    <x-field label="SELLER" name="seller_block"><textarea name="seller_block" rows="6" class="input text-sm">{{ old('seller_block', $doc->seller_block) }}</textarea></x-field>
                    <x-field label="CUSTOMER" name="customer_block"><textarea name="customer_block" rows="6" class="input text-sm">{{ old('customer_block', $doc->customer_block) }}</textarea></x-field>
                </section>
            </div>

            @if($errors->any())
                <div class="rounded-lg bg-danger-soft/60 text-danger text-sm px-3 py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif

            @if($tableData)
                <section class="card overflow-hidden" x-data="{
                        t: @js($tableData),
                        roles: @js($roleLabels),
                        addRow(i) { this.t.rows.splice(i + 1, 0, { kind: 'item', cells: this.t.columns.map(() => '') }); },
                        delRow(i) { this.t.rows.splice(i, 1); },
                        addCol() { this.t.columns.push({ label: @js(__('Yeni sütun')), role: 'other' }); this.t.rows.forEach((r) => r.cells.push('')); },
                        delCol(c) { if (this.t.columns.length > 1) { this.t.columns.splice(c, 1); this.t.rows.forEach((r) => r.cells.splice(c, 1)); } },
                     }">
                    <input type="hidden" name="table_json" :value="JSON.stringify(t)">
                    <header class="px-4 py-3 border-b border-line flex flex-wrap items-center gap-2">
                        <x-icon name="sparkles" class="size-4 text-brand"/>
                        <h2 class="text-sm font-semibold">{{ __('Packing List cədvəli') }}</h2>
                        <span class="text-xs text-muted" x-text="t.rows.filter((r) => r.kind === 'item').length + ' ' + @js(__('sətir')) + ' · ' + t.columns.length + ' ' + @js(__('sütun'))"></span>
                        @if(! empty($tableData['sources']))<span class="text-xs text-faint truncate max-w-md">· {{ implode(', ', $tableData['sources']) }}</span>@endif
                        <button type="button" class="btn btn-ghost btn-sm ml-auto" @click="addCol()"><x-icon name="plus" class="size-4"/> {{ __('Sütun') }}</button>
                    </header>
                    @if(! empty($tableData['warnings']))
                        <ul class="px-4 py-3 border-b border-line bg-saffron/10 text-xs space-y-1">
                            @foreach($tableData['warnings'] as $w)<li class="flex gap-2"><x-icon name="alert" class="size-3.5 text-saffron shrink-0 mt-px"/>{{ $w }}</li>@endforeach
                        </ul>
                    @endif
                    <div class="overflow-auto max-h-[70vh]">
                        <table class="table-g text-xs">
                            <thead class="sticky top-0 z-10 bg-surface">
                            <tr>
                                <th class="w-24">{{ __('Növ') }}</th>
                                <template x-for="(c, ci) in t.columns" :key="ci">
                                    <th class="min-w-28 align-top !normal-case !tracking-normal">
                                        <input x-model="c.label" class="input !h-7 !text-xs font-semibold" aria-label="{{ __('Sütunun adı') }}">
                                        <div class="mt-1 flex gap-1">
                                            <select x-model="c.role" class="input !h-6 !text-[10px] !py-0" aria-label="{{ __('Bizim sütun') }}">
                                                <template x-for="(l, r) in roles" :key="r"><option :value="r" x-text="l" :selected="r === c.role"></option></template>
                                            </select>
                                            <button type="button" class="btn btn-ghost btn-icon !size-6 text-faint hover:text-danger" @click="delCol(ci)" aria-label="{{ __('Sütunu sil') }}"><x-icon name="x" class="size-3"/></button>
                                        </div>
                                    </th>
                                </template>
                                <th class="w-16"></th>
                            </tr>
                            </thead>
                            <tbody>
                            <template x-for="(r, ri) in t.rows" :key="ri">
                                <tr :class="r.kind === 'subtotal' ? 'bg-surface-2 font-semibold' : (r.kind === 'note' ? 'bg-brand-soft/20' : '')">
                                    <td><select x-model="r.kind" class="input !h-7 !text-[11px] !py-0" aria-label="{{ __('Sətrin növü') }}">
                                        <option value="item">{{ __('Məhsul') }}</option><option value="subtotal">{{ __('Ara cəm') }}</option><option value="note">{{ __('Qeyd') }}</option></select></td>
                                    <template x-for="(v, ci) in r.cells" :key="ci">
                                        <td class="!p-1"><input x-model="r.cells[ci]" class="input !h-7 !text-xs" :class="['quantity','net','gross','pallets','packages'].includes(t.columns[ci]?.role) ? 'font-mono text-right' : ''"></td>
                                    </template>
                                    <td class="whitespace-nowrap">
                                        <button type="button" class="btn btn-ghost btn-icon !size-6" @click="addRow(ri)" aria-label="{{ __('Altına sətir əlavə et') }}"><x-icon name="plus" class="size-3"/></button>
                                        <button type="button" class="btn btn-ghost btn-icon !size-6 text-faint hover:text-danger" @click="delRow(ri)" aria-label="{{ __('Sətri sil') }}"><x-icon name="trash" class="size-3"/></button>
                                    </td>
                                </tr>
                            </template>
                            </tbody>
                        </table>
                    </div>
                    <footer class="px-4 py-3 border-t border-line grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                        @foreach(['quantity' => 'TOTAL QTY', 'uom' => 'UOM', 'net' => 'Netto (kg)', 'gross' => 'Brutto (kg)', 'pallets' => 'Pallets', 'packages' => 'Packages'] as $k => $l)
                            <label class="block"><span class="text-[11px] text-muted">{{ $l }}</span><input x-model="t.totals.{{ $k }}" class="input !h-8 font-mono text-right"></label>
                        @endforeach
                    </footer>
                </section>
                <section class="card p-5 grid sm:grid-cols-[minmax(0,1fr)_auto] gap-4 items-end">
                    <x-field :label="__('Qeyd')" name="notes"><textarea name="notes" rows="2" class="input text-sm">{{ old('notes', $doc->notes) }}</textarea></x-field>
                    @if($canEdit)<button class="btn btn-primary"><x-icon name="check" class="size-4"/> {{ __('Yadda saxla') }}</button>@endif
                </section>
            @else
            {{-- Pallets --}}
            <div class="space-y-4">
                <template x-for="(p, i) in pallets" :key="i">
                    <section class="card overflow-hidden">
                        <header class="flex flex-wrap items-end gap-3 px-4 py-3 border-b border-line bg-surface-2/50">
                            <label class="block w-36"><span class="text-[11px] text-muted">{{ __('Palet') }}</span>
                                <input :name="`pallets[${i}][title]`" x-model="p.title" class="input !h-9 font-semibold" required></label>
                            <label class="block flex-1 min-w-[200px]"><span class="text-[11px] text-muted">{{ __('Colli və ölçü') }}</span>
                                <input :name="`pallets[${i}][packing]`" x-model="p.packing" class="input !h-9 font-mono" placeholder="4 colli  115 x 115 x 105"></label>
                            <label class="block w-36"><span class="text-[11px] text-muted">{{ __('Paletlə çəki, kg') }}</span>
                                <input :name="`pallets[${i}][weight]`" x-model="p.weight" inputmode="decimal" class="input !h-9 font-mono text-right"></label>
                            <div class="flex gap-1 ml-auto">
                                <button type="button" class="btn btn-ghost btn-sm" @click="copyPallet(i)"><x-icon name="layers" class="size-4"/> {{ __('Paleti kopyala') }}</button>
                                <button type="button" class="btn btn-ghost btn-icon btn-sm text-danger" @click="removePallet(i)" :disabled="pallets.length === 1" aria-label="{{ __('Paleti sil') }}"><x-icon name="trash" class="size-4"/></button>
                            </div>
                        </header>
                        <div class="overflow-x-auto">
                            <table class="table-g text-sm">
                                <thead><tr>
                                    <th class="w-8">No.</th><th class="w-32">{{ __('Kod') }}</th><th>Description</th><th class="w-28">{{ __('Qablaşdırma') }}</th>
                                    <th class="w-36">Quantity</th><th class="w-36">Total</th><th class="w-28">{{ __('Qablaşdırma ilə çəki') }}</th><th class="w-10"></th>
                                </tr></thead>
                                <tbody>
                                <template x-for="(it, j) in p.items" :key="j">
                                    <tr>
                                        <td class="text-muted font-mono" x-text="j + 1"></td>
                                        <td><input :name="`pallets[${i}][items][${j}][code]`" x-model="it.code" class="input !h-8 font-mono text-xs" placeholder="510.1637.03"></td>
                                        <td><input :name="`pallets[${i}][items][${j}][description]`" x-model="it.description" class="input !h-8" required></td>
                                        <td><input :name="`pallets[${i}][items][${j}][package]`" x-model="it.package" @change="fillTotal(it)" class="input !h-8 font-mono text-xs" placeholder="200 kg"></td>
                                        <td><div class="flex gap-1"><input :name="`pallets[${i}][items][${j}][quantity]`" x-model="it.quantity" @change="fillTotal(it)" inputmode="decimal" class="input !h-8 font-mono text-right">
                                            <input :name="`pallets[${i}][items][${j}][qty_unit]`" x-model="it.qty_unit" class="input !h-8 !w-16 text-xs"></div></td>
                                        <td><div class="flex gap-1"><input :name="`pallets[${i}][items][${j}][total]`" x-model="it.total" inputmode="decimal" class="input !h-8 font-mono text-right">
                                            <input :name="`pallets[${i}][items][${j}][total_unit]`" x-model="it.total_unit" class="input !h-8 !w-14 text-xs"></div></td>
                                        <td><input :name="`pallets[${i}][items][${j}][weight]`" x-model="it.weight" inputmode="decimal" class="input !h-8 font-mono text-right"></td>
                                        <td><button type="button" class="btn btn-ghost btn-icon btn-sm text-danger" @click="removeItem(p, j)" :disabled="p.items.length === 1" aria-label="{{ __('Sətri sil') }}"><x-icon name="x" class="size-4"/></button></td>
                                    </tr>
                                </template>
                                </tbody>
                            </table>
                        </div>
                        <div class="px-4 py-2 border-t border-line"><button type="button" class="btn btn-ghost btn-sm" @click="addItem(p)"><x-icon name="plus" class="size-4"/> {{ __('Məhsul əlavə et') }}</button></div>
                    </section>
                </template>
                <button type="button" class="btn btn-secondary" @click="addPallet()"><x-icon name="plus" class="size-4"/> {{ __('Palet əlavə et') }}</button>
            </div>

            <div class="grid lg:grid-cols-[minmax(0,1fr)_320px] gap-6 items-start">
                {{-- Check against the proforma --}}
                <section class="card p-5">
                    <h2 class="text-sm font-semibold mb-1">{{ __('Proforma ilə yoxlama') }}</h2>
                    <p class="text-xs text-muted mb-3">{{ __('Hər məhsul üzrə paletlərdəki «Total» cəmi proformadakı miqdarla müqayisə olunur (təsvir eyni olmalıdır).') }}</p>
                    <table class="table-g text-sm">
                        <thead><tr><th>{{ __('Məhsul') }}</th><th class="!text-right">{{ __('Proformada') }}</th><th class="!text-right">{{ __('Paletlərdə') }}</th><th class="!text-right">{{ __('Fərq') }}</th></tr></thead>
                        <tbody>
                        <template x-for="e in expected" :key="e.description">
                            <tr>
                                <td x-text="e.description"></td>
                                <td class="num" x-text="fmt(e.quantity) + ' ' + e.uom"></td>
                                <td class="num" x-text="fmt(packedTotal(e.description))"></td>
                                <td class="num font-medium" :class="Math.abs(packedTotal(e.description) - e.quantity) < 0.001 ? 'text-success' : 'text-danger'"
                                    x-text="Math.abs(packedTotal(e.description) - e.quantity) < 0.001 ? '✓' : fmt(packedTotal(e.description) - e.quantity)"></td>
                            </tr>
                        </template>
                        </tbody>
                    </table>
                </section>
                <section class="card p-5 space-y-2 text-sm">
                    <div class="flex justify-between"><span class="text-muted">{{ __('Paletlər') }}</span><span class="font-mono font-semibold" x-text="pallets.length"></span></div>
                    <div class="flex justify-between"><span class="text-muted">{{ __('Qablaşdırma ilə çəki') }}</span><span class="font-mono" x-text="fmt(packed()) + ' kg'"></span></div>
                    <div class="flex justify-between border-t border-line pt-2"><span class="font-semibold">{{ __('Paletlə ümumi çəki') }}</span><span class="font-mono font-semibold" x-text="fmt(weight()) + ' kg'"></span></div>
                    <x-field :label="__('Qeyd')" name="notes" class="pt-2"><textarea name="notes" rows="2" class="input text-sm">{{ old('notes', $doc->notes) }}</textarea></x-field>
                    @if($canEdit)<button class="btn btn-primary w-full"><x-icon name="check" class="size-4"/> {{ __('Yadda saxla') }}</button>@endif
                </section>
            </div>
            @endif
        </fieldset>
    </form>

    @include('partials.history', ['history' => $history])
</x-layouts.app>
