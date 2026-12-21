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
    @include('sales-documents._sheet_steps')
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
                        @if($formula)<span class="block mt-0.5 font-mono text-[10px] font-normal opacity-70" x-text="{{ $k === 'P' && $doc->kind === 'commercial' ? '(advanceCalc()?.k ?? 1) !== 1 ? '.\Illuminate\Support\Js::from(__('ROUND(yekun / E; 2)')).' : ' : '' }}rnd.{{ $k }} === undefined ? {{ \Illuminate\Support\Js::from($formula) }} : 'ROUND({{ $k === 'P' ? 'N' : $formula }}; ' + rnd.{{ $k }} + ')'">{{ $formula }}</span>@endif
                        @if($canEdit && ! in_array($k, ['G', 'H'], true))<button type="button" class="btn btn-sm mt-1 !h-6 !px-2 !text-[11px]" :class="rnd.{{ $k }} === undefined ? 'btn-secondary' : 'btn-primary'" :disabled="!auto" aria-haspopup="dialog"
                            @click="askRound('{{ $k }}', {{ \Illuminate\Support\Js::from($label) }})" x-text="rnd.{{ $k }} === undefined ? 'Round' : 'Round: ' + rnd.{{ $k }}">Round</button>@endif</th>
                @endforeach
                <th><span class="sr-only">{{ __('Əməliyyat') }}</span></th>
            </tr>
            </thead>
            <tbody @if($canEdit) x-sort-rows="place(from, to)" @endif>
            <template x-for="(r, i) in rows" :key="r.key">
                <tr class="align-top">
                    <td class="font-mono text-center whitespace-nowrap">@if($canEdit)<span role="button" tabindex="0" data-grip class="inline-grid place-items-center size-6 -ml-1 rounded cursor-grab active:cursor-grabbing touch-none text-faint hover:text-ink hover:bg-surface-2 align-middle" title="{{ __('Sürüşdürüb yerini dəyişin') }}" aria-label="{{ __('Sətrin yerini dəyiş (yuxarı / aşağı ox düymələri)') }}" x-show="rows.length > 1"><x-icon name="grip" class="size-3.5"/></span>@endif<span x-text="i + 1"></span>
                        <input type="hidden" :name="`lines[${i}][was]`" :value="r.was">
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
    {{-- «Round» of a column: how many digits after the comma --}}
    <div x-cloak x-show="ask" class="fixed inset-0 z-[80] grid place-items-center p-4 bg-night/50" role="dialog" aria-modal="true" aria-labelledby="sheet-round-title" @click.self="ask = null" @keydown.escape.window="ask = null">
        <div class="card !shadow-[var(--shadow-pop)] w-full max-w-sm p-5 space-y-4">
            <div>
                <h2 id="sheet-round-title" class="text-base font-semibold">Round · <span lang="en" x-text="ask?.label"></span></h2>
                <p class="text-sm text-muted">{{ __('Vergüldən sonra neçə rəqəm olsun?') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach([0, 1, 2, 3, 4] as $dg)
                    <button type="button" class="btn btn-sm min-w-10" :class="ask && rnd[ask.k] === {{ $dg }} ? 'btn-primary' : 'btn-secondary'" @click="setRound(ask.k, {{ $dg }}); ask = null">{{ $dg }}</button>
                @endforeach
            </div>
            <p class="text-[11px] text-muted">{{ __('Bütün sətirlərə tətbiq olunur; sonrakı sütunlar yuvarlaq rəqəmdən hesablanır.') }}</p>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-secondary btn-sm" x-show="ask && rnd[ask.k] !== undefined" @click="setRound(ask.k, null); ask = null">{{ __('Yuvarlaqlaşdırmanı ləğv et') }}</button>
                <button type="button" class="btn btn-ghost btn-sm" @click="ask = null">{{ __('Bağla') }}</button>
            </div>
        </div>
    </div>
</section>
