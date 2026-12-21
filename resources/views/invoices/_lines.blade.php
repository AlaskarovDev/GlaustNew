{{-- The calculation table of a seller invoice: the sheet's columns, computed ones live once their inputs exist.
     $readonly (the Trade page): no editing, no hand-typed figures form. --}}
@php
    $readonly = $readonly ?? false;
    $manual = $invoice->isManual();
    $columns = $columns ?? \App\Support\Invoices\SupplierInvoiceSheet::COLUMNS;
    $later = array_filter($columns, fn ($c) => ! $c[1]);
    $invoice->loadMissing('items');
    $invoice->items->each->setRelation('invoice', $invoice);
@endphp
@php
    // Computed columns of the company's sheet; a column is live once its inputs exist.
    $liveCols = $manual ? [] : [
        'logistics' => $invoice->hasLogistics(),
        'unit_price_log' => $invoice->hasLogistics(),
        'fee' => $invoice->hasCommission(),
        'unit_price_ccl_eur' => $invoice->hasLogistics() && $invoice->hasCommission(),
        'total_ccl_eur' => $invoice->hasLogistics() && $invoice->hasCommission(),
        'unit_price_rur' => $invoice->rubReady(), 'total_rur' => $invoice->rubReady(),
        'unit_price_rur_rounded' => $invoice->rubReady(), 'total_rur_rounded' => $invoice->rubReady(),
    ];
    $hints = [
        'logistics' => __('Logistika xərcini daxil edin'), 'unit_price_log' => __('(Total + Logistics) / Quantity — logistika lazımdır'),
        'fee' => __('Total × komissiya faizi — faizi sağdakı paneldə tətbiq edin'),
        'unit_price_ccl_eur' => __('Total price CCL / Quantity — logistika və komissiya lazımdır'), 'total_ccl_eur' => __('Total + Logistics + Komissiya — logistika və komissiya lazımdır'),
        'unit_price_rur' => __('UNIT PRICE CCL × RUB məzənnəsi'), 'total_rur' => 'UNIT PRICE RUR × Quantity',
        'unit_price_rur_rounded' => __('UNIT PRICE RUR 2 rəqəmə yuvarlaqlaşdırılmış'), 'total_rur_rounded' => 'Yuvarlaq UNIT PRICE RUR × Quantity',
    ];
    $cell = fn ($it, $k) => match ($k) {
        'logistics' => $it->logisticsValue(), 'unit_price_log' => $it->unitPriceLog(), 'fee' => $it->commissionValue(),
        'unit_price_ccl_eur' => $it->unitPriceCcl(), 'total_ccl_eur' => $it->totalCcl(),
        'unit_price_rur' => $it->unitPriceRub(), 'total_rur' => $it->totalRub(),
        'unit_price_rur_rounded' => $it->unitPriceRubRounded(), 'total_rur_rounded' => $it->totalRubRounded(), default => $it->extra[$k] ?? null,
    };
    $summable = ['logistics', 'fee', 'total_ccl_eur', 'total_rur', 'total_rur_rounded'];
    $yellow = ['unit_price_rur_rounded', 'total_rur_rounded'];
    // The sheet's formulas, shown under each computed header (E = Quantity, H = Total).
    $formulas = [
        'logistics' => __('H × logistika / H cəm'), 'unit_price_log' => '(I + H) / E', 'fee' => __('H × faiz'),
        'unit_price_ccl_eur' => '(K + I + H) / E', 'total_ccl_eur' => 'L × E',
        'unit_price_rur' => 'L × '.$invoice->currency.'/'.\App\Support\Invoices\RubConverter::target($invoice).($invoice->fx_source === 'forecast' ? ' (proqnoz)' : ''), 'total_rur' => 'N × E',
        'unit_price_rur_rounded' => 'ROUND(N; 2)', 'total_rur_rounded' => 'P × E',
    ];
    foreach ($formulas as $k => $f) {   // «Round» on the column
        if (($d = $invoice->roundingOf($k)) !== null) {
            $formulas[$k] = $k === 'unit_price_rur_rounded' ? 'ROUND(N; '.$d.')' : 'ROUND('.$f.'; '.$d.')';
        }
    }
    $show = fn ($k, $v) => $v === null ? '—' : num($v, $invoice->roundingOf($k) ?? 2);
    $label = fn ($k, $l) => $k === 'fee' && $invoice->hasCommission() ? 'Commission '.$invoice->commissionLabel().'%' : $l;
    if ($manual) {   // its figure is entered, not computed: only the entered columns
        $columns = array_filter($columns, fn ($c) => $c[1]);
        $later = [];
    }
    $pending = $manual ? 0 : collect($later)->keys()->reject(fn ($k) => $liveCols[$k] ?? false)->count();
    // the computed columns can be typed over (an empty field: the formula again)
    $canOverride = ! $readonly && $invoice->type === 'supplier' && ! $manual && $invoice->items->isNotEmpty() && auth()->user()->can('projects.update')
        && $invoice->status !== 'cancelled' && collect($liveCols)->filter()->isNotEmpty();
    // the goods are dragged into another order
    $canSort = ! $readonly && $invoice->type === 'supplier' && ! $manual && $invoice->items->count() > 1 && auth()->user()->can('projects.update') && $invoice->status !== 'cancelled';
    $askOrder = $canSort && \App\Models\SalesDocument::where('source_invoice_id', $invoice->id)->exists();   // the order on the other documents too?
    $ovrFailed = collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'parsed.'));
    $typedCount = $invoice->items->sum(fn ($it) => count($it->overrides ?? []));
    // how every figure was obtained, for the panel opened by a click on it
    $explain = [];
    foreach ($invoice->items as $it) {
        foreach (array_merge(['total'], array_keys(array_filter($liveCols))) as $k) {
            if ($x = \App\Support\Invoices\CellExplainer::explain($it, $k)) {
                $explain[$it->id.'-'.$k] = $x;
            }
        }
    }
    // the «Round» popup of a column: its name, digits now, the first line's figure before rounding (for the preview)
    $roundCols = [];
    if ($canOverride) {
        foreach (array_keys(array_filter($liveCols)) as $k) {
            $probe = clone $invoice;
            $probe->column_rounding = array_diff_key($invoice->column_rounding ?? [], [$k => 1]) + (str_ends_with($k, '_rounded') ? [$k => 8] : []);
            $roundCols[$k] = ['label' => $label($k, $columns[$k][0]), 'digits' => $invoice->roundingOf($k),
                'value' => $cell((clone $invoice->items->first())->setRelation('invoice', $probe), $k)];
        }
    }
    $edit4 = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 4, ',', ''), '0'), ',');
