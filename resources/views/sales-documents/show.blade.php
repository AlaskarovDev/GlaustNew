@php
    $pf = in_array($doc->kind, ['proforma', 'commercial'], true);   // English layout (the commercial invoice follows the proforma)
    $prefix = $doc->kind === 'commercial' ? 'Inv.' : 'Proforma Inv.';
    $canEdit = auth()->user()->can('projects.update');
    $linesData = collect(old('lines', $doc->lines))->values()->map(fn ($l, $i) => [
        'was' => (string) (old('lines') === null ? $i : ($l['was'] ?? '')),
        'description' => (string) ($l['description'] ?? ''), 'note' => (string) ($l['note'] ?? ''), 'hs_code' => (string) ($l['hs_code'] ?? ''), 'uom' => (string) ($l['uom'] ?? ''),
        'quantity' => isset($l['quantity']) && $l['quantity'] !== '' ? (string) (is_numeric($l['quantity']) ? (float) $l['quantity'] : $l['quantity']) : '',
        'unit_price' => isset($l['unit_price']) && $l['unit_price'] !== '' ? (string) (is_numeric($l['unit_price']) ? (float) $l['unit_price'] : $l['unit_price']) : '',
    ])->values();
    // the specification: a line under each good's name (what kind of product it is), filled by the AI on request
    $noteMode = $doc->kind === 'specification' && ! $sheet;
    $notesCfg = ['on' => $linesData->contains(fn ($l) => $l['note'] !== ''), 'url' => route('ajax.line-notes', [], false),
        'done' => __('Sətir təsvirləri yazıldı — yoxlayıb yadda saxlayın.')];
    $extras = collect(old('extra_rows', $doc->extra_rows ?? []))->map(fn ($x) => ['label' => (string) ($x['label'] ?? ''), 'amount' => is_numeric($x['amount'] ?? null) ? str_replace('.', ',', (string) (float) $x['amount']) : (string) ($x['amount'] ?? '')])->values();
    $proformaTotal = $doc->isProforma() || $doc->sourceInvoice?->hidesProforma() ? null : \App\Models\SalesDocument::where('source_invoice_id', $doc->source_invoice_id)->where('kind', 'proforma')->current()->first()?->grandTotal();
    // the number or the date of the Commercial Invoice changed: the other documents of the invoice are asked about
    $others = $doc->kind === 'commercial' && $canEdit && $doc->source_invoice_id ? \App\Models\SalesDocument::where('source_invoice_id', $doc->source_invoice_id)->whereKeyNot($doc->id)->current()->get() : collect();
    $askFields = $others->isEmpty() ? null : [
        'saved' => ['number' => (string) $doc->number, 'doc_date' => $doc->doc_date->toDateString()], 'labels' => ['number' => __('Sənədin nömrəsi'), 'doc_date' => __('Sənədin tarixi')],
        'docs' => $others->map(fn ($d) => ['id' => $d->id, 'title' => $d->title(), 'number' => (string) $d->number, 'doc_date' => $d->doc_date->toDateString()])->values(),
    ];
