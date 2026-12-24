@php
    $map = collect($analysis['map'])->map(fn ($c) => (int) $c)->all();
    $missing = collect($fields)->filter(fn ($f, $k) => ! array_key_exists($k, $map))->keys()->all();
    $requiredMissing = collect($fields)->filter(fn ($f, $k) => $f[1] && ! array_key_exists($k, $map))->keys()->all();
    $rowErrors = session('import_errors', []);
    $initialRows = old('rows', $rows);
    $currencies = config('glaust.currencies');
    $documents = $analysis['documents'] ?? [];   // several files: their goods become one invoice
    $docTotals = $documents ? array_map(fn ($d) => ['name' => $d['name'], 'total' => (float) ($d['total'] ?? 0)], $documents) : [['name' => '', 'total' => (float) ($analysis['document_total'] ?? 0)]];
    $printedTotals = max(array_column($docTotals, 'total')) > 0;
    $adjustments = collect($documents ?: [$analysis])->filter(fn ($d) => ! empty($d['adjustments']))
        ->map(fn ($d) => ($documents ? $d['name'].' — ' : '').collect($d['adjustments'])->map(fn ($x) => $x['label'].($x['percent'] !== '' ? ' '.$x['percent'].'%' : '').' '.($x['amount'] < 0 ? '−' : '+').num(abs($x['amount'])))->implode('; '));
