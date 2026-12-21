{{-- The three steps of the calculation on the document itself, as on the seller's invoice: logistics, commission, conversion.
     Live (docSheet): the table follows as they are typed; kept in the document's `sheet` when it is saved. --}}
@php $to = $doc->currency; @endphp
<div class="px-5 py-4 border-b border-line bg-surface-2 space-y-3">
    <div class="flex flex-wrap items-baseline justify-between gap-3">
        <h3 class="text-sm font-semibold text-ink-2">{{ __('Hesablama addımları') }}</h3>
        <p class="text-[11px] text-muted" x-show="typed() > 0" x-cloak><span class="inline-block size-2 rounded-full bg-saffron align-middle"></span> {{ __('— əl ilə yazılıb; xananı boşaltsanız, düstura qayıdır.') }}</p>
    </div>
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 items-stretch">
        <section class="card step-card">
            <header class="step-head"><span class="step-no">1</span><div class="min-w-0"><h4 class="step-title">{{ __('Logistika xərci') }}</h4><p class="step-sub">{{ __('Total/:cur payına görə bölünür', ['cur' => $cur]) }}</p></div></header>
            <div class="step-form">
                <label class="field-label" for="sheet-logistics">{{ __('Ümumi məbləğ') }}, {{ $cur }}</label>
                <input id="sheet-logistics" x-model="par.logistics" @input="param('logistics')" :disabled="!auto" inputmode="decimal" autocomplete="off" class="input font-mono text-right !mt-1.5">
                <p class="step-meta">{{ __('Sətirlər üzrə cəmi:') }} <span class="font-mono text-ink" x-text="fmt(sum('I'))"></span> {{ currency_symbol($cur) }}</p>
            </div>
        </section>
        <section class="card step-card">
            <header class="step-head"><span class="step-no">2</span><div class="min-w-0"><h4 class="step-title">{{ __('Komissiya faizi') }}</h4><p class="step-sub">{{ __('Hər sətir: Total × faiz') }}</p></div></header>
            <div class="step-form">
                <label class="field-label" for="sheet-commission">{{ __('Faiz') }}, %</label>
                <input id="sheet-commission" x-model="par.commission" @input="param('commission')" :disabled="!auto" inputmode="decimal" autocomplete="off" class="input font-mono text-right !mt-1.5">
                <p class="step-meta">{{ __('Cəmi komissiya:') }} <span class="font-mono text-ink" x-text="fmt(sum('K'))"></span> {{ currency_symbol($cur) }}</p>
            </div>
        </section>
        <section class="card step-card">
            <header class="step-head"><span class="step-no">3</span><div class="min-w-0"><h4 class="step-title">{{ $cur }} → {{ $to }} {{ __('konvertasiya') }}</h4><p class="step-sub">{{ __('Fakturanın kəsiləcəyi tarixə görə') }}</p></div></header>
            <div class="step-form">
                <div class="rounded-xl bg-surface-2 px-4 py-3">
                    <label class="flex items-center gap-2 font-mono font-semibold"><span class="whitespace-nowrap">1 {{ $cur }} =</span>
                        <input x-model="par.rate" @input="param('rate')" :disabled="!auto" inputmode="decimal" autocomplete="off" aria-label="{{ __('Məzənnə') }}" class="input !h-9 font-mono text-right min-w-0"> {{ currency_symbol($to) }}</label>
                    <div class="flex flex-wrap items-center gap-1.5 mt-2" role="group" aria-label="{{ __('Kurs vergüldən sonra neçə rəqəmə yuvarlaqlaşdırılsın?') }}" title="{{ __('Kurs vergüldən sonra neçə rəqəmə yuvarlaqlaşdırılsın?') }}">
                        <span class="text-xs font-medium mr-1">Round</span>
                        @foreach([0, 1, 2, 3, 4] as $dg)<button type="button" class="btn btn-secondary btn-sm !h-7 !px-2.5" :disabled="!auto" @click="roundRate({{ $dg }})">{{ $dg }}</button>@endforeach
                    </div>
                </div>
                <input type="date" x-model="fx.date" @change="loadRates()" :disabled="!auto" aria-label="{{ __('Fakturanın kəsiləcəyi tarix') }}" class="input">
                <div class="segmented" role="radiogroup" aria-label="{{ __('Kurs mənbəyi') }}">
                    <label :class="fx.source === 'cbar' && 'is-on'"><input type="radio" value="cbar" x-model="fx.source" @change="applyRates()" :disabled="!auto" class="sr-only"> {{ __('CBAR kursu') }}</label>
                    <label :class="fx.source === 'forecast' && 'is-on'"><input type="radio" value="forecast" x-model="fx.source" @change="applyRates()" :disabled="!auto" class="sr-only"> {{ __('Proqnoz') }}</label>
                </div>
                <table class="rate-table">
                    @foreach(['base' => $cur, 'rub' => $to] as $k => $c)
                        <tr :class="fx.source === 'cbar' && 'is-used'"><td x-text="dmy()"></td><td>CB {{ $c }}</td><td x-text="cb ? rf(cb.{{ $k }}) : (cbLoading ? '…' : '—')"></td></tr>
                    @endforeach
                    <tr class="gap"><td colspan="3"></td></tr>
                    @foreach(['base' => $cur, 'target' => $to] as $k => $c)
                        <tr :class="fx.source === 'forecast' && 'is-used'"><td x-text="dmy()"></td><td>{{ __('Proq') }} {{ $c }}</td>
                            <td><input x-model="fx.{{ $k }}" @input="fx.source = 'forecast'; applyRates()" :disabled="!auto" inputmode="decimal" autocomplete="off" aria-label="{{ __('Proq') }} {{ $c }}" class="input !h-8 font-mono text-right"></td></tr>
                    @endforeach
                    <tr class="ratio is-used"><td x-text="dmy()"></td><td>{{ $cur }} / {{ $to }}</td><td x-text="ratio() ? rf(roundTo(ratio(), 4)) : '—'"></td></tr>
                </table>
                <p class="text-xs text-danger" x-show="cbError" x-cloak x-text="cbError"></p>
                <p class="step-meta" x-show="cb && fx.source === 'forecast' && num(par.rate) > 0" x-cloak>{{ __('CBAR ilə: 1') }} {{ $cur }} = <span class="font-mono" x-text="cb ? rf(roundTo(cb.rate, 4)) : ''"></span> {{ currency_symbol($to) }}</p>
            </div>
        </section>
    </div>
    @if($doc->kind === 'commercial')
        {{-- The advance paid at the proforma's rate: only the rest is converted at the rate above --}}
        <section class="card p-4 space-y-3" data-testid="sheet-advance">
            <div>
                <h4 class="step-title">{{ __('Alıcının avansı') }}</h4>
                <p class="step-sub">{{ __('Avans proformanın məzənnəsi ilə, qalan hissə yeni məzənnə ilə hesablanır.') }}</p>
            </div>
            <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div><label class="field-label" for="sheet-advance">{{ __('Avans') }}, {{ $to }}</label>
                    <input id="sheet-advance" x-model="par.advance" @input="param('advance')" :disabled="!auto" inputmode="decimal" autocomplete="off" class="input font-mono text-right !mt-1.5">
                    <p class="text-xs text-muted mt-1.5" x-show="paidDiffers()" x-cloak>{{ __('Sifarişə daxil olub:') }} <span class="font-mono text-ink" x-text="fmt(paid)"></span> {{ currency_symbol($to) }}
                        <button type="button" class="btn btn-secondary btn-sm !h-7 ml-1" :disabled="!auto" @click="takePaid()">{{ __('Avans kimi götür') }}</button></p></div>
                <div><label class="field-label" for="sheet-proforma-rate">{{ __('Proformanın məzənnəsi') }}</label>
                    <input id="sheet-proforma-rate" x-model="par.proforma_rate" @input="param('proforma_rate')" :disabled="!auto" inputmode="decimal" autocomplete="off" class="input font-mono text-right !mt-1.5"></div>
                <template x-if="advanceCalc()">
                    <dl class="sm:col-span-2 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-xs self-end [&_dt]:text-muted [&_dd]:font-mono [&_dd]:text-right">
                        <dt>{{ __('Avans') }}, {{ $cur }}</dt><dd x-text="fmt(advanceCalc()?.covered)"></dd>
                        <dt>{{ __('Qalan hissə') }}, {{ $cur }}</dt><dd x-text="fmt(advanceCalc()?.rest)"></dd>
                        <dt>{{ __('Qalan hissə yeni məzənnə ilə') }}, {{ $to }}</dt><dd x-text="fmt(advanceCalc()?.restNow)"></dd>
                        <dt>{{ __('Yekun (avans + qalan)') }}, {{ $to }}</dt><dd x-text="fmt(advanceCalc()?.full)"></dd>
                        <dt class="!text-ink font-semibold">{{ __('Ödənilməlidir') }}, {{ $to }}</dt><dd class="font-semibold" x-text="fmt(Math.max(0, total() - num(par.advance)))"></dd>
                    </dl>
                </template>
            </div>
        </section>
    @endif
</div>
