{{-- The whole calculation on the document (Alpine: docSheet): every column can be typed, the rest follows its formulas. --}}
@php
    $cur = $doc->sourceInvoice->currency;
    $cols = [
        'G' => ['Unit Price '.$cur, '', 'min-w-[76px]'], 'H' => ['Total '.$cur, 'E × G', 'min-w-[96px]'],
        'I' => ['Logistics', __('H × logistika / H cəm'), 'min-w-[88px]'], 'J' => ['Unit Price+Log', '(I + H) / E', 'min-w-[72px]'],
        'K' => ['Commission', __('H × faiz'), 'min-w-[84px]'], 'L' => ['Unit Price CCL '.$cur, '(K + I + H) / E', 'min-w-[72px]'],
        'M' => ['Total Price CCL '.$cur, 'L × E', 'min-w-[96px]'], 'N' => ['Unit Price '.$doc->currency, 'L × '.$cur.'/'.$doc->currency, 'min-w-[84px]'],
        'O' => ['Total Price '.$doc->currency, 'N × E', 'min-w-[116px]'], 'P' => ['Unit Price '.$doc->currency, 'ROUND(N; 2)', 'min-w-[84px]'], 'Q' => ['Total Price '.$doc->currency, 'P × E', 'min-w-[120px]'],
    ];
    foreach ((array) ($sheet['round'] ?? []) as $k => $d) {   // «Round» of the invoice's column
        $cols[$k][1] = $k === 'P' ? 'ROUND(N; '.$d.')' : 'ROUND('.$cols[$k][1].'; '.$d.')';
    }
    $tint = ['I' => 'bg-saffron-soft/40', 'K' => 'bg-brand-soft/40', 'P' => 'bg-saffron-soft/40', 'Q' => 'bg-saffron-soft/40'];
    $headTint = ['I' => '!bg-saffron-soft', 'K' => '!bg-brand-soft', 'P' => '!bg-saffron-soft !text-ink', 'Q' => '!bg-saffron-soft !text-ink'];