@endphp
<x-layouts.app :title="__('Faktura importu — yoxlama')" wide>
    <x-page-header :title="$additional ? __('Əlavə invoice — yoxlayın və təsdiq edin') : __('Satıcının fakturası — yoxlayın və təsdiq edin')" :back="route('deals.show', $deal)"
                   :subtitle="$import['name'].' · '.(! empty($analysis['ai']) ? __('AI oxudu').(! empty($analysis['seller']) ? ' · '.$analysis['seller'] : '') : '').($analysis['sheet'] ? __('vərəq').' «'.$analysis['sheet'].'»' : '').($analysis['header_row'] ? ' · '.__('başlıq sətri').' '.$analysis['header_row'] : '').' · Sifariş '.$deal->code"/>

    <form method="POST" action="{{ route('invoices.import.confirm', [$deal, $token]) }}" class="space-y-6" x-data="{
            raw: @js($analysis['raw']),
            headers: @js($analysis['headers']),
            map: @js((object) $map),
            rows: @js(array_values($initialRows)),
            fields: @js(collect($fields)->map(fn ($f) => ['label' => $f[0], 'required' => $f[1]])),
            codes: ['proforma', 'product_code', 'hs_code', 'line_no'],
            number: @js((string) old('number', $analysis['number'])),
            edited: false,
            busy: false,
            partyOk: {{ $warnings && ! old('party_ok') ? 'false' : 'true' }},
            docs: @js($docTotals),   {{-- the uploaded documents: name and the final amount printed on each --}}
            keepDiff: false,
            proforma: @js(old('needs_proforma') === null ? null : (string) (int) old('needs_proforma')),   {{-- must be answered: nothing is chosen beforehand --}}
            asked: {{ $errors->has('needs_proforma') ? 'true' : 'false' }},
            ask() { this.asked = true; this.$refs.proforma.scrollIntoView({ behavior: 'smooth', block: 'center' }); },
            before: null,
            {{-- a document's final amount against its lines as they are now (edited or not) --}}
            of(d) { return this.rows.filter(r => (r.doc ?? 0) == d); },
            sumOf(d) { return Math.round(this.of(d).reduce((s, r) => s + (this.num(r.total) ?? this.derivedTotal(r) ?? 0), 0) * 100) / 100; },
            diff(d) { return this.docs[d].total > 0 && this.of(d).length ? Math.round((this.docs[d].total - this.sumOf(d)) * 100) / 100 : 0; },
            differing() { return this.docs.map((x, d) => d).filter(d => Math.abs(this.diff(d)) > 0.05); },
            differs() { return this.differing().length > 0; },
            diffPct(d) { const s = this.sumOf(d); return s > 0 ? Math.abs(this.diff(d)) / s * 100 : 0; },
            {{-- each line takes its share: Total by its part of the sum, Unit Price = Total / Quantity; the cents left over go to the largest line --}}
            spread() {
                const old = this.rows.map(r => ({ unit_price: r.unit_price, total: r.total }));
                for (const d of this.differing()) {
                    const s = this.sumOf(d), rows = this.of(d); if (! (s > 0)) continue;
                    let left = Math.round(this.docs[d].total * 100), big = null, top = -1;
                    for (const r of rows) {
                        const t = this.num(r.total) ?? this.derivedTotal(r); if (t === null) continue;
                        const c = Math.round(t / s * this.docs[d].total * 100);
                        r.total = (c / 100).toFixed(2); left -= c;
                        if (c > top) { top = c; big = r; }
                    }
                    if (big && left !== 0) big.total = ((top + left) / 100).toFixed(2);
                    for (const r of rows) { const q = this.num(r.quantity), t = this.num(r.total); if (q > 0 && t !== null) r.unit_price = String(Math.round(t / q * 10000) / 10000); }
                }
                this.before = old; this.edited = true;
            },
            unspread() { this.rows.forEach((r, i) => Object.assign(r, this.before[i] ?? {})); this.before = null; },
            currency: @js(old('currency', $analysis['currency'] ?? $deal->currency ?? 'EUR')),
            init() { if (this.docs.length === 1) this.fillNumber(''); },
            {{-- the number above goes to the lines that have none of their own (or still carry the previous one) --}}
            fillNumber(before) { for (const r of this.rows) { const p = String(r.proforma ?? '').trim(); if (p === '' || p === before) r.proforma = this.number.trim(); } },
            num(v) { if (v === null || v === undefined) return null; let s = String(v).replace(/[\s ]/g, ''); s = s.includes(',') && s.lastIndexOf('.') > s.lastIndexOf(',') ? s.replaceAll(',', '') : (s.includes('.') && s.includes(',') ? s.replaceAll('.', '') : s).replace(',', '.'); if (s === '') return null; const n = parseFloat(s); return isNaN(n) ? null : n; },
            text(v) { if (v === null || v === undefined) return ''; if (typeof v === 'number' && Number.isInteger(v)) return String(v); return String(v).trim(); },
            build() {
                const out = [];
                for (const r of this.raw) {
                    const line = { row: r.r, doc: r.d ?? 0 };
                    for (const f of Object.keys(this.fields)) {
                        const c = this.map[f];
                        line[f] = (c === undefined || c === null || c === '') ? '' : this.text(r.c[c]);
                    }
                    if (line.description === '' && line.quantity === '') continue;
                    out.push(line);
                }
                this.rows = out;
                this.before = null;
                if (this.docs.length === 1) this.fillNumber('');
                this.edited = false;
            },
            setColumn(f, v) { if (v === '') delete this.map[f]; else this.map[f] = parseInt(v); this.build(); },
            empty(r, f) { return String(r[f] ?? '').trim() === ''; },
            derivedTotal(r) { const q = this.num(r.quantity), p = this.num(r.unit_price); return q !== null && p !== null ? Math.round(q * p * 100) / 100 : null; },
            recalc(r) { const d = this.derivedTotal(r); if (d !== null) r.total = d.toFixed(2); },
            mismatch(r) { const t = this.num(r.total), d = this.derivedTotal(r); return t !== null && d !== null && Math.abs(t - d) > Math.max(0.05, Math.abs(t) * 0.005); },
            problem(r) {
                if (this.empty(r, 'description')) return true;
                const q = this.num(r.quantity); if (q === null || q <= 0) return true;
                if (this.num(r.unit_price) === null && this.num(r.total) === null) return true;
                return this.mismatch(r);
            },
            sum() { return Math.round(this.rows.reduce((s, r) => s + (this.num(r.total) ?? this.derivedTotal(r) ?? 0), 0) * 100) / 100; },
            add() { this.rows.push({ row: 0, doc: this.rows.at(-1)?.doc ?? 0, proforma: this.docs.length > 1 ? (this.rows.at(-1)?.proforma ?? '') : this.number.trim(), line_no: '', product_code: '', description: '', hs_code: '', quantity: '', uom: this.rows.at(-1)?.uom || '', unit_price: '', total: '' }); this.before = null; this.edited = true; },
            remove(i) { this.rows.splice(i, 1); this.before = null; this.edited = true; },
            fmt: (v) => glaustFmt.fmt(v, 2),
         }" @submit="if (proforma === null) { $event.preventDefault(); ask(); } else busy = true"
         @beforeunload.window="if (! busy && proforma === null) { $event.preventDefault(); $event.returnValue = ''; ask(); }">
        @csrf

        {{-- The question that has no default: without an answer nothing is saved and the browser asks before leaving --}}
        <fieldset x-ref="proforma" data-testid="proforma-question" class="card p-5 border-2 transition-colors" :class="proforma === null ? (asked ? 'border-danger bg-danger-soft/40' : 'border-saffron bg-saffron-soft/40') : 'border-line'">
            <legend class="sr-only">{{ __('Proformaya ehtiyac varmı?') }}</legend>
            <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
                <div class="flex-1 min-w-[240px]">
                    <h2 class="text-base font-semibold flex items-center gap-2"><x-icon name="alert" class="size-5 text-saffron" x-show="proforma === null"/> {{ __('Proformaya ehtiyac varmı?') }} <span class="text-danger">*</span></h2>
                    <p class="text-xs text-ink-2">{{ __('«Xeyr» seçsəniz, proforma sənədlər siyahısında olmayacaq. Cavab vermədən fakturanı yaratmaq olmur.') }}</p>
                    <p class="text-xs font-medium text-danger mt-1" x-show="asked && proforma === null" x-cloak role="alert">{{ __('Proformaya ehtiyac olub-olmadığını seçin.') }}</p>
                </div>
                <div class="flex gap-2">
                    @foreach(['1' => __('Bəli'), '0' => __('Xeyr')] as $val => $label)
                        <label class="btn cursor-pointer has-[:focus-visible]:ring-2" :class="proforma === '{{ $val }}' ? 'btn-primary' : 'btn-secondary'">
                            <input type="radio" name="needs_proforma" value="{{ $val }}" x-model="proforma" class="sr-only">{{ $label }}
                        </label>
                    @endforeach
                </div>
            </div>
        </fieldset>
        <input type="hidden" name="rows_json" :value="JSON.stringify(rows)">

        {{-- «Əlavə invoice»: no logistics, only our commission — the same Total × % as on the main invoice --}}
        @if($additional)
            @php $mainRate = $main && $main->hasRub() ? '1 '.$main->currency.' = '.rate_fmt($main->fx_rate).' '.\App\Support\Invoices\RubConverter::target($main) : null; @endphp
            <section class="card p-5 border-2 border-brand/40 bg-brand-soft/30" data-testid="additional-commission">
                <div class="flex flex-wrap items-end gap-x-6 gap-y-3">
                    <div class="flex-1 min-w-[240px]">
                        <h2 class="text-base font-semibold flex items-center gap-2"><x-icon name="plus" class="size-5 text-brand"/> {{ __('Əlavə invoice — yalnız komissiya') }}</h2>
                        <p class="text-xs text-ink-2">{{ __('Logistika yoxdur. Komissiya əsas fakturadakı kimi hesablanır: hər sətir Total × faiz. Kurs və yuvarlaqlaşdırma əsas fakturadan götürülür; alıcı üçün sənədlər dərhal hazırlanır.') }}</p>
                        @if($main)
                            <p class="text-xs text-muted mt-1">{{ __('Əsas faktura') }}: <b class="font-mono">{{ $main->number }}</b> · {{ __('komissiya') }} {{ $main->commissionLabel() }}%@if($mainRate) · {{ $mainRate }}@endif</p>
                        @endif
                    </div>
                    <div class="w-44">
                        <label class="field-label" for="ad-rate">{{ __('Komissiya faizi') }} <span class="text-danger">*</span></label>
                        <div class="relative">
                            <input id="ad-rate" name="commission_rate" value="{{ old('commission_rate', $main?->commissionLabel()) }}" required inputmode="decimal" placeholder="3,5" autocomplete="off"
                                   class="input font-mono text-right !pr-9 @error('commission_rate') is-invalid @enderror">
                            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-muted font-mono pointer-events-none">%</span>
                        </div>
                        @error('commission_rate')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>
        @endif

        {{-- The document's parties are not this Trade's --}}
        @if($warnings)
            <section class="card border-danger/50 bg-danger-soft/40 p-5" role="alert" data-testid="party-warning">
                <h2 class="font-semibold text-danger flex items-center gap-2"><x-icon name="alert" class="size-5"/> {{ __('Diqqət: sənəd bu sifarişə aid olmaya bilər') }}</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach($warnings as $w)
                        @if($w['side'] === 'currency')
                            <li>{{ __('Sənədlərin valyutası fərqlidir:') }} <b>{{ $w['found'] }}</b>. {{ __('Bir fakturada bir valyuta olur, məbləğlər çevrilmir. Fərqli valyutadakı sənədi ayrıca import edin.') }}</li>
                            @continue
                        @endif
                        <li>@if($w['file'] ?? null)<span class="font-mono text-xs">{{ $w['file'] }}</span> · @endif{{ $w['side'] === 'seller' ? __('Sənəddə satıcı') : __('Sənəd kimə yazılıb') }}: <b>{{ $w['found'] }}</b>.
                            {{ $w['side'] === 'seller' ? __('Sifarişdə satıcı') : __('Seçilmiş şirkət') }}: <b>{{ $w['expected'] }}</b>.
                            @if($w['other'])<span class="block text-danger">{{ __('Bu sənəd sizin başqa şirkətiniz üçündür: :c.', ['c' => $w['other']]) }}</span>@endif</li>
                    @endforeach
                </ul>
                <label class="mt-4 flex items-start gap-2 text-sm font-medium cursor-pointer">
                    <input type="checkbox" name="party_ok" value="1" x-model="partyOk" class="mt-0.5 size-4"> {{ __('Yoxladım, sənəd bu sifariş üçün düzgündür') }}
                </label>
            </section>
        @endif

        @if($documents)
            {{-- Several documents: what came from each --}}
            <section class="card overflow-hidden" data-testid="documents">
                <header class="px-5 py-4 bg-brand-soft border-b-2 border-brand/30 border-l-4 border-l-brand">
                    <h2 class="text-base font-semibold text-brand-ink flex items-center gap-2"><x-icon name="sparkles" class="size-5"/> {{ __(':n sənəd oxundu — malların hamısı bir fakturada', ['n' => count($documents)]) }}</h2>
                    <p class="text-xs text-ink-2">{{ __('Aşağıdakı cədvəldə «Proforma №» sütunu malın hansı sənəddən olduğunu göstərir. Təsdiq edəndə bir faktura yaranır, faylların hamısı ona əlavə olunur.') }}</p>
                </header>
                <div class="overflow-x-auto">
                    <table class="table-g text-sm">
                        <thead><tr><th>{{ __('Sənəd') }}</th><th>{{ __('Proforma №') }}</th><th>{{ __('Tarix') }}</th><th class="!text-right">{{ __('Sətir') }}</th><th class="!text-right">{{ __('Sətirlərin cəmi') }}</th><th class="!text-right">{{ __('Final məbləğ') }}</th></tr></thead>
                        <tbody>
                        @foreach($documents as $i => $d)
                            <tr>
                                <td>{{ $d['name'] }}@if(! empty($d['notes']))<div class="text-xs text-saffron">{{ __('AI-ın qeydi') }}: {{ $d['notes'] }}</div>@endif</td>
                                <td class="font-mono">{{ $d['number'] ?: '—' }}@if($d['number_from_name'] ?? false)<div class="text-[11px] text-saffron font-sans">{{ __('faylın adından') }}</div>@endif</td>
                                <td class="font-mono">{{ ! empty($d['invoice_date']) ? azdate($d['invoice_date']) : '—' }}</td>
                                <td class="font-mono text-right" x-text="of({{ $i }}).length"></td>
                                <td class="font-mono text-right"><span x-text="fmt(sumOf({{ $i }}))"></span> {{ $d['currency'] ?? '' }}</td>
                                <td class="font-mono text-right">{{ ! empty($d['total']) ? num($d['total']).' '.($d['currency'] ?? '') : '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        {{-- What was taken from where --}}
        <section class="card overflow-hidden" @if($documents && ! $printedTotals && ! $missing) hidden @endif>
            @unless($documents)
            <header class="px-5 py-4 bg-brand-soft border-b-2 border-brand/30 border-l-4 border-l-brand">
                <h2 class="text-base font-semibold text-brand-ink flex items-center gap-2"><x-icon name="sparkles" class="size-5"/> {{ __('Faylı analiz etdim — bu sütunları götürdüm') }}</h2>
                <p class="text-xs text-ink-2">{{ __('Hər sahənin hansı sütundan götürüldüyünü yoxlayın; səhvdirsə başqa sütun seçin. Tapılmayan sahələri cədvəldə əl ilə doldura bilərsiniz.') }}</p>
            </header>
            <div class="p-5 grid sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3">
                @foreach($fields as $key => [$label, $required])
                    <label class="rounded-xl border px-3 py-2.5 space-y-1.5" :class="map[@js($key)] === undefined ? '{{ $required ? 'border-danger/50 bg-danger-soft/40' : 'border-saffron/50 bg-saffron-soft/40' }}' : 'border-line bg-surface'">
                        <span class="flex items-center justify-between gap-2 text-xs font-semibold">
                            <span>{{ $label }}@if($required)<span class="text-danger">*</span>@endif</span>
                            <span x-show="map[@js($key)] === undefined" class="{{ $required ? 'text-danger' : 'text-saffron' }} font-normal">{{ __('tapılmadı') }}</span>
                            <span x-show="map[@js($key)] !== undefined" x-cloak class="text-success font-normal">✓ {{ __('götürüldü') }}</span>
                        </span>
                        <select class="input !h-9 text-sm" @change="setColumn(@js($key), $event.target.value)">
                            <option value="" @selected(! array_key_exists($key, $map))>{{ __('— yoxdur, əl ilə —') }}</option>
                            @foreach($analysis['headers'] as $i => $h)
                                <option value="{{ $i }}" @selected(($map[$key] ?? null) === $i)>{{ $h }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
            @endunless
            @if($requiredMissing || $missing)
                <div class="mx-5 {{ $documents ? 'mt-5' : '' }} mb-5 rounded-xl border border-saffron/40 bg-saffron-soft/50 px-4 py-3 text-sm" role="status">
                    <b>{{ __('Faylda tapılmayan data:') }}</b> {{ collect($missing)->map(fn ($k) => $fields[$k][0])->implode(', ') }}.
                    {{ __('Bunları aşağıdakı cədvəldə əl ilə əlavə edə bilərsiniz.') }}
                    @if(in_array('total', $missing, true) || in_array('unit_price', $missing, true))
                        {{ __('Total və ya Unit Price-dan biri varsa, digəri Quantity ilə hesablanacaq.') }}
                    @endif
                </div>
            @endif
            @if(! empty($analysis['ai']))
                <div class="mx-5 mb-5 rounded-xl border border-brand/30 bg-brand-soft/40 px-4 py-3 text-sm flex gap-2" role="status">
                    <x-icon name="sparkles" class="size-4 text-brand shrink-0 mt-0.5"/>
                    <div>{{ __('Faktura PDF-dən AI ilə oxundu. Hər sətri sənədlə tutuşdurun: ölçülər təsvirə yazılıb, rəqəmlər bizim formatdadır; Quantity × Unit Price = Total hər sətirdə yoxlanılır.') }}
                        @if(! empty($analysis['notes']))<div class="mt-1 font-medium text-saffron">{{ __('AI-ın qeydi') }}: {{ $analysis['notes'] }}</div>@endif
                    </div>
                </div>
            @elseif(! $documents && ! $analysis['header_row'])
                <p class="mx-5 mb-5 text-sm text-muted">{{ __('Başlıq sətri tanınmadı — faylın bütün sətirləri göstərilir; yuxarıda hər sahə üçün sütunu seçin.') }}</p>
            @endif
                {{-- the final amount printed on a document is not the sum of its lines --}}
                @if($printedTotals)
                    <div class="mx-5 mb-5 {{ $documents ? 'mt-5' : '' }} rounded-xl border border-saffron/50 bg-saffron-soft/50 px-4 py-3 text-sm" role="alert" x-show="differs()" x-cloak data-testid="total-differs">
                        <div class="font-semibold flex items-center gap-2"><x-icon name="alert" class="size-4 text-saffron"/> {{ __('Final məbləğ sətirlərin cəminə bərabər deyil') }}</div>
                        <template x-for="d in differing()" :key="d">
                        <dl class="mt-2 flex flex-wrap gap-x-6 gap-y-1">
                            <div class="font-medium" x-show="docs.length > 1" x-text="docs[d].name"></div>
                            <div><dt class="inline text-muted">{{ __('Sətirlərin cəmi:') }}</dt> <dd class="inline font-mono" x-text="fmt(sumOf(d)) + ' ' + currency"></dd></div>
                            <div><dt class="inline text-muted">{{ __('Sənəddə final məbləğ:') }}</dt> <dd class="inline font-mono" x-text="fmt(docs[d].total) + ' ' + currency"></dd></div>
                            <div><dt class="inline text-muted" x-text="diff(d) < 0 ? @js(__('Azalma (endirim):')) : @js(__('Artım:'))"></dt> <dd class="inline font-mono font-semibold" x-text="(diff(d) < 0 ? '−' : '+') + fmt(Math.abs(diff(d))) + ' ' + currency + ' (' + fmt(diffPct(d)) + '%)'"></dd></div>
                        </dl>
                        </template>
                        @if($adjustments->isNotEmpty())
                            <p class="mt-1 text-ink-2">{{ __('Sənəddə yazılıb:') }} {{ $adjustments->implode(' · ') }}</p>
                        @else
                            <p class="mt-1 text-ink-2">{{ __('Sənəddə səbəbi yazılmayıb — sətirləri də yoxlayın.') }}</p>
                        @endif
                        <div class="mt-3 flex flex-wrap items-center gap-2" x-show="!keepDiff">
                            <span class="font-medium">{{ __('Fərqi sətirlərə proporsional bölək?') }}</span>
                            <button type="button" class="btn btn-primary btn-sm" @click="spread()">{{ __('Bəli, hesabla') }}</button>
                            <button type="button" class="btn btn-secondary btn-sm" @click="keepDiff = true">{{ __('Xeyr, belə qalsın') }}</button>
                        </div>
                        <p class="mt-1 text-xs text-muted" x-show="!keepDiff">{{ __('«Bəli» seçsəniz, hər sətrin Unit Price və Total-ı elə dəyişir ki, cəm final məbləğə bərabər olsun.') }}</p>
                        <p class="mt-3" x-show="keepDiff">{{ __('Faktura sətirlərin cəmi ilə yaranacaq.') }} <button type="button" class="text-brand-ink underline" @click="keepDiff = false">{{ __('Dəyiş') }}</button></p>
                    </div>
                    <div class="mx-5 mb-5 rounded-xl border border-success/40 bg-success-soft/50 px-4 py-3 text-sm" role="status" x-show="before && ! differs()" x-cloak>
                        ✓ {{ __('Fərq sətirlərə bölündü: cəm final məbləğə bərabərdir.') }} <button type="button" class="text-brand-ink underline" @click="unspread()">{{ __('Geri qaytar') }}</button>
                    </div>
                @endif
        </section>

        {{-- Invoice details --}}
        <section class="card p-5">
            <div class="grid sm:grid-cols-3 gap-4">
                <x-field :label="$documents ? __('Fakturanın nömrəsi') : __('Proforma nömrəsi (sətirdə yoxdursa)')" name="number">
                    <input name="number" :value="number" @input="const before = number.trim(); number = $event.target.value; if (docs.length === 1) fillNumber(before)" class="input font-mono" placeholder="{{ __('məs: 10040') }}">
                    @unless($analysis['number'])<p class="text-[11px] text-saffron mt-1">{{ __('Faylda nömrə tapılmadı — yazın (və ya cədvəldə «Proforma №» sütununu doldurun).') }}</p>@endunless
                    @if($analysis['number_from_name'] ?? false)<p class="text-[11px] text-saffron mt-1" data-testid="number-from-name">{{ __('Sənədin içində nömrə tapılmadı — faylın adından götürüldü. Yoxlayın.') }}</p>@endif
                </x-field>
                <x-field :label="__('Faktura tarixi')" name="invoice_date" required>
                    <input type="date" name="invoice_date" value="{{ old('invoice_date', $analysis['invoice_date'] ?? $import['invoice_date']) }}" max="{{ today()->toDateString() }}" class="input" required>
                </x-field>
                <x-field :label="__('Valyuta')" name="currency">
                    <select name="currency" class="input" @change="currency = $event.target.value">@foreach($currencies as $c)<option value="{{ $c }}" @selected(old('currency', $analysis['currency'] ?? $deal->currency ?? 'EUR') === $c)>{{ $c }}</option>@endforeach</select>
                    <p class="text-[11px] mt-1 {{ $analysis['currency'] ? 'text-muted' : 'text-saffron' }}">{{ $analysis['currency'] ? __('Fayldan götürüldü') : __('Faylda valyuta tapılmadı — yoxlayın') }}</p>
                </x-field>
            </div>
        </section>

        {{-- The seller's payment terms --}}
        <section class="card p-5">
            <h2 class="text-base font-semibold">{{ __('Satıcıya ödəniş şərtləri') }}</h2>
            <p class="text-xs text-muted mb-4">{{ empty($analysis['ai']) && ! collect($documents)->contains(fn ($d) => ! empty($d['ai'])) ? __('İstəyə bağlı: hissələri yazsanız, ödəniş vaxtı yaxınlaşanda xatırlatma gəlir.') : (empty($analysis['payments']) ? __('Sənəddə ödəniş şərti tapılmadı. İstəsəniz, əl ilə yazın.') : __('Sənəddən oxundu — yoxlayın. Tarix yazılan hissə üçün xatırlatma gəlir.')) }}</p>
            @include('invoices._plan_rows', ['plan' => old('plan_present') ? (array) old('plan', []) : ($analysis['payments'] ?? []), 'terms' => old('payment_terms', $analysis['payment_terms'] ?? ''), 'total' => 'sum()', 'currency' => 'currency', 'lang' => old('payment_terms_lang', 'az')])
        </section>

        {{-- The lines --}}
        <section class="card overflow-hidden">
            <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 bg-saffron-soft border-b-2 border-saffron/40 border-l-4 border-l-saffron">
                <div>
                    <h2 class="text-base font-semibold">{{ __('Məhsul sətirləri') }} <span class="font-mono font-normal text-sm opacity-70" x-text="rows.length"></span></h2>
                    <p class="text-xs text-ink-2">{{ __('Qırmızı xanalar boşdur və ya uyğunsuzdur — doldurun. Cəm və başlıq sətirləri avtomatik çıxarılıb.') }}</p>
                </div>
                <span class="text-sm">{{ __('Cəmi:') }} <b class="font-mono" x-text="fmt(sum())"></b></span>
            </header>
            @if($rowErrors)
                <div class="mx-5 mt-4 rounded-xl border border-danger/30 bg-danger-soft/40 p-4" role="alert">
                    <div class="text-sm font-semibold text-danger mb-2">{{ __('Bu sətirlərdə çatışmayan data var (heç nə yadda saxlanmadı):') }}</div>
                    <ul class="text-xs space-y-1 max-h-48 overflow-y-auto">
                        @foreach($rowErrors as $line => $msg)
                            <li><span class="font-mono text-muted">{{ $line ? $line.__('-ci sətir') : __('Fayl') }}:</span> {{ $msg }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="overflow-x-auto">
                <table class="table-g text-sm">
                    <thead><tr>
                        <th class="w-14">{{ __('Sətir') }}</th>
                        @foreach($fields as $key => [$label, $required])
                            <th @class(['!text-right' => in_array($key, ['quantity', 'unit_price', 'total'], true)])>{{ $label }}@if($required)<span class="text-danger">*</span>@endif</th>
                        @endforeach
                        <th class="w-10"></th>
                    </tr></thead>
                    <tbody>
                    <template x-for="(r, i) in rows" :key="i">
                        <tr :class="problem(r) && 'bg-danger-soft/30'">
                            <td class="font-mono text-xs text-muted"><span x-text="r.row || '+'"></span></td>
                            @foreach($fields as $key => [$label, $required])
                                @php $isNum = in_array($key, ['quantity', 'unit_price', 'total'], true); @endphp
                                <td class="!p-1">
                                    <input aria-label="{{ $label }}" x-model="r.{{ $key }}" @input="edited = true{{ in_array($key, ['quantity', 'unit_price'], true) ? '; recalc(r)' : '' }}"
                                           @class(['input !h-8 text-sm', 'font-mono text-right w-28' => $isNum, 'min-w-[260px]' => $key === 'description', 'font-mono w-28' => in_array($key, ['proforma', 'product_code', 'hs_code'], true), 'w-14' => $key === 'line_no', 'w-20' => $key === 'uom'])
                                           @if($required) :class="(empty(r, '{{ $key }}'){{ $key === 'unit_price' ? " && empty(r, 'total')" : '' }}{{ $key === 'total' ? " && empty(r, 'unit_price') || mismatch(r)" : '' }}) && '!border-danger !bg-danger-soft/50'" @endif
                                           @if($key === 'total') :placeholder="derivedTotal(r) !== null ? fmt(derivedTotal(r)) : ''" @endif>
                                </td>
                            @endforeach
                            <td class="!p-1"><button type="button" class="btn btn-ghost btn-sm text-danger" @click="remove(i)" title="{{ __('Sətri sil') }}"><x-icon name="trash" class="size-4"/></button></td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-line flex flex-wrap items-center gap-3">
                <button type="button" class="btn btn-secondary btn-sm" @click="add()"><x-icon name="plus" class="size-4"/> {{ __('Sətir əlavə et') }}</button>
                <span class="text-xs text-muted" x-show="edited" x-cloak>{{ __('Diqqət: yuxarıda sütunu dəyişsəniz, əl ilə edilən dəyişikliklər fayldan yenidən oxunacaq.') }}</span>
            </div>
        </section>

        <div class="sticky bottom-4 z-20 flex justify-end">
            <div class="card !shadow-[var(--shadow-pop)] flex flex-wrap items-center gap-3 px-4 py-3">
                <a href="{{ route('deals.show', $deal) }}" class="btn btn-ghost">{{ __('Ləğv et') }}</a>
                <span class="text-sm text-muted hidden sm:inline"><span x-text="rows.length"></span> {{ __('sətir') }} · <span class="font-mono text-ink" x-text="fmt(sum())"></span></span>
                <span class="text-sm text-saffron" x-show="differs() && ! keepDiff" x-cloak>{{ __('Final məbləğin fərqi üçün yuxarıda seçim edin') }}</span>
                <button class="btn btn-primary" :disabled="busy || rows.length === 0 || ! partyOk || (differs() && ! keepDiff)"><x-icon name="check" class="size-4"/> {{ __('Uyğundur — təsdiq et və yarat') }}</button>
            </div>
        </div>
    </form>
</x-layouts.app>