@endphp
<x-layouts.app :title="$doc->title().' '.$doc->number" wide>
    <x-page-header :title="$doc->title().' № '.$doc->number" :back="route('deals.show', [$doc->deal, 'tab' => 'invoices'])"
                   :subtitle="$doc->label().' · '.($doc->counterparty?->name ?? '').' · Sifariş '.$doc->deal?->code">
        <x-slot:actions>
            @if($sibling)
                <a href="{{ route('sales-documents.show', $sibling) }}" class="btn btn-secondary"><x-icon name="contract" class="size-4"/> {{ $sibling->title() }}</a>
            @endif
            <a href="{{ route('sales-documents.pdf', [$doc, 'inline' => 1]) }}" target="_blank" rel="noopener" class="btn btn-secondary"><x-icon name="eye" class="size-4"/> {{ __('PDF-ə bax') }}</a>
            <a href="{{ route('sales-documents.xlsx', $doc) }}" class="btn btn-secondary"><x-icon name="sheet" class="size-4"/> {{ __('Excel yüklə') }}</a>
            @if($doc->kind === 'commercial' && $doc->source_invoice_id)@can('projects.update')<form method="POST" action="{{ route('sales-documents.to-proforma', $doc) }}" class="inline" data-confirm-title="{{ __('Proformaya çevrilsin?') }}" data-confirm="{{ __('Bu Commercial Invoice-un hazırkı halı proformanın yeni versiyası (v2, v3 …) kimi əlavə olunacaq, Commercial Invoice isə yenidən redaktə üçün qalacaq. Köhnə proforma silinmir.') }}" data-confirm-action="{{ __('Proformaya çevir') }}">@csrf<button class="btn btn-secondary" data-testid="to-proforma"><x-icon name="refresh" class="size-3.5"/> {{ __('Proformaya çevir') }}</button></form>@endcan @endif
            <a href="{{ route('sales-documents.pdf', $doc) }}" class="btn btn-primary"><x-icon name="file-pdf" class="size-4"/> {{ __('PDF yüklə') }}</a>
            @if($canEdit)<button type="button" class="btn btn-primary" x-data data-testid="doc-email" @click="$dispatch('mail-doc', {{ \Illuminate\Support\Js::from(\App\Support\Mail\DocumentMailer::payload($doc, auth()->user())) }})"><x-icon name="mail" class="size-4"/> {{ __('E-poçtla göndər') }}</button>@endif
        </x-slot:actions>
    </x-page-header>

    <div class="rounded-xl border border-brand/25 bg-brand-soft/50 px-4 py-3 mb-4 flex flex-wrap items-start gap-3 text-sm">
        <x-icon name="pencil" class="size-4 text-brand-ink mt-0.5 shrink-0"/>
        <div class="flex-1 min-w-[220px]">
            <b class="text-brand-ink">{{ __('Redaktə edilə bilən sənəd.') }}</b>
            {{ __('Hesablamadan avtomatik yaradılıb; bütün sahələr və sətirlər dəyişdirilə bilər. PDF hər dəfə son yadda saxlanmış vəziyyətdən yaradılır, dəyişikliklər aşağıdakı tarixçədə qalır.') }}
        </div>
        <span class="text-xs text-muted">{{ __('Son dəyişiklik:') }} {{ azdate($doc->updated_at, true) }}{{ $doc->editor ? ' · '.$doc->editor->name : '' }}</span>
    </div>

    @if($pay)
        <div class="card px-5 py-4 mb-4 flex flex-wrap items-center gap-x-8 gap-y-2 text-sm">
            <span class="text-muted">{{ __('Ödənilib') }} <b class="text-ink tabular-nums">{{ collect($pay['paid'])->map(fn ($v, $c) => money($v, $c))->implode(' + ') }}</b>
                @if($pay['value'] !== null && array_keys($pay['paid']) !== [$doc->currency])<span class="tabular-nums">= {{ money($pay['value'], $doc->currency) }}</span>@endif
            </span>
            @if($pay['due'] !== null)
                <span class="text-muted">{{ __('Ödənilməlidir') }} <b class="text-ink tabular-nums">{{ money($pay['due'], $doc->currency) }}</b></span>
                <span class="text-xs text-muted flex-1 min-w-[220px]">{{ __('Sifarişin mədaxillərindən avtomatik hesablanır və PDF-də «Paid» və «To be paid» sətirlərində göstərilir.') }}</span>
            @else
                <span class="text-xs text-saffron flex-1 min-w-[220px]">{{ __('Ödəniş gününün CBAR məzənnəsi yoxdur, ona görə qalıq hesablanmadı və PDF-də göstərilmir.') }}</span>
            @endif
        </div>
    @endif

    @if($stale && $canEdit)
        <div class="rounded-xl border border-saffron/40 bg-saffron-soft/50 px-4 py-3 mb-4 flex flex-wrap items-center gap-3 text-sm" role="status">
            <x-icon name="alert" class="size-4 text-saffron shrink-0"/>
            @if($doc->kind === 'commercial')
                <span class="flex-1 min-w-[220px]">{{ __('Sətirlər spesifikasiyanın (proformanın) hazırkı halından fərqlənir — miqdar, qiymət və ya ödəniş dəyişibsə, Commercial Invoice-i yeniləyin və ya əl ilə düzəldin.') }}</span>
                <form method="POST" action="{{ route('sales-documents.refresh', $doc) }}" data-confirm="{{ __('Sətirlər spesifikasiyadan yenidən yazılsın? Nömrə və rekvizitlər qalır; məbləğ dəyişərsə fərq tarixçədə qeyd olunur.') }}" data-confirm-action="{{ __('Yenilə') }}">
                    @csrf
                    <button class="btn btn-secondary btn-sm"><x-icon name="refresh" class="size-4"/> {{ __('Spesifikasiyadan yenilə') }}</button>
                </form>
            @else
            <span class="flex-1 min-w-[220px]">{{ __('Sətirlər faktura') }} <b>{{ $doc->sourceInvoice?->number }}</b>{{ __('-in hazırkı hesablamasından fərqlənir (əl ilə dəyişilib və ya hesablama yenilənib).') }}</span>
            <form method="POST" action="{{ route('sales-documents.refresh', $doc) }}" data-confirm="{{ __('Sətirlər hesablamadan yenidən yazılsın? Sətirlərdə əl ilə edilən dəyişikliklər itəcək (rekvizitlər qalır).') }}" data-confirm-action="{{ __('Yenilə') }}">
                @csrf
                <button class="btn btn-secondary btn-sm"><x-icon name="refresh" class="size-4"/> {{ __('Hesablamadan yenilə') }}</button>
            </form>
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('sales-documents.update', $doc) }}" class="space-y-6" x-data="@if($sheet) docSheet({{ \Illuminate\Support\Js::from($sheet + ['freight' => (string) old('freight', (float) $doc->freight ?: ''), 'insurance' => (string) old('insurance', (float) $doc->insurance ?: ''), 'extras' => $extras, 'proformaTotal' => $proformaTotal, 'savedTotal' => $doc->grandTotal()]) }}) @else {
            lines: @js($linesData),
            freight: @js((string) old('freight', (float) $doc->freight ?: '')),
            insurance: @js((string) old('insurance', (float) $doc->insurance ?: '')),
            extras: @js($extras),
            proformaTotal: @js($proformaTotal),
            savedTotal: @js($doc->grandTotal()),
            num(v) { const n = parseFloat(String(v ?? '').replace(/[\s ]/g, '').replace(',', '.')); return isNaN(n) ? 0 : n; },
            lineTotal(l) { return Math.round(this.num(l.quantity) * this.num(l.unit_price) * 100) / 100; },
            subtotal() { return Math.round(this.lines.reduce((s, l) => s + this.lineTotal(l), 0) * 100) / 100; },
            total() { return Math.round((this.subtotal() + this.num(this.freight) + this.num(this.insurance) + this.extras.reduce((s, x) => s + this.num(x.amount), 0)) * 100) / 100; },
            diff() { return this.proformaTotal === null ? null : Math.round((this.total() - this.proformaTotal) * 100) / 100; },
            add() { this.lines.push({ description: '', note: '', hs_code: '', uom: this.lines.at(-1)?.uom || '', quantity: '', unit_price: '', was: '' }); this.$nextTick(() => this.$root.querySelector('tbody tr:last-child textarea')?.focus()); },
            remove(i) { if (this.lines.length > 1) this.lines.splice(i, 1); },
            move(i, d) { const j = i + d; if (j < 0 || j >= this.lines.length) return; [this.lines[i], this.lines[j]] = [this.lines[j], this.lines[i]]; },
            moved() { return glaustMoved(this.lines); },
            fmt: (v) => glaustFmt.fmt(v, 2),
         } @endif" @if($canEdit && $doc->source_invoice_id) x-ask-order="moved()" @endif @if($askFields) data-fields="{{ json_encode($askFields) }}" @endif>
        @csrf @method('PUT')
        <fieldset @disabled(! $canEdit) class="space-y-6 min-w-0">
            <div class="grid lg:grid-cols-2 gap-6">
                <section class="card p-5 space-y-4">
                    <h2 class="text-sm font-semibold">{{ __('Rekvizitlər') }}</h2>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <x-field :label="$pf ? $prefix.' Number' : 'Спецификация №'" name="number" required>
                            <input name="number" value="{{ old('number', $doc->number) }}" class="input font-mono @error('number') is-invalid @enderror" required>
                        </x-field>
                        <x-field :label="$pf ? $prefix.' Date' : 'Дата (от)'" name="doc_date" required>
                            <input type="date" name="doc_date" value="{{ old('doc_date', $doc->doc_date->toDateString()) }}" class="input @error('doc_date') is-invalid @enderror" required>
                        </x-field>
                        <x-field :label="$pf ? 'Contract N' : 'к Контракту №'" name="contract_number">
                            <input name="contract_number" value="{{ old('contract_number', $doc->contract_number) }}" class="input font-mono">
                        </x-field>
                        <x-field :label="$pf ? 'Cont. Date' : 'Дата контракта'" name="contract_date">
                            <input name="contract_date" value="{{ old('contract_date', $doc->contract_date) }}" placeholder="09.02.2023" class="input font-mono">
                        </x-field>
                    </div>
                    @if($pf)
                        <x-field :label="__('Başlıqdakı şirkət adı')" name="heading" :hint="__('PDF-in yuxarı sol küncündə böyük hərflərlə')">
                            <input name="heading" value="{{ old('heading', $doc->heading) }}" class="input">
                        </x-field>
                    @endif
                </section>

                <section class="card p-5 space-y-4">
                    @if($pf)
                        <h2 class="text-sm font-semibold">{{ __('Tərəflər') }}</h2>
                        <div class="grid sm:grid-cols-2 gap-4">
                            <x-field label="SELLER" name="seller_block" :hint="__('Hər sətir PDF-də ayrıca sətir olur')">
                                <textarea name="seller_block" rows="6" class="input text-[13px]">{{ old('seller_block', $doc->seller_block) }}</textarea>
                            </x-field>
                            <x-field label="CUSTOMER" name="customer_block">
                                <textarea name="customer_block" rows="6" class="input text-[13px]">{{ old('customer_block', $doc->customer_block) }}</textarea>
                            </x-field>
                        </div>
                        <x-field label="Signature" name="seller_signatory" :hint="__('Şirkət tənzimləmələrindəki direktordan avtomatik')">
                            <input name="seller_signatory" value="{{ old('seller_signatory', $doc->seller_signatory) }}" placeholder="General Director …" class="input">
                        </x-field>
                    @else
                        <h2 class="text-sm font-semibold">{{ __('İmzalar') }}</h2>
                        <x-field label="От ПРОДАВЦА" name="seller_signatory">
                            <input name="seller_signatory" value="{{ old('seller_signatory', $doc->seller_signatory) }}" placeholder="Генеральный директор …" class="input">
                        </x-field>
                        <x-field label="От ПОКУПАТЕЛЯ" name="buyer_signatory">
                            <input name="buyer_signatory" value="{{ old('buyer_signatory', $doc->buyer_signatory) }}" placeholder="Генеральный директор …" class="input">
                        </x-field>
                    @endif
                </section>
            </div>

            @if($sheet)
                @include('sales-documents._sheet')
            @else
            <section class="card overflow-hidden" @if($noteMode) x-data="lineNotes(@js($notesCfg))" @endif>
                <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-line">
                    <div>
                        <h2 class="text-sm font-semibold">{{ __('Sətirlər') }} <span class="font-mono text-muted font-normal" x-text="lines.length"></span></h2>
                        <p class="text-xs text-muted">{{ __('Məbləğ = miqdar × qiymət, qəpiyə qədər. Sətir əlavə etmək, silmək və yerini dəyişmək olar.') }}</p>
                    </div>
                    @if($canEdit)
                        <div class="flex flex-wrap items-center gap-2">
                            @if($noteMode)
                                <div class="relative">
                                    <button type="button" class="btn btn-secondary btn-sm" x-show="!on" @click="ask = !ask" :disabled="busy" aria-haspopup="dialog" :aria-expanded="ask"
                                            data-testid="line-notes"><x-icon name="sparkles" class="size-4"/> <span x-text="busy ? {{ \Illuminate\Support\Js::from(__('AI yazır…')) }} : {{ \Illuminate\Support\Js::from(__('Sətir təsvirləri')) }}"></span></button>
                                    <div x-show="on" x-cloak class="flex items-center gap-1">
                                        <button type="button" class="btn btn-ghost btn-sm" @click="fill()" :disabled="busy"><x-icon name="sparkles" class="size-4"/> <span x-text="busy ? {{ \Illuminate\Support\Js::from(__('AI yazır…')) }} : {{ \Illuminate\Support\Js::from(__('AI ilə yenidən yaz')) }}"></span></button>
                                        <button type="button" class="btn btn-ghost btn-sm text-danger" @click="clear()" :disabled="busy"><x-icon name="x" class="size-4"/> {{ __('Təsvirləri sil') }}</button>
                                    </div>
                                    <div x-show="ask" x-cloak x-transition @click.outside="ask = false" @keydown.escape.window="ask = false" role="dialog" aria-label="{{ __('Sətir təsvirləri') }}"
                                         class="absolute right-0 top-full mt-2 z-30 w-80 card !shadow-[var(--shadow-pop)] p-4 space-y-3 text-sm">
                                        <p>{{ __('Hər məhsulun adının altına onun növü yazılsınmı? Məsələn:') }} <span class="italic" lang="ru">самоклеящаяся плёнка в рулонах</span>.</p>
                                        <p class="text-xs text-muted">{{ __('AI hər sətir üçün məhsulun adına görə təxmin edəcək; yadda saxlamazdan əvvəl düzəldə bilərsiniz.') }}</p>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" class="btn btn-ghost btn-sm" @click="ask = false">{{ __('Xeyr') }}</button>
                                            <button type="button" class="btn btn-primary btn-sm" @click="fill()"><x-icon name="sparkles" class="size-4"/> {{ __('Bəli, AI ilə yaz') }}</button>
                                        </div>
                                    </div>
                                </div>
                            @endif
                            <button type="button" class="btn btn-secondary btn-sm" @click="add()"><x-icon name="plus" class="size-4"/> {{ __('Sətir əlavə et') }}</button>
                        </div>
                    @endif
                </header>
                @error('lines')<p class="field-error px-5 pt-3">{{ $message }}</p>@enderror
                @foreach($errors->get('lines.*') as $msgs)<p class="field-error px-5 pt-1">{{ $msgs[0] }}</p>@endforeach
                <div class="overflow-x-auto">
                    <table class="table-g text-[13px]">
                        <thead lang="{{ $pf ? 'en' : 'ru' }}">
                        <tr>
                            <th class="w-12">{{ $pf ? 'Item #' : 'Поз.' }}</th>
                            <th class="min-w-[240px]">{{ $pf ? 'Description' : 'Наименование товара' }}</th>
                            @if($pf)<th class="w-32">{{ __('Custom Code') }}</th>@endif
                            <th class="w-28 !text-right">{{ $pf ? 'QTY' : 'Количество' }}</th>
                            <th class="w-24">{{ $pf ? 'UOM' : 'Ед. изм.' }}</th>
                            <th class="w-32 !text-right">{{ $pf ? 'Unit Price '.$doc->currency : 'Цена, '.($doc->currency === 'RUB' ? 'руб.' : $doc->currency) }}</th>
                            <th class="w-36 !text-right">{{ $pf ? 'Total Price '.$doc->currency : 'Сумма, '.($doc->currency === 'RUB' ? 'руб.' : $doc->currency) }}</th>
                            <th class="w-20"><span class="sr-only">{{ __('Əməliyyat') }}</span></th>
                        </tr>
                        </thead>
                        <tbody @if($canEdit) x-sort-rows="lines.splice(to, 0, ...lines.splice(from, 1))" @endif>
                        <template x-for="(l, i) in lines" :key="i">
                            <tr class="align-top">
                                <td class="font-mono pt-4 whitespace-nowrap">@if($canEdit)<span role="button" tabindex="0" data-grip class="inline-grid place-items-center size-6 -ml-1 rounded cursor-grab active:cursor-grabbing touch-none text-faint hover:text-ink hover:bg-surface-2 align-middle" title="{{ __('Sürüşdürüb yerini dəyişin') }}" aria-label="{{ __('Sətrin yerini dəyiş (yuxarı / aşağı ox düymələri)') }}" x-show="lines.length > 1"><x-icon name="grip" class="size-3.5"/></span>@endif<span x-text="i + 1"></span><input type="hidden" :name="`lines[${i}][was]`" :value="l.was"></td>
                                <td><textarea :name="`lines[${i}][description]`" x-model="l.description" rows="1" class="input !h-auto min-h-9 py-1.5 text-[13px] resize-y" :aria-label="{{ \Illuminate\Support\Js::from(__('Təsvir, sətir ')) }} + (i + 1)"></textarea>
                                    @if($noteMode)<input x-show="on" x-cloak :name="on ? `lines[${i}][note]` : null" x-model="l.note" maxlength="{{ \App\Support\Invoices\LineNoteGuesser::MAX }}" lang="ru" placeholder="самоклеящаяся плёнка в рулонах"
                                        class="input !h-8 mt-1 text-[12px] italic" :aria-label="{{ \Illuminate\Support\Js::from(__('Sətrin təsviri, sətir ')) }} + (i + 1)">@endif</td>
                                @if($pf)<td><input :name="`lines[${i}][hs_code]`" x-model="l.hs_code" class="input !h-9 font-mono" :aria-label="{{ \Illuminate\Support\Js::from(__('Gömrük kodu, sətir ')) }} + (i + 1)"></td>@else<input type="hidden" :name="`lines[${i}][hs_code]`" :value="l.hs_code">@endif
                                <td><input :name="`lines[${i}][quantity]`" x-model="l.quantity" inputmode="decimal" class="input !h-9 font-mono text-right" :aria-label="{{ \Illuminate\Support\Js::from(__('Miqdar, sətir ')) }} + (i + 1)"></td>
                                <td><input :name="`lines[${i}][uom]`" x-model="l.uom" class="input !h-9" :aria-label="{{ \Illuminate\Support\Js::from(__('Ölçü vahidi, sətir ')) }} + (i + 1)"></td>
                                <td><input :name="`lines[${i}][unit_price]`" x-model="l.unit_price" inputmode="decimal" class="input !h-9 font-mono text-right" :aria-label="{{ \Illuminate\Support\Js::from(__('Qiymət, sətir ')) }} + (i + 1)"></td>
                                <td class="num font-medium text-ink pt-4" x-text="fmt(lineTotal(l))"></td>
                                <td class="pt-2">
                                    @if($canEdit)
                                        <div class="flex items-center gap-0.5">
                                            <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="move(i, -1)" :disabled="i === 0" aria-label="{{ __('Yuxarı') }}"><x-icon name="chevron-up" class="size-4"/></button>
                                            <button type="button" class="btn btn-ghost btn-icon btn-sm text-danger" @click="remove(i)" :disabled="lines.length === 1" aria-label="{{ __('Sətri sil') }}"><x-icon name="trash" class="size-4"/></button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        </template>
                        </tbody>
                        <tfoot>
                        <tr class="bg-surface-2">
                            <td colspan="{{ $pf ? 6 : 5 }}" class="px-4 py-3 text-right font-semibold">{{ $pf ? 'Subtotal ('.$doc->currency.')' : 'ИТОГО' }}</td>
                            <td class="px-4 py-3 text-right font-mono font-semibold" x-text="fmt(subtotal())"></td><td></td>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
            @endif

            <div class="grid lg:grid-cols-[minmax(0,1fr)_380px] gap-6 items-start">
                <section class="card p-5 space-y-4">
                    <h2 class="text-sm font-semibold">{{ $pf ? 'Special Notes, Terms of Sale' : 'Условия' }}</h2>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <x-field :label="$pf ? 'Payment Terms' : 'Условия оплаты'" name="payment_terms">
                            <input name="payment_terms" value="{{ old('payment_terms', $doc->payment_terms) }}" class="input">
                        </x-field>
                        <x-field :label="$pf ? 'Delivery Terms' : 'Срок поставки'" name="delivery_terms">
                            <input name="delivery_terms" value="{{ old('delivery_terms', $doc->delivery_terms) }}" placeholder="{{ $pf ? 'DAP Moscow, 21 weeks (150 days)' : 'DAP 21 недель (150 календарных дней)' }}" class="input">
                        </x-field>
                    </div>
                    <x-field :label="__('Əlavə qeyd (PDF-də görünür)')" name="notes">
                        <textarea name="notes" rows="2" class="input">{{ old('notes', $doc->notes) }}</textarea>
                    </x-field>
                </section>

                <section class="card p-5 space-y-3">
                    <h2 class="text-sm font-semibold">{{ __('Cəm') }}</h2>
                    @if($pf)
                        <div class="grid grid-cols-2 gap-3">
                            <x-field :label="__('Freight')" name="freight"><input name="freight" x-model="freight" inputmode="decimal" placeholder="-" class="input font-mono text-right"></x-field>
                            <x-field :label="__('Insurance')" name="insurance"><input name="insurance" x-model="insurance" inputmode="decimal" placeholder="-" class="input font-mono text-right"></x-field>
                        </div>
                        {{-- the user's own rows of the totals --}}
                        <template x-for="(x, i) in extras" :key="i">
                            <div class="flex items-center gap-2">
                                <input :name="`extra_rows[${i}][label]`" x-model="x.label" maxlength="60" required placeholder="{{ __('Sətrin adı (məs: Discount)') }}" aria-label="{{ __('Sətrin adı') }}" class="input flex-1 min-w-0">
                                <input :name="`extra_rows[${i}][amount]`" x-model="x.amount" inputmode="decimal" placeholder="-" aria-label="{{ __('Məbləğ') }}" class="input !w-32 font-mono text-right">
                                <button type="button" class="btn btn-ghost btn-sm !px-2 text-danger" @click="extras.splice(i, 1)" aria-label="{{ __('Sil') }}"><x-icon name="trash" class="size-4"/></button>
                            </div>
                        </template>
                        @error('extra_rows.*')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                        <button type="button" class="btn btn-secondary btn-sm" x-show="extras.length < 10" @click="extras.push({ label: '', amount: '' })"><x-icon name="plus" class="size-4"/> {{ __('Sətir əlavə et') }}</button>
                        <p class="text-[11px] text-muted">{{ __('Əlavə sətirlər PDF-də Insurance ilə TOTAL arasında görünür və cəmə əlavə olunur; endirim üçün mənfi məbləğ yazın.') }}</p>
                    @endif
                    <div class="flex items-baseline justify-between rounded-lg bg-surface-2 px-3 py-2.5">
                        <span class="text-sm text-muted">{{ $pf ? 'TOTAL ('.$doc->currency.')' : 'Итого' }}</span>
                        <span class="font-mono text-lg font-semibold" x-text="fmt(total())"></span>
                    </div>
                    <template x-if="diff() !== null">
                        <div class="text-xs rounded-lg px-3 py-2" :class="diff() === 0 ? 'bg-success-soft text-success' : 'bg-danger-soft text-danger'">
                            {{ __('Proforma cəmi:') }} <span class="font-mono" x-text="fmt(proformaTotal)"></span> ·
                            <span x-text="diff() === 0 ? 'eynidir' : {{ \Illuminate\Support\Js::from(__('fərq: ')) }} + (diff() > 0 ? '+' : '') + fmt(diff())"></span>
                        </div>
                    </template>
                    @if($sheet && $canEdit)
                        <div x-cloak x-show="Math.abs(goodsDiff()) >= 0.01" class="rounded-lg border border-brand/30 bg-brand-soft/40 p-3 text-xs">
                            {{ __('Alış məbləği dəyişir:') }} <span class="font-mono" x-text="fmt(savedGoods)"></span> → <span class="font-mono" x-text="fmt(sum('H'))"></span> {{ $doc->sourceInvoice?->currency }}
                            (<span class="font-mono" x-text="(goodsDiff() > 0 ? '+' : '') + fmt(goodsDiff())"></span>) — {{ __('satıcıya olan borc da buna uyğun dəyişəcək.') }}
                        </div>
                    @endif
                    @if($doc->kind === 'commercial' && $canEdit)
                        <div x-cloak x-show="Math.abs(total() - savedTotal) >= 0.01" class="rounded-lg border border-saffron/40 bg-saffron-soft/40 p-3 space-y-2">
                            <div class="text-xs">{{ __('Məbləğ dəyişir:') }} <span class="font-mono" x-text="fmt(savedTotal)"></span> → <span class="font-mono" x-text="fmt(total())"></span>
                                (<span class="font-mono" x-text="(total() - savedTotal > 0 ? '+' : '') + fmt(Math.round((total() - savedTotal) * 100) / 100)"></span>) — {{ __('fərq tarixçədə qeyd olunacaq.') }}</div>
                            <input name="revision_reason" maxlength="255" class="input" value="{{ old('revision_reason') }}" placeholder="{{ __('Səbəb (məs: alıcı miqdarı dəyişdi)') }}">
                            <label class="flex items-start gap-2 text-xs" @if($sheet) x-show="Math.abs(goodsDiff()) < 0.01" @endif>
                                <input type="checkbox" name="adjust_seller" value="1" class="mt-0.5" @checked(old('adjust_seller'))>
                                <span>{{ __('Satıcının fakturasına da eyni nisbətdə düzəliş yaz') }} <span class="text-muted">{{ __('(satıcının fakturası səhv olubsa; fakturanın özü artıq dəyişdirilibsə, işarələməyin)') }}</span></span>
                            </label>
                        </div>
                    @endif
                    @unless($pf)
                        <p class="text-[11px] text-muted">{{ __('Sözlə:') }} {{ \App\Support\RuMoney::words($doc->grandTotal(), $doc->currency) }} <span class="text-faint">{{ __('(yadda saxladıqdan sonra yenilənir)') }}</span></p>
                    @endunless
                </section>
            </div>
        </fieldset>

        @if($canEdit)
            <div class="sticky bottom-4 z-20 flex justify-end pr-16">
                <div class="card !shadow-[var(--shadow-pop)] flex items-center gap-3 px-4 py-3">
                    <span class="text-sm text-muted hidden sm:inline">{{ __('Cəmi:') }} <span class="font-mono text-ink" x-text="fmt(total()) + ' {{ $doc->currency }}'"></span></span>
                    <button class="btn btn-primary"><x-icon name="check" class="size-4"/> {{ __('Yadda saxla') }}</button>
                </div>
            </div>
        @endif
    </form>

    @if($canEdit && $doc->source_invoice_id)@include('partials.reorder-ask')@endif
    @if($askFields)@include('partials.fields-ask')@endif

    <div class="grid lg:grid-cols-[minmax(0,1fr)_380px] gap-6 items-start mt-6">
        @include('partials.history', ['history' => $history])
        <div class="space-y-3">
            @if($doc->sourceInvoice)
                <a href="{{ route('invoices.show', $doc->sourceInvoice) }}" class="card card-hover p-4 flex items-center gap-3 text-sm">
                    <x-icon name="sheet" class="size-5 text-success"/>
                    <span class="flex-1">{{ __('Hesablama: satıcının fakturası') }} <b class="font-mono">{{ $doc->sourceInvoice->number }}</b></span>
                    <x-icon name="chevron-right" class="size-4 text-muted"/>
                </a>
            @endif
            @can('projects.delete')
                <x-delete-form :action="route('sales-documents.destroy', $doc)" :label="$doc->title().' sil'" button="btn btn-ghost w-full text-danger hover:!bg-danger-soft" :message="$doc->title().' '.$doc->number.__(' silinəcək. Fakturadan yenidən yaratmaq olar.')"/>
            @endcan
        </div>
    </div>
    @if($canEdit)@include('sales-documents._email-modal')@endif
</x-layouts.app>