@endphp

@if(! $readonly && $invoice->type === 'supplier' && ! $manual && $invoice->items->isNotEmpty() && auth()->user()->can('projects.update') && $invoice->status !== 'cancelled')
    @include('invoices._items_edit')
@endif
@if($askOrder)@include('partials.reorder-ask')@endif
@if($canOverride)
{{-- untouched prefilled cells are not sent: they stay on the formula --}}
<form method="POST" action="{{ route('invoices.items.overrides', $invoice) }}" x-data="{ ovr: {{ $ovrFailed ? 'true' : 'false' }} }"
      @submit="$el.querySelectorAll('input[data-orig]').forEach(i => { if (i.value.trim() === i.dataset.orig) i.disabled = true })">
    @csrf @method('PATCH')
    <div class="flex flex-wrap items-center justify-end gap-2 mb-3">
        @if($typedCount)<span class="text-xs text-muted mr-auto"><span class="inline-block size-2 rounded-full bg-saffron align-middle"></span> {{ __(':n xana əl ilə yazılıb — düstur əvəzinə o rəqəm götürülür.', ['n' => $typedCount]) }}</span>@endif
        <button type="button" class="btn btn-secondary btn-sm" x-show="!ovr" @click="ovr = true"><x-icon name="pencil" class="size-3.5"/> {{ __('Hesablanan sütunları redaktə et') }}</button>
        <template x-if="ovr"><span class="text-xs text-muted">{{ __('Xanalarda cari rəqəm yazılıb — yalnız dəyişdirdiyiniz xana əl ilə yazılmış sayılır; sonrakı sütunlar ondan hesablanır. Əl ilə yazılmış xananı silsəniz, düstura qayıdır.') }}</span></template>
        <button type="button" class="btn btn-ghost btn-sm" x-show="ovr" x-cloak @click="ovr = false">{{ __('Ləğv et') }}</button>
        <button class="btn btn-primary btn-sm" x-show="ovr" x-cloak><x-icon name="check" class="size-4"/> {{ __('Yadda saxla') }}</button>
    </div>
    @if($ovrFailed)<p class="field-error mb-2">{{ collect($errors->getMessages())->filter(fn ($v, $k) => str_starts_with($k, 'parsed.'))->flatten()->first() }}</p>@endif
