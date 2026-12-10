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
    $label = fn ($k, $l) => $k === 'fee' && $invoice->hasCommission() ? 'Commission '.$invoice->commissionLabel().'%' : $l;
    if ($manual) {   // its figure is entered, not computed: only the entered columns
        $columns = array_filter($columns, fn ($c) => $c[1]);
        $later = [];
    }
    $pending = $manual ? 0 : collect($later)->keys()->reject(fn ($k) => $liveCols[$k] ?? false)->count();
    // the computed columns can be typed over (an empty field: the formula again)
    $canOverride = ! $readonly && $invoice->type === 'supplier' && ! $manual && $invoice->items->isNotEmpty() && auth()->user()->can('projects.update')
        && ! $invoice->isLocked() && $invoice->status !== 'cancelled' && collect($liveCols)->filter()->isNotEmpty();
    $ovrFailed = collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'parsed.'));
    $typedCount = $invoice->items->sum(fn ($it) => count($it->overrides ?? []));
@endphp

@if(! $readonly && $invoice->type === 'supplier' && ! $manual && $invoice->items->isNotEmpty() && auth()->user()->can('projects.update') && ! $invoice->isLocked() && $invoice->status !== 'cancelled')
    @include('invoices._items_edit')
@endif
@if($canOverride)
<form method="POST" action="{{ route('invoices.items.overrides', $invoice) }}" x-data="{ ovr: {{ $ovrFailed ? 'true' : 'false' }} }">
    @csrf @method('PATCH')
    <div class="flex flex-wrap items-center justify-end gap-2 mb-3">
        @if($typedCount)<span class="text-xs text-muted mr-auto"><span class="inline-block size-2 rounded-full bg-saffron align-middle"></span> {{ __(':n xana əl ilə yazılıb — düstur əvəzinə o rəqəm götürülür.', ['n' => $typedCount]) }}</span>@endif
        <button type="button" class="btn btn-secondary btn-sm" x-show="!ovr" @click="ovr = true"><x-icon name="pencil" class="size-3.5"/> {{ __('Hesablanan sütunları redaktə et') }}</button>
        <template x-if="ovr"><span class="text-xs text-muted">{{ __('Boş buraxılan xana düsturla hesablanır; sonrakı sütunlar yazdığınız rəqəmdən hesablanır.') }}</span></template>
        <button type="button" class="btn btn-ghost btn-sm" x-show="ovr" x-cloak @click="ovr = false">{{ __('Ləğv et') }}</button>
        <button class="btn btn-primary btn-sm" x-show="ovr" x-cloak><x-icon name="check" class="size-4"/> {{ __('Yadda saxla') }}</button>
    </div>
    @if($ovrFailed)<p class="field-error mb-2">{{ collect($errors->getMessages())->filter(fn ($v, $k) => str_starts_with($k, 'parsed.'))->flatten()->first() }}</p>@endif
@endif
<section class="card overflow-hidden mb-6">
    <div class="overflow-x-auto">
        <table class="table-g text-[13px]">
            <thead lang="en">
            <tr>
                @foreach($columns as $key => [$colLabel, $fillable])
                    @php $live = $fillable || ($liveCols[$key] ?? false); @endphp
                    <th @class(['!text-right' => in_array($key, ['quantity', 'unit_price', 'total']) || ! $fillable, '!bg-surface-2 !text-faint' => ! $live, '!bg-saffron-soft' => $key === 'logistics' && $live, '!bg-brand-soft' => $key === 'fee' && $live, '!bg-saffron-soft !text-ink' => in_array($key, $yellow, true) && $live])
                        title="{{ $fillable ? '' : ($hints[$key] ?? '') }}">{{ $label($key, $colLabel) }}@isset($formulas[$key])<span class="block mt-0.5 font-mono text-[10px] font-normal normal-case tracking-normal opacity-70">{{ $formulas[$key] }}</span>@endisset</th>
                @endforeach
            </tr>
            </thead>
            <tbody>
            @foreach($invoice->items as $it)
                <tr>
                    <td class="font-mono">{{ $invoice->number }}</td>
                    <td class="font-mono">{{ $it->line_no }}</td>
                    <td class="font-mono whitespace-nowrap">{{ $it->product_code }}</td>
                    <td class="min-w-[220px]">{{ $it->description }}</td>
                    <td class="font-mono">{{ $it->hs_code }}</td>
                    <td class="num">{{ num($it->quantity, 2) }}</td>
                    <td>{{ $it->uom }}</td>
                    <td class="num">{{ rtrim(rtrim(num($it->unit_price, 4), '0'), ',') }}
                        @if($it->base_unit_price !== null)<div class="text-[11px] text-faint" title="{{ __('Satıcının ilkin qiyməti') }}">{{ rtrim(rtrim(num($it->base_unit_price, 4), '0'), ',') }}</div>@endif</td>
                    <td class="num font-medium text-ink">{{ num($it->total) }}
                        @if($it->base_total !== null)<div class="text-[11px] font-normal text-faint whitespace-nowrap">{{ num($it->base_total) }}@if($it->discount !== null) −{{ num($it->discount) }}@endif @if($it->freight !== null) +{{ num($it->freight) }}@endif</div>@endif</td>
                    @foreach($later as $k => $c)
                        @php $v = ($liveCols[$k] ?? false) ? $cell($it, $k) : ($it->extra[$k] ?? null); @endphp
                        @if($liveCols[$k] ?? false)
                            @php $typed = $it->override($k); @endphp
                            <td @class(['num font-medium text-ink', 'bg-saffron-soft/40' => $k === 'logistics' || in_array($k, $yellow, true), 'bg-brand-soft/40' => $k === 'fee'])>
                                @if($canOverride)
                                    <span x-show="!ovr">@if($typed !== null)<span class="inline-block size-1.5 rounded-full bg-saffron align-middle mr-1" title="{{ __('Əl ilə yazılıb') }}"></span>@endif{{ $v === null ? '—' : num($v) }}</span>
                                    <input x-show="ovr" x-cloak name="ovr[{{ $it->id }}][{{ $k }}]" value="{{ old('ovr.'.$it->id.'.'.$k, $typed === null ? '' : rtrim(rtrim(number_format($typed, 4, ',', ''), '0'), ',')) }}"
                                           placeholder="{{ $v === null ? '' : num($typed === null ? $v : $v) }}" inputmode="decimal" aria-label="{{ $k }}"
                                           @class(['input !h-8 font-mono text-right min-w-[110px]', 'is-invalid' => $errors->has('parsed.'.$it->id.'.'.$k)])>
                                @else
                                    {{ $v === null ? '—' : num($v) }}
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
                        <td @class(['px-4 py-3 text-right font-mono', 'bg-saffron-soft/40' => $k === 'logistics' || in_array($k, $yellow, true), 'bg-brand-soft/40' => $k === 'fee'])>{{ num($invoice->items->sum(fn ($it) => (float) $cell($it, $k))) }}</td>
                    @else
                        <td></td>
                    @endif
                @endforeach
            </tr>
            </tfoot>
        </table>
    </div>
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
