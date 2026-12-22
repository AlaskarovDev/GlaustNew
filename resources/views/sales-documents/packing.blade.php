{{-- Packing List in our PL form: header as on the proforma, a row per product (No, Description, HS Code, QTY, UOM, Netto, Brutto,
     pallets), TOTAL, signature — filled in by hand, or the manufacturer's list brought in by the AI with all its columns. --}}
@php
    $canEdit = auth()->user()->can('projects.update');
    // what the proforma sells, to check the list adds up to it
    $expected = collect($proforma?->lines ?? [])->map(fn ($l) => ['description' => (string) $l['description'], 'quantity' => (float) $l['quantity'], 'uom' => (string) ($l['uom'] ?? '')])->values();
@endphp
<x-layouts.app :title="'Packing List '.$doc->number" wide>
    <x-page-header :title="'Packing List № '.$doc->number" :back="route('deals.show', [$doc->deal, 'tab' => 'invoices'])"
                   :subtitle="__('Qablaşdırma siyahısı').' · '.($doc->counterparty?->name ?? '').' · Sifariş '.$doc->deal?->code">
        <x-slot:actions>
            @if($proforma)<a href="{{ route('sales-documents.show', $proforma) }}" class="btn btn-secondary"><x-icon name="contract" class="size-4"/> Proforma</a>@endif
            <a href="{{ route('sales-documents.pdf', [$doc, 'inline' => 1]) }}" target="_blank" rel="noopener" class="btn btn-secondary"><x-icon name="eye" class="size-4"/> {{ __('PDF-ə bax') }}</a>
            <a href="{{ route('sales-documents.xlsx', $doc) }}" class="btn btn-secondary"><x-icon name="sheet" class="size-4"/> {{ __('Excel yüklə') }}</a>
            <a href="{{ route('sales-documents.pdf', $doc) }}" class="btn btn-primary"><x-icon name="file-pdf" class="size-4"/> {{ __('PDF yüklə') }}</a>
        </x-slot:actions>
    </x-page-header>

    <div class="rounded-xl border border-brand/25 bg-brand-soft/50 px-4 py-3 mb-4 flex flex-wrap items-start gap-3 text-sm">
        <x-icon name="pencil" class="size-4 text-brand-ink mt-0.5 shrink-0"/>
        <div class="flex-1 min-w-[220px]">
            <b class="text-brand-ink">{{ __('Redaktə edilə bilən sənəd.') }}</b>
            {{ __('Proforma ilə birlikdə bizim PL formasında yaradılıb: hər məhsul bir sətirdir. Netto, Brutto və palet sayını daxil edin — və ya istehsalçının siyahısını aşağıda «AI ilə düzəlt» ilə gətirin.') }}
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
                <div class="flex gap-2">
                        @if($aiRun?->status === 'done')
                            <form method="POST" action="{{ route('packing-ai.undo', $doc) }}">@csrf <button class="btn btn-ghost btn-sm"><x-icon name="history" class="size-4"/> {{ __('AI dəyişikliyini geri al') }}</button></form>
                        @endif
                        <form method="POST" action="{{ route('packing-ai.clear', $doc) }}">@csrf <button class="btn btn-ghost btn-sm text-danger"><x-icon name="refresh" class="size-4"/> {{ __('Standart formaya qayıt') }}</button></form>
                </div>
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

    <form method="POST" action="{{ route('sales-documents.update', $doc) }}" class="space-y-6">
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
                    <x-field label="BUYER" name="customer_block"><textarea name="customer_block" rows="6" class="input text-sm">{{ old('customer_block', $doc->customer_block) }}</textarea></x-field>
                </section>
            </div>

            @if($errors->any())
                <div class="rounded-lg bg-danger-soft/60 text-danger text-sm px-3 py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif

                <section class="card overflow-hidden" x-data="{
                        t: @js($tableData),
                        roles: @js($roleLabels),
                        addRow(i) { this.t.rows.splice(i + 1, 0, { kind: 'item', cells: this.t.columns.map(() => '') }); },
                        delRow(i) { this.t.rows.splice(i, 1); },
                        addCol() { this.t.columns.push({ label: @js(__('Yeni sütun')), role: 'other' }); this.t.rows.forEach((r) => r.cells.push('')); },
                        delCol(c) { if (this.t.columns.length > 1) { this.t.columns.splice(c, 1); this.t.rows.forEach((r) => r.cells.splice(c, 1)); } },
                        expected: @js($expected),
                        num(v) { const n = parseFloat(String(v ?? '').replace(/[\s\u00a0]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; },
                        fmt: (v) => glaustFmt.fmt(v, 2),
                        col(role) { return this.t.columns.findIndex((c) => c.role === role); },
                        sum(role) { const i = this.col(role); if (i < 0) return null; return Math.round(this.t.rows.filter((r) => r.kind === 'item').reduce((s, r) => s + this.num(r.cells[i]), 0) * 1000) / 1000; },
                        hint(role) { const v = this.sum(role); return v === null || v === 0 ? '' : String(v); },
                        packed(desc) { const d = this.col('description'), q = this.col('quantity'); if (d < 0 || q < 0) return 0; const k = desc.trim().toLowerCase();
                            return Math.round(this.t.rows.filter((r) => r.kind === 'item' && String(r.cells[d]).trim().toLowerCase() === k).reduce((s, r) => s + this.num(r.cells[q]), 0) * 1000) / 1000; },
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
                            <label class="block"><span class="text-[11px] text-muted">{{ $l }}</span><input x-model="t.totals.{{ $k }}" :placeholder="@js($k === 'uom') ? '' : hint(@js($k))" class="input !h-8 font-mono text-right"></label>
                        @endforeach
                    </footer>
                    <p class="px-4 pb-3 -mt-1 text-[11px] text-muted">{{ __('TOTAL boş qalarsa, PDF-də sətirlərin cəmi yazılır (Netto, Brutto, paletlər).') }}</p>
                    @if($expected->isNotEmpty())
                        <details class="border-t border-line">
                            <summary class="px-4 py-2.5 text-sm cursor-pointer select-none">{{ __('Proforma ilə yoxlama') }}</summary>
                            <table class="table-g text-sm">
                                <thead><tr><th>{{ __('Məhsul') }}</th><th class="!text-right">{{ __('Proformada') }}</th><th class="!text-right">Packing List</th><th class="!text-right">{{ __('Fərq') }}</th></tr></thead>
                                <tbody>
                                <template x-for="e in expected" :key="e.description">
                                    <tr>
                                        <td x-text="e.description"></td>
                                        <td class="num" x-text="fmt(e.quantity) + ' ' + e.uom"></td>
                                        <td class="num" x-text="fmt(packed(e.description))"></td>
                                        <td class="num font-medium" :class="Math.abs(packed(e.description) - e.quantity) < 0.001 ? 'text-success' : 'text-danger'"
                                            x-text="Math.abs(packed(e.description) - e.quantity) < 0.001 ? '✓' : fmt(packed(e.description) - e.quantity)"></td>
                                    </tr>
                                </template>
                                </tbody>
                            </table>
                        </details>
                    @endif
                </section>
                <section class="card p-5 grid sm:grid-cols-[minmax(0,1fr)_auto] gap-4 items-end">
                    <x-field :label="__('Qeyd')" name="notes"><textarea name="notes" rows="2" class="input text-sm">{{ old('notes', $doc->notes) }}</textarea></x-field>
                    @if($canEdit)<button class="btn btn-primary"><x-icon name="check" class="size-4"/> {{ __('Yadda saxla') }}</button>@endif
                </section>
        </fieldset>
    </form>

    @include('partials.history', ['history' => $history])
</x-layouts.app>
