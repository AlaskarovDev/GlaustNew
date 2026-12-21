{{--
    Step 3 — EUR -> RUB for the RUR columns, on the date our invoice will be issued. Laid out like the
    company's sheet: CB EUR / CB RUB (CBAR, AZN per unit) and Proq EUR / Proq RUB (forecast, typed in);
    rate = EUR / RUB of the chosen source.
--}}
@php
    $cur = $invoice->currency;
    $to = \App\Support\Invoices\RubConverter::target($invoice);   // the Trade's sale currency
    $failed = $errors->hasAny(['fx_source', 'fx_date', 'fx_base_azn', 'fx_target_azn']);
    $actual = app(\App\Support\Invoices\RubConverter::class)->actualFor($invoice);
    $today = today()->toDateString();
    $date = old('fx_date', $invoice->fx_date?->toDateString() ?? $today);
    $isForecast = $invoice->fx_source === 'forecast';
    $r = fn ($v) => $v === null ? '—' : rate_fmt($v);
@endphp
<section class="card step-card" x-data="{
        source: @js(old('fx_source', $invoice->fx_source ?? 'cbar')),
        date: @js($date),
        today: @js($today),
        base: @js((string) old('fx_base_azn', $isForecast ? rate_fmt($invoice->fx_base_azn) : '')),
        rub: @js((string) old('fx_target_azn', $isForecast ? rate_fmt($invoice->fx_target_azn) : '')),
        editing: {{ ! $invoice->hasRub() || $failed ? 'true' : 'false' }},
        rateEdit: {{ $errors->has('fx_rate') ? 'true' : 'false' }},
        roundOpen: {{ $errors->has('round_digits') ? 'true' : 'false' }}, digits: @js((string) old('round_digits', '2')),
        roundPreview(base) { const d = parseInt(this.digits, 10); return isNaN(d) || d < 0 || d > 8 ? '—' : glaustFmt.fmt(Math.round(base * 10 ** d) / 10 ** d, Math.max(d, 0)); },
        rd: @js((string) old('round_digits', $to === 'RUB' ? '2' : '')),   // as the sheet: ROUND(EUR / RUB; 2)
        result() {
            const v = this.source === 'cbar' ? (this.cbar ? this.cbar.rate : null) : this.ratio();
            if (!v) return '—';
            return this.rd === '' ? this.f4(v) : glaustFmt.fmt(Math.round(v * 10 ** +this.rd) / 10 ** +this.rd, +this.rd);
        },
        cbar: null, loading: false, error: '',
        future() { return this.date > this.today; },
        async load() {
            this.cbar = null; this.error = '';
            if (!this.date) return;
            if (this.future()) { this.source = 'forecast'; return; }
            this.loading = true;
            try {
                const d = await glaustApi('/ajax/cross-rate?from={{ $cur }}&to={{ $to }}&date=' + encodeURIComponent(this.date));
                d.ok ? (this.cbar = d) : (this.error = d.message);
            } catch (e) { this.error = e.message; }
            this.loading = false;
        },
        num(v) { return parseFloat(String(v ?? '').replace(/\s/g, '').replace(',', '.')); },
        ratio() { const a = this.num(this.base), b = this.num(this.rub); return a > 0 && b > 0 ? a / b : null; },
        canApply() { return this.source === 'cbar' ? !this.future() && !!this.cbar : !!this.ratio(); },
        dmy() { const [y, m, d] = (this.date || '').split('-'); return d ? d + '.' + m + '.' + y : '—'; },
        rf: (v) => glaustFmt.fmtRate(v),
        f4: (v) => glaustFmt.fmt(v, 4),
     }" x-init="load()">
    <header class="step-head">
        <span class="step-no">3</span>
        <div class="min-w-0">
            <h2 class="step-title">{{ $cur }} → {{ $to }} {{ __('konvertasiya') }}</h2>
            <p class="step-sub">{{ __('Fakturanın kəsiləcəyi tarixə görə') }}</p>
        </div>
        @if($invoice->hasRub())
            <span @class(['badge ml-auto shrink-0', 'badge-green' => ! $isForecast, 'badge-amber' => $isForecast])>{{ __(\App\Support\Invoices\RubConverter::SOURCES[$invoice->fx_source]) }}</span>
        @else
            <span class="badge badge-slate ml-auto shrink-0">{{ __('Gözləyir') }}</span>
        @endif
    </header>

    @if($invoice->hasRub())
        @php
            $cb = $isForecast ? $actual : ['base' => $invoice->fx_base_azn, 'rub' => $invoice->fx_target_azn];
            $d = azdate($invoice->fx_date);
            $computed = \App\Support\Invoices\RubConverter::computed($invoice);
            $overridden = \App\Support\Invoices\RubConverter::isOverridden($invoice);
            $canEdit = auth()->user()->can('projects.update');
        @endphp
        <div class="step-summary">
            <div class="flex items-center gap-2">
                <div class="step-value">1 {{ $cur }} = {{ rtrim(rtrim(rate_fmt(round((float) $invoice->fx_rate, 4)), '0'), ',') }} {{ currency_symbol($to) }}</div>
                @if($canEdit)
                    <button type="button" class="btn btn-ghost btn-icon btn-sm ml-auto" x-show="!rateEdit" @click="rateEdit = true; $nextTick(() => $refs.rate.select())"
                            aria-label="{{ __('Kursu dəyiş') }}" title="{{ __('Kursu dəyiş') }}"><x-icon name="pencil" class="size-4"/></button>
                @endif
            </div>
            @if($canEdit)
                @php $roundBase = $computed ?? (float) $invoice->fx_rate; @endphp
                <div class="mt-2">
                    <button type="button" class="btn btn-secondary btn-sm" x-show="!roundOpen" @click="roundOpen = true; $nextTick(() => $refs.digits.select())">Round</button>
                    <form method="POST" action="{{ route('invoices.rub.rate', $invoice) }}" x-show="roundOpen" x-cloak class="space-y-1.5">
                        @csrf @method('PATCH')
                        <label class="field-label" for="fx-round">{{ __('Kurs vergüldən sonra neçə rəqəmə yuvarlaqlaşdırılsın?') }}</label>
                        <div class="flex flex-wrap items-center gap-2">
                            @foreach([0, 1, 2, 3, 4] as $dg)
                                <button type="button" class="btn btn-sm" :class="digits === '{{ $dg }}' ? 'btn-primary' : 'btn-secondary'" @click="digits = '{{ $dg }}'">{{ $dg }}</button>
                            @endforeach
                            <input id="fx-round" x-ref="digits" name="round_digits" x-model="digits" type="number" min="0" max="8" class="input !h-9 font-mono text-right w-16 @error('round_digits') is-invalid @enderror">
                        </div>
                        <p class="text-xs text-muted">{{ rate_fmt(round($roundBase, 4)) }} → <span class="font-mono font-semibold text-ink" x-text="roundPreview({{ $roundBase }})"></span></p>
                        @error('round_digits')<p class="field-error">{{ $message }}</p>@enderror
                        <div class="flex gap-2">
                            <button class="btn btn-primary btn-sm"><x-icon name="check" class="size-4"/> {{ __('Tətbiq et') }}</button>
                            <button type="button" class="btn btn-ghost btn-sm" @click="roundOpen = false">{{ __('Ləğv et') }}</button>
                        </div>
                    </form>
                </div>
            @endif
            @if($overridden)
                <div class="step-meta">{{ \App\Support\Invoices\RubConverter::isRounded($invoice) ? __('Yuvarlaqlaşdırılıb, hesablanan:') : __('Əl ilə düzəldilib, hesablanan:') }} <span class="font-mono">{{ num($computed, 4) }}</span></div>
            @endif
            @if($canEdit)
                <form method="POST" action="{{ route('invoices.rub.rate', $invoice) }}" x-show="rateEdit" x-collapse {{ $errors->has('fx_rate') ? '' : 'x-cloak' }} class="mt-2 space-y-1.5">
                    @csrf @method('PATCH')
                    <label class="field-label" for="fx-rate">{{ __('Yeni kurs') }} ({{ $to }} / 1 {{ $cur }})</label>
                    <div class="flex flex-wrap gap-2">
                        <input id="fx-rate" x-ref="rate" name="fx_rate" value="{{ old('fx_rate', rate_fmt(round((float) $invoice->fx_rate, 4))) }}" inputmode="decimal" class="input !h-9 font-mono text-right flex-1 basis-28 min-w-28 @error('fx_rate') is-invalid @enderror">
                        <button class="btn btn-primary btn-sm"><x-icon name="check" class="size-4"/> {{ __('Saxla') }}</button>
                        <button type="button" class="btn btn-secondary btn-sm" @click="rateEdit = false">{{ __('Ləğv et') }}</button>
                    </div>
                    @error('fx_rate')<p class="field-error">{{ $message }}</p>@enderror
                    <p class="text-[11px] text-muted">{{ __('Bu kurs bütün RUR məbləğlərində və hesabatlarda əsas götürülür.') }}@if($computed) {{ __('Hesablanan:') }} <span class="font-mono">{{ num($computed, 4) }}</span>@endif</p>
                </form>
            @endif
            <table class="rate-table mt-2">
                <tr @class(['is-used' => ! $isForecast])><td>{{ $d }}</td><td>CB {{ $cur }}</td><td>{{ $cb ? $r($cb['base']) : __('dərc olunmayıb') }}</td></tr>
                <tr @class(['is-used' => ! $isForecast])><td>{{ $d }}</td><td>CB {{ $to }}</td><td>{{ $cb ? $r($cb['rub']) : __('dərc olunmayıb') }}</td></tr>
                @if($isForecast)
                    <tr class="gap"><td colspan="3"></td></tr>
                    <tr class="is-used"><td>{{ $d }}</td><td>{{ __('Proq') }} {{ $cur }}</td><td>{{ $r($invoice->fx_base_azn) }}</td></tr>
                    <tr class="is-used"><td>{{ $d }}</td><td>{{ __('Proq') }} {{ $to }}</td><td>{{ $r($invoice->fx_target_azn) }}</td></tr>
                    @php $pr = (float) $invoice->fx_target_azn > 0 ? (float) $invoice->fx_base_azn / (float) $invoice->fx_target_azn : null; @endphp
                    <tr class="is-used ratio"><td>{{ $d }}</td><td>{{ $cur }} / {{ $to }}</td><td>{{ $pr ? num($pr, 4) : '—' }}</td></tr>
                @endif
            </table>
            @if($isForecast && $actual)
                @php $diff = ($actual['rate'] / (float) $invoice->fx_rate - 1) * 100; @endphp
                <div class="step-meta">{{ __('CBAR ilə: 1') }} {{ $cur }} = {{ num($actual['rate'], 4) }} ₽
                    <span @class(['font-mono', 'text-danger' => $diff > 0, 'text-success' => $diff <= 0])>({{ $diff >= 0 ? '+' : '' }}{{ num($diff, 2) }}%)</span></div>
            @endif
        </div>
    @endif

    @if(auth()->user()->can('projects.update'))
        <form method="POST" action="{{ route('invoices.rub', $invoice) }}" x-show="editing" x-collapse {{ $invoice->hasRub() && ! $failed ? 'x-cloak' : '' }} class="step-form">
            @csrf
            <input type="hidden" name="fx_source" :value="source">
            <div class="space-y-1.5">
                <label class="field-label" for="fx-date">{{ __('Fakturanın kəsiləcəyi tarix') }} <span class="text-danger">*</span></label>
                <input id="fx-date" type="date" name="fx_date" x-model="date" @change="load()" class="input @error('fx_date') is-invalid @enderror">
                @error('fx_date')<p class="field-error">{{ $message }}</p>@enderror
            </div>

            <div class="segmented" role="radiogroup" aria-label="{{ __('Kurs mənbəyi') }}">
                <label :class="source === 'cbar' && 'is-on'"><input type="radio" value="cbar" x-model="source" class="sr-only"> {{ __('CBAR kursu') }}</label>
                <label :class="source === 'forecast' && 'is-on'"><input type="radio" value="forecast" x-model="source" class="sr-only"> {{ __('Proqnoz') }}</label>
            </div>

            <table class="rate-table">
                <tr :class="source === 'cbar' && 'is-used'">
                    <td x-text="dmy()"></td><td>CB {{ $cur }}</td>
                    <td><span x-show="cbar" x-text="cbar && rf(cbar.base)"></span><span x-show="!cbar" class="text-faint" x-text="loading ? '…' : '—'"></span></td>
                </tr>
                <tr :class="source === 'cbar' && 'is-used'">
                    <td x-text="dmy()"></td><td>CB {{ $to }}</td>
                    <td><span x-show="cbar" x-text="cbar && rf(cbar.rub)"></span><span x-show="!cbar" class="text-faint" x-text="loading ? '…' : '—'"></span></td>
                </tr>
                <tr class="gap"><td colspan="3"></td></tr>
                <tr :class="source === 'forecast' && 'is-used'">
                    <td x-text="dmy()"></td><td><label for="fx-base">{{ __('Proq') }} {{ $cur }}</label></td>
                    <td><input id="fx-base" name="fx_base_azn" x-model="base" :disabled="source !== 'forecast'" @focus="source = 'forecast'" inputmode="decimal" placeholder="2,0005" class="input !h-8 font-mono text-right @error('fx_base_azn') is-invalid @enderror"></td>
                </tr>
                <tr :class="source === 'forecast' && 'is-used'">
                    <td x-text="dmy()"></td><td><label for="fx-rub">{{ __('Proq') }} {{ $to }}</label></td>
                    <td><input id="fx-rub" name="fx_target_azn" x-model="rub" :disabled="source !== 'forecast'" inputmode="decimal" placeholder="0,02110" class="input !h-8 font-mono text-right @error('fx_target_azn') is-invalid @enderror"></td>
                </tr>
                <tr class="ratio" :class="source === 'forecast' && 'is-used'">
                    <td x-text="dmy()"></td><td>{{ $cur }} / {{ $to }}</td>
                    <td x-text="ratio() ? f4(ratio()) : '—'"></td>
                </tr>
            </table>
            @error('fx_base_azn')<p class="field-error">{{ $message }}</p>@enderror
            @error('fx_target_azn')<p class="field-error">{{ $message }}</p>@enderror
            <p class="text-[11px] text-muted -mt-2">{{ __('Kurslar: 1 vahid = ₼. Proqnoz seçilibsə RUR sütunları proqnoz üzərindən hesablanır.') }}</p>

            <template x-if="source === 'cbar' && future()"><p class="text-xs text-saffron">{{ __('Gələcək tarix üçün CBAR kursu hələ yoxdur — proqnoz daxil edin.') }}</p></template>
            <template x-if="source === 'cbar' && error && !future()"><p class="text-xs text-danger" x-text="error"></p></template>

            <div class="flex items-center justify-between rounded-lg bg-surface-2 px-3 py-2 text-sm">
                <span class="text-muted">1 {{ $cur }} =</span>
                <span class="font-mono font-semibold" x-text="result() + ' {{ currency_symbol($to) }}'"></span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="{{ __('Kurs vergüldən sonra neçə rəqəmə yuvarlaqlaşdırılsın?') }}" title="{{ __('Kurs vergüldən sonra neçə rəqəmə yuvarlaqlaşdırılsın?') }}">
                <span class="text-sm font-medium mr-1">Round</span>
                <input type="hidden" name="round_digits" :value="rd">
                @foreach(['' => '—', 0 => '0', 1 => '1', 2 => '2', 3 => '3', 4 => '4'] as $dg => $label)
                    <button type="button" class="btn btn-sm" :class="rd === '{{ $dg }}' ? 'btn-primary' : 'btn-secondary'" :aria-pressed="rd === '{{ $dg }}'" @click="rd = '{{ $dg }}'">{{ $label }}</button>
                @endforeach
            </div>

            <button class="btn btn-primary w-full" :disabled="!canApply()"><x-icon name="check" class="size-4"/> {{ __('Tətbiq et') }}</button>
        </form>

        @if($invoice->hasRub())
            <footer class="step-foot">
                <button type="button" class="btn btn-secondary btn-sm" @click="editing = !editing"><x-icon name="pencil" class="size-3.5"/> <span x-text="editing ? {{ \Illuminate\Support\Js::from(__('Bağla')) }} : {{ \Illuminate\Support\Js::from(__('Dəyiş')) }}"></span></button>
                <span class="text-[11px] text-faint ml-auto">{{ azdate($invoice->fx_updated_at, true) }}</span>
                <form method="POST" action="{{ route('invoices.rub.clear', $invoice) }}" data-confirm="{{ __('Konvertasiya silinsin?') }}" data-confirm-action="{{ __('Sil') }}">
                    @csrf @method('DELETE')
                    <button class="btn btn-ghost btn-icon btn-sm text-danger hover:!bg-danger-soft" aria-label="{{ __('Konvertasiyanı sil') }}" title="{{ __('Sil') }}"><x-icon name="trash" class="size-4"/></button>
                </form>
            </footer>
        @endif
    @endif
</section>