@endif
<section class="card overflow-hidden mb-6" x-data="{ ex: null, explain: @js($explain), rc: @js($roundCols), rk: @js($errors->has('digits') && isset($roundCols[old('column')]) ? old('column') : null), digits: @js((string) old('digits', '2')),
        askRound(k) { this.ex = null; this.rk = k; this.digits = String(this.rc[k].digits ?? 2); this.$nextTick(() => document.getElementById('round-digits')?.select()); },
        roundOk() { return /^[0-4]$/.test(String(this.digits)); },
        roundPreview() { const v = this.rc[this.rk]?.value; if (v === null || v === undefined || !this.roundOk()) return '—'; const d = +this.digits; return glaustFmt.fmt(Math.round(Number((v * 10 ** d).toPrecision(15))) / 10 ** d, d); } }" @keydown.escape.window="ex = null; rk = null">
    <p class="px-5 py-2 border-b border-line text-[11px] text-muted"><x-icon name="info" class="size-3.5 inline -mt-0.5"/> {{ __('Hər hansı rəqəmin üstünə klikləyin — onun necə hesablandığı (düstur və rəqəmlər) göstəriləcək.') }}@if($canSort) {{ __('Malın yerini dəyişmək üçün N-in yanındakı nöqtələrdən tutub sürüşdürün.') }}@endif</p>
    <div class="overflow-x-auto">
        <table class="table-g text-[13px]">
            <thead lang="en">
            <tr>
                @foreach($columns as $key => [$colLabel, $fillable])
                    @php $live = $fillable || ($liveCols[$key] ?? false); @endphp
                    <th @class(['!text-right' => in_array($key, ['quantity', 'unit_price', 'total']) || ! $fillable, '!bg-surface-2 !text-faint' => ! $live, '!bg-saffron-soft' => $key === 'logistics' && $live, '!bg-brand-soft' => $key === 'fee' && $live, '!bg-saffron-soft !text-ink' => in_array($key, $yellow, true) && $live])
                        title="{{ $fillable ? '' : ($hints[$key] ?? '') }}">{{ $label($key, $colLabel) }}@isset($formulas[$key])<span class="block mt-0.5 font-mono text-[10px] font-normal normal-case tracking-normal opacity-70">{{ $formulas[$key] }}</span>@endisset
                        @isset($roundCols[$key])<button type="button" @class(['btn btn-sm mt-1 !h-6 !px-2 !text-[11px] normal-case tracking-normal', 'btn-primary' => $roundCols[$key]['digits'] !== null, 'btn-secondary' => $roundCols[$key]['digits'] === null]) aria-haspopup="dialog" @click="askRound('{{ $key }}')">Round{{ $roundCols[$key]['digits'] !== null ? ': '.$roundCols[$key]['digits'] : '' }}</button>@endisset</th>
                @endforeach
            </tr>
            </thead>
            <tbody @if($canSort) x-sort-rows.save="{{ route('invoices.items.order', $invoice) }}" @if($askOrder) data-ask @endif @endif>
            @foreach($invoice->items as $it)
                <tr data-id="{{ $it->id }}">
                    <td class="font-mono">{{ $invoice->number }}</td>
                    <td class="font-mono whitespace-nowrap">@if($canSort)<span role="button" tabindex="0" data-grip class="inline-grid place-items-center size-6 -ml-1 rounded cursor-grab active:cursor-grabbing touch-none text-faint hover:text-ink hover:bg-surface-2 align-middle" title="{{ __('Sürüşdürüb yerini dəyişin') }}" aria-label="{{ __('Sətrin yerini dəyiş (yuxarı / aşağı ox düymələri)') }}"@if($canOverride) x-show="!ovr"@endif><x-icon name="grip" class="size-3.5"/></span>@endif{{ $it->line_no }}</td>
                    <td class="font-mono whitespace-nowrap">{{ $it->product_code }}</td>
                    <td class="min-w-[220px]">{{ $it->description }}</td>
                    <td class="font-mono">{{ $it->hs_code }}</td>
                    <td class="num">{{ num($it->quantity, 2) }}</td>
                    <td>{{ $it->uom }}</td>
                    <td class="num">{{ rtrim(rtrim(num($it->unit_price, 4), '0'), ',') }}
                        @if($it->base_unit_price !== null)<div class="text-[11px] text-faint" title="{{ __('Satıcının ilkin qiyməti') }}">{{ rtrim(rtrim(num($it->base_unit_price, 4), '0'), ',') }}</div>@endif</td>
                    <td class="num font-medium text-ink cursor-help hover:bg-brand-soft/50" :class="ex === '{{ $it->id }}-total' && 'ring-2 ring-brand ring-inset'" @click="ex = ex === '{{ $it->id }}-total' ? null : '{{ $it->id }}-total'">{{ num($it->total) }}
                        @if($it->base_total !== null)<div class="text-[11px] font-normal text-faint whitespace-nowrap">{{ num($it->base_total) }}@if($it->discount !== null) −{{ num($it->discount) }}@endif @if($it->freight !== null) +{{ num($it->freight) }}@endif</div>@endif</td>
                    @foreach($later as $k => $c)
                        @php $v = ($liveCols[$k] ?? false) ? $cell($it, $k) : ($it->extra[$k] ?? null); @endphp
                        @if($liveCols[$k] ?? false)
                            @php $typed = $it->override($k); @endphp
                            <td @class(['num font-medium text-ink cursor-help hover:bg-brand-soft/50', 'bg-saffron-soft/40' => $k === 'logistics' || in_array($k, $yellow, true), 'bg-brand-soft/40' => $k === 'fee'])
                                :class="ex === '{{ $it->id }}-{{ $k }}' && 'ring-2 ring-brand ring-inset'" @click="if (!$event.target.closest('input')) ex = ex === '{{ $it->id }}-{{ $k }}' ? null : '{{ $it->id }}-{{ $k }}'">
                                @if($canOverride)
                                    <span x-show="!ovr">@if($typed !== null)<span class="inline-block size-1.5 rounded-full bg-saffron align-middle mr-1" title="{{ __('Əl ilə yazılıb') }}"></span>@endif{{ $show($k, $v) }}</span>
                                    <input x-show="ovr" x-cloak name="ovr[{{ $it->id }}][{{ $k }}]" value="{{ old('ovr.'.$it->id.'.'.$k, $edit4($typed ?? $v)) }}"
                                           @if($typed === null) data-orig="{{ $edit4($v) }}" @endif inputmode="decimal" aria-label="{{ $k }}"
                                           @class(['input !h-8 font-mono text-right min-w-[110px]', 'is-invalid' => $errors->has('parsed.'.$it->id.'.'.$k)])>
                                @else
                                    {{ $show($k, $v) }}
                                @endif
                                @if($k === 'logistics' && $invoice->logistics_currency !== $invoice->currency)<div class="text-[11px] text-faint">{{ num($it->logistics_original) }} {{ $invoice->logistics_currency }}</div>@endif
                            </td>
                        @else
                            <td class="num text-faint bg-surface-2/60">{{ $v === null ? '—' : num($v) }}</td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
            </tbody>
            <tfoot>
            <tr class="bg-surface-2 font-semibold">
                <td class="px-4 py-3" colspan="5">{{ __('Cəmi') }}</td>
                <td class="px-4 py-3 text-right font-mono">{{ num($invoice->items->sum('quantity'), 2) }}</td>
                <td colspan="2"></td>
                <td class="px-4 py-3 text-right font-mono">{{ num($invoice->items->sum('total')) }}</td>
                @foreach($later as $k => $c)
                    @if(($liveCols[$k] ?? false) && in_array($k, $summable, true))
                        <td @class(['px-4 py-3 text-right font-mono', 'bg-saffron-soft/40' => $k === 'logistics' || in_array($k, $yellow, true), 'bg-brand-soft/40' => $k === 'fee'])>{{ num($invoice->items->sum(fn ($it) => (float) ($k === 'fee' ? $it->commissionExact() : $cell($it, $k))), $invoice->roundingOf($k) ?? 2) }}</td>
                    @else
                        <td></td>
                    @endif
                @endforeach
            </tr>
            </tfoot>
        </table>
    </div>
    @if($roundCols)
    {{-- «Round» of a column: how many digits after the comma --}}
    <template x-teleport="body">
        <div x-cloak x-show="rk" class="fixed inset-0 z-[80] grid place-items-center p-4 bg-night/50" role="dialog" aria-modal="true" aria-labelledby="round-title" @click.self="rk = null">
            <form method="POST" action="{{ route('invoices.items.rounding', $invoice) }}" class="card !shadow-[var(--shadow-pop)] w-full max-w-sm p-5 space-y-4">
                @csrf @method('PATCH')
                <input type="hidden" name="column" :value="rk">
                <div>
                    <h2 id="round-title" class="text-base font-semibold">Round · <span lang="en" x-text="rc[rk]?.label"></span></h2>
                    <label for="round-digits" class="text-sm text-muted">{{ __('Vergüldən sonra neçə rəqəm olsun?') }}</label>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach([0, 1, 2, 3, 4] as $dg)
                        <button type="button" class="btn btn-sm" :class="String(digits) === '{{ $dg }}' ? 'btn-primary' : 'btn-secondary'" @click="digits = '{{ $dg }}'">{{ $dg }}</button>
                    @endforeach
                    <input id="round-digits" name="digits" x-model="digits" type="number" min="0" max="4" class="input !h-9 font-mono text-right w-16">
                </div>
                @error('digits')<p class="field-error">{{ $message }}</p>@enderror
                <p class="text-xs text-muted">{{ __('1-ci sətir:') }} <span class="font-mono" x-text="rc[rk]?.value == null ? '—' : glaustFmt.fmt(rc[rk].value, 4)"></span> → <span class="font-mono font-semibold text-ink" x-text="roundPreview()"></span></p>
                <p class="text-[11px] text-muted">{{ __('Bütün sətirlərə tətbiq olunur; sonrakı sütunlar yuvarlaq rəqəmdən hesablanır.') }}</p>
                <div class="flex flex-wrap gap-2">
                    <button class="btn btn-primary btn-sm" :disabled="!roundOk()"><x-icon name="check" class="size-4"/> {{ __('Tətbiq et') }}</button>
                    <button type="submit" class="btn btn-secondary btn-sm" x-show="rc[rk]?.digits != null" @click="digits = ''; document.getElementById('round-digits').value = ''">{{ __('Yuvarlaqlaşdırmanı ləğv et') }}</button>
                    <button type="button" class="btn btn-ghost btn-sm" @click="rk = null">{{ __('Bağla') }}</button>
                </div>
            </form>
        </div>
    </template>
    @endif
    {{-- the explanation of the clicked figure --}}
    <template x-teleport="body">
        <div x-cloak x-show="ex && explain[ex]" x-transition.opacity class="fixed bottom-4 left-1/2 -translate-x-1/2 z-[60] w-[min(640px,calc(100vw-2rem))] card !shadow-[var(--shadow-pop)] p-4" role="dialog" aria-live="polite">
            <template x-if="ex && explain[ex]">
                <div class="space-y-2">
                    <div class="flex items-start justify-between gap-3">
                        <div class="font-semibold text-sm" x-text="explain[ex].title"></div>
                        <button type="button" class="btn btn-ghost btn-sm -mt-1" @click="ex = null" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-4"/></button>
                    </div>
                    <template x-for="(l, i) in explain[ex].lines" :key="i"><div class="font-mono text-[13px] leading-relaxed break-words" x-text="l"></div></template>
                    <div class="flex items-baseline justify-between rounded-lg bg-brand-soft px-3 py-2">
                        <span class="text-xs text-brand-ink" x-text="explain[ex].typed ? {{ \Illuminate\Support\Js::from(__('Cədvəldəki rəqəm (əl ilə)')) }} : {{ \Illuminate\Support\Js::from(__('Nəticə')) }}"></span>
                        <span class="font-mono font-semibold" x-text="explain[ex].result"></span>
                    </div>
                    <p class="text-[11px] text-muted">E — Quantity, G — Unit Price, H — Total, I — Logistics, J — Unit+Log, K — Commission, L — Unit CCL, M — Total CCL, N — Unit RUR, O — Total RUR, P — {{ __('yuvarlaq') }} Unit RUR, Q — Total RUR</p>
                </div>
            </template>
        </div>
    </template>
    @if($canOverride)<p class="px-5 py-2 border-t border-line text-[11px] text-muted" x-show="ovr" x-cloak>{{ __('Hazırlanmış sənədlərin sətirləri «Yenilə» ilə yenilənir.') }}</p>@endif
    @if($pending)
        <p class="px-5 py-3 border-t border-line text-xs text-muted">
            @if(! $invoice->hasLogistics() && ! $invoice->hasCommission()) {{ __('Boz sütunlar logistika xərci və komissiya faizi daxil edildikdən sonra hesablanır.') }}
            @elseif(! $invoice->hasLogistics()) {{ __('UNIT PRICE+LOG və CCL sütunları üçün logistika xərcini daxil edin.') }}
            @elseif(! $invoice->hasCommission()) {{ __('Commission və CCL sütunları üçün sağdakı paneldə komissiya faizini tətbiq edin.') }}
            @elseif(! $invoice->hasRub()) {{ __('RUR sütunları üçün «:currency → :to konvertasiya» addımında tarixi və kursu (CBAR və ya proqnoz) tətbiq edin.', ['currency' => $invoice->currency, 'to' => \App\Support\Invoices\RubConverter::target($invoice)]) }}
            @endif
        </p>
    @endif
</section>
@if($canOverride)</form>@endif