@endphp
<section class="card overflow-hidden">
    <input type="hidden" name="sheet" :value="sheet()">
    <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-line">
        <div class="min-w-[240px] flex-1">
            <h2 class="text-sm font-semibold">{{ __('Sətirlər və hesablama') }} <span class="font-mono text-muted font-normal" x-text="rows.length"></span></h2>
            <p class="text-xs text-muted" x-show="auto">{{ __('Hər xana redaktə olunur: rəqəmi yazdıqca ondan asılı sütunlar dərhal yenidən hesablanır. Yalnız bu sənəd dəyişir, satıcının fakturası olduğu kimi qalır.') }}</p>
            <p class="text-xs text-danger font-medium" x-show="!auto" x-cloak>{{ __('Avtomatik hesablama dayandırılıb: yalnız yazdığınız xana dəyişir, digər sütunlar olduğu kimi qalır.') }}</p>
        </div>
        @if($canEdit)
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn btn-ghost btn-sm" x-show="typed() > 0" x-cloak @click="formulas()" title="{{ __('Əl ilə yazılmış xanaları silib hər şeyi düsturla hesablayır') }}"><x-icon name="refresh" class="size-4"/> {{ __('Düsturlara qaytar') }} (<span x-text="typed()"></span>)</button>
                <button type="button" class="btn btn-sm" :class="auto ? 'btn-secondary' : 'btn-primary'" @click="toggle()" :aria-pressed="!auto"><span x-text="auto ? {{ \Illuminate\Support\Js::from(__('Avtomatik hesablamanı dayandır')) }} : {{ \Illuminate\Support\Js::from(__('Avtomatik hesablamanı davam etdir')) }}"></span></button>
                <button type="button" class="btn btn-secondary btn-sm" @click="add()"><x-icon name="plus" class="size-4"/> {{ __('Sətir əlavə et') }}</button>
            </div>
        @endif
    </header>
    <div class="flex flex-wrap items-end gap-4 px-5 py-3 border-b border-line bg-surface-2">
        @foreach(['logistics' => __('Logistika xərci').', '.$cur, 'commission' => __('Komissiya faizi').', %', 'rate' => __('Məzənnə').': 1 '.$cur.' = … '.$doc->currency] as $k => $label)
            <label class="block text-xs text-muted">{{ $label }}
                <input x-model="par.{{ $k }}" @input="param('{{ $k }}')" :disabled="!auto" inputmode="decimal" autocomplete="off" class="input !h-9 mt-1 !w-40 font-mono text-right"></label>
        @endforeach
        <p class="text-[11px] text-muted pb-2" x-show="typed() > 0" x-cloak><span class="inline-block size-2 rounded-full bg-saffron align-middle"></span> {{ __('— əl ilə yazılıb; xananı boşaltsanız, düstura qayıdır.') }}</p>
    </div>
    @error('lines')<p class="field-error px-5 pt-3">{{ $message }}</p>@enderror
    @foreach($errors->get('lines.*') as $msgs)<p class="field-error px-5 pt-1">{{ $msgs[0] }}</p>@endforeach
    <div class="overflow-x-auto">
        <table class="table-g text-xs [&_th]:!px-1.5 [&_th]:!whitespace-normal [&_th]:!normal-case [&_th]:!tracking-normal [&_th]:!text-[11px] [&_th]:align-bottom [&_tbody_td]:!px-1 [&_tbody_td]:!py-1.5">
            <thead lang="en">
            <tr>
                <th>№</th><th class="min-w-[170px]">Description</th><th class="min-w-[76px]">Custom Code</th>
                <th class="min-w-[84px] !text-right">Quantity</th><th class="min-w-[54px]">UOM</th>
                @foreach($cols as $k => [$label, $formula, $w])
                    <th class="{{ $w }} !text-right {{ $headTint[$k] ?? '' }}">{{ $label }}@if($k === 'K') <span x-text="par.commission + '%'"></span>@endif
                        @if($formula)<span class="block mt-0.5 font-mono text-[10px] font-normal opacity-70">{{ $formula }}</span>@endif</th>
                @endforeach
                <th><span class="sr-only">{{ __('Əməliyyat') }}</span></th>
            </tr>
            </thead>
            <tbody>
            <template x-for="(r, i) in rows" :key="r.key">
                <tr class="align-top">
                    <td class="font-mono text-center"><span x-text="i + 1"></span>
                        <input type="hidden" :name="`lines[${i}][quantity]`" :value="r.blank ? '' : r.n.E">
                        <input type="hidden" :name="`lines[${i}][unit_price]`" :value="r.blank ? '' : r.n.P">
                        <input type="hidden" :name="`lines[${i}][total]`" :value="r.blank ? '' : r.n.Q">
                        <input type="hidden" :name="`lines[${i}][calc]`" :value="calc(r)"></td>
                    <td><textarea :name="`lines[${i}][description]`" x-model="r.description" rows="2" class="input !h-auto min-h-8 !px-2 py-1 text-xs resize-y" :aria-label="{{ \Illuminate\Support\Js::from(__('Təsvir, sətir ')) }} + (i + 1)"></textarea></td>
                    <td><input :name="`lines[${i}][hs_code]`" x-model="r.hs_code" class="input !h-8 !px-2 font-mono text-xs" :aria-label="{{ \Illuminate\Support\Js::from(__('Gömrük kodu, sətir ')) }} + (i + 1)"></td>
                    <td><input :value="r.v.E" @focus="at = r.key + 'E'" @input="edit(r, 'E', $event.target.value)" @blur="leave()" inputmode="decimal" autocomplete="off" class="input !h-8 !px-2 font-mono text-right text-xs" :aria-label="{{ \Illuminate\Support\Js::from(__('Miqdar, sətir ')) }} + (i + 1)"></td>
                    <td><input :name="`lines[${i}][uom]`" x-model="r.uom" class="input !h-8 !px-2 text-xs" :aria-label="{{ \Illuminate\Support\Js::from(__('Ölçü vahidi, sətir ')) }} + (i + 1)"></td>
                    @foreach($cols as $k => [$label])
                        <td class="{{ $tint[$k] ?? '' }}"><div class="relative">
                            <input :value="r.v.{{ $k }}" @focus="at = r.key + '{{ $k }}'" @input="edit(r, '{{ $k }}', $event.target.value)" @blur="leave()" inputmode="decimal" autocomplete="off"
                                   class="input !h-8 !px-2 font-mono text-right text-xs {{ $k === 'Q' ? 'font-semibold' : '' }}" :class="r.t.{{ $k }} && '!border-saffron'" :aria-label="'{{ $label }}, ' + (i + 1)">
                            <span x-show="r.t.{{ $k }}" x-cloak class="absolute -top-1 -right-1 size-2 rounded-full bg-saffron" title="{{ __('Əl ilə yazılıb') }}"></span>
                        </div></td>
                    @endforeach
                    <td>
                        @if($canEdit)
                            <div class="flex items-center">
                                <button type="button" class="btn btn-ghost btn-icon btn-sm !size-7" @click="move(i, -1)" :disabled="i === 0" aria-label="{{ __('Yuxarı') }}"><x-icon name="chevron-up" class="size-3.5"/></button>
                                <button type="button" class="btn btn-ghost btn-icon btn-sm !size-7 text-danger" @click="remove(i)" :disabled="rows.length === 1" aria-label="{{ __('Sətri sil') }}"><x-icon name="trash" class="size-3.5"/></button>
                            </div>
                        @endif
                    </td>
                </tr>
            </template>
            </tbody>
            <tfoot>
            <tr class="bg-surface-2 font-semibold font-mono text-right [&_td]:px-3 [&_td]:py-3 [&_td]:whitespace-nowrap">
                <td colspan="3" class="!text-left font-sans">{{ __('Cəmi') }}</td>
                <td x-text="fmt(sum('E'))"></td><td></td>
                @foreach($cols as $k => $c)
                    @if($k === 'Q')<td class="{{ $tint[$k] }}" x-text="fmt(subtotal())"></td>
                    @elseif(in_array($k, ['H', 'I', 'K', 'M', 'O'], true))<td class="{{ $tint[$k] ?? '' }}" x-text="fmt(sum('{{ $k }}'))"></td>
                    @else<td class="{{ $tint[$k] ?? '' }}"></td>@endif
                @endforeach
                <td></td>
            </tr>
            </tfoot>
        </table>
    </div>
</section>
