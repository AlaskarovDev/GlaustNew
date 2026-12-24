<x-layouts.app :title="$invoice->typeLabel().' '.$invoice->number" wide>
    @php $later = array_filter($columns, fn ($c) => ! $c[1]); @endphp
    <x-page-header :title="$invoice->type === 'supplier' ? __('Məhsul qiyməti formalaşdırma mərhələsi') : $invoice->typeLabel().' № '.$invoice->number" :back="route('deals.show', $invoice->deal)"
                   :subtitle="($invoice->type === 'supplier' ? __('Satıcının fakturası').' № '.$invoice->number.' · ' : '').($invoice->counterparty?->name ?? '').' · '.azdate($invoice->invoice_date).' · Sifariş '.$invoice->deal->code">
        <x-slot:actions>
            <a href="{{ route('invoices.export', [$invoice, 'format' => 'xlsx']) }}" class="btn btn-secondary"><x-icon name="sheet" class="size-4 text-success"/> {{ __('Excel') }}</a>
            <a href="{{ route('invoices.export', [$invoice, 'format' => 'pdf']) }}" class="btn btn-secondary"><x-icon name="file-pdf" class="size-4 text-danger"/> PDF</a>
            @if($invoice->type === 'supplier' && ! $invoice->isManual() && $invoice->items->isNotEmpty())
                @can('warehouse.create')
                    @php $received = \App\Models\StockDocument::where('invoice_id', $invoice->id)->whereNull('cancelled_at')->latest('id')->first(); @endphp
                    @if($received)
                        <a href="{{ route('warehouse.documents.show', $received) }}" class="btn btn-secondary"><x-icon name="package" class="size-4 text-success"/> {{ __('Anbarda') }}: {{ $received->doc_no }}</a>
                    @else
                        <a href="{{ route('warehouse.documents.create', ['type' => 'receipt', 'invoice' => $invoice->id]) }}" class="btn btn-secondary"><x-icon name="package" class="size-4"/> {{ __('Anbara qəbul et') }}</a>
                    @endif
                @endcan
            @endif
        </x-slot:actions>
    </x-page-header>

    @php
        $ourInvoice = ($invoice->hidesProforma() ? $invoice->salesDocuments->firstWhere('kind', 'commercial') : null) ?? \App\Models\SalesDocument::proformaOf($invoice->salesDocuments, $invoice->id);
        $ourTotal = $ourInvoice?->grandTotal();
        $manual = $invoice->isManual();
        $saleCur = $invoice->saleCurrency();
    @endphp
    {{-- Totals in their own currencies; AZN only on request, at the CBAR rates of a chosen date. --}}
    <div class="mb-6" x-data="{
            azn: false, date: @js($invoice->invoice_date->toDateString()), today: @js(today()->toDateString()),
            rates: {}, loading: false, error: '',
            async load() {
                this.error = ''; this.loading = true; const out = {};
                try {
                    for (const c of @js(array_values(array_unique(array_filter([$invoice->currency, $ourInvoice?->currency ?? ($manual ? $saleCur : null)]))))) {
                        if (c === 'AZN') { out[c] = 1; continue; }
                        const d = await glaustApi('/ajax/rate?currency=' + c + '&date=' + encodeURIComponent(this.date));
                        if (!d.ok) throw new Error(d.message);
                        out[c] = d.rate;
                    }
                    this.rates = out;
                } catch (e) { this.error = e.message; this.rates = {}; }
                this.loading = false;
            },
            inAzn(amount, cur) { return this.rates[cur] ? glaustFmt.fmt(amount * this.rates[cur], 2) + ' ₼' : '—'; },
         }" x-init="$watch('azn', v => v && load()); $watch('date', () => azn && load())">
        <div class="flex flex-wrap items-center justify-end gap-2 mb-2">
            <div x-show="azn" x-cloak class="flex items-center gap-2 text-sm">
                <label for="azn-date" class="text-muted">{{ __('CBAR kursu tarixi') }}</label>
                <input id="azn-date" type="date" x-model="date" :max="today" class="input !h-8 !w-40">
                <span class="text-xs text-danger" x-show="error" x-text="error"></span>
            </div>
            <button type="button" class="btn btn-sm" :class="azn ? 'btn-primary' : 'btn-secondary'" @click="azn = !azn" :aria-pressed="azn"><span class="font-mono">₼</span> <span x-text="azn ? {{ \Illuminate\Support\Js::from(__('AZN-i gizlət')) }} : {{ \Illuminate\Support\Js::from(__('AZN ilə göstər')) }}"></span></button>
        </div>
        <div class="grid grid-cols-2 xl:grid-cols-5 gap-4 stagger">
            <div class="card p-4" style="--i:0"><div class="text-xs text-muted">{{ __('Satıcının fakturası') }}</div><div class="text-xl font-semibold font-mono">{{ money($invoice->total, $invoice->currency) }}</div>
                <div class="text-[11px] text-muted mt-0.5" x-show="azn" x-cloak><span x-show="loading">…</span><span x-show="!loading" x-text="inAzn({{ (float) $invoice->total }}, @js($invoice->currency))"></span></div></div>
            <div class="card p-4" style="--i:1"><div class="text-xs text-muted">{{ $manual ? __('Alıcıya yekun məbləğ') : __('Alıcıya fakturamız') }}</div>
                @if($manual)
                    @if(($saleTotal = $invoice->saleTotal()) !== null)
                        <div class="text-xl font-semibold font-mono text-brand-ink">{{ money($saleTotal, $saleCur) }}</div>
                        <div class="text-[11px] text-muted mt-0.5" x-show="azn" x-cloak><span x-show="loading">…</span><span x-show="!loading" x-text="inAzn({{ $saleTotal }}, @js($saleCur))"></span></div>
                        <div class="text-[11px] text-faint" x-show="!azn">{{ __('sənəd hazırlanmır') }}</div>
                    @else
                        <div class="text-xl font-semibold text-faint">—</div><div class="text-[11px] text-faint">{{ __('0-cı addımda yazılır') }}</div>
                    @endif
                @elseif($ourInvoice)
                    <a href="{{ route('sales-documents.show', $ourInvoice) }}" class="block text-xl font-semibold font-mono hover:text-brand-ink">{{ money($ourTotal, $ourInvoice->currency) }}</a>
                    <div class="text-[11px] text-muted mt-0.5" x-show="azn" x-cloak><span x-show="loading">…</span><span x-show="!loading" x-text="inAzn({{ (float) $ourTotal }}, @js($ourInvoice->currency))"></span></div>
                    <div class="text-[11px] text-faint" x-show="!azn">{{ $ourInvoice->isProforma() ? 'Proforma' : $ourInvoice->title() }} {{ $ourInvoice->number }}</div>
                    @if($proformaStale ?? false)
                        <a href="{{ route('sales-documents.show', $ourInvoice) }}" class="mt-1 flex items-start gap-1 text-[11px] text-saffron hover:underline" data-testid="proforma-stale">
                            <x-icon name="alert" class="size-3.5 shrink-0 mt-px"/><span>{{ __('Köhnə hesablama ilə (kurs və ya sətirlər dəyişib). Sənəddə yeniləyin.') }}</span></a>
                    @endif
                @else
                    <div class="text-xl font-semibold text-faint">—</div><div class="text-[11px] text-faint">{{ __('hesablama bitəndə yaranır') }}</div>
                @endif
            </div>
            <div class="card p-4" style="--i:2"><div class="text-xs text-muted">{{ __('Sətir / miqdar') }}</div><div class="text-xl font-semibold font-mono">{{ $invoice->items->count() }}</div><div class="text-[11px] text-faint">{{ num($invoice->items->sum('quantity'), 2) }} {{ __('cəmi miqdar') }}</div></div>
        <div class="card p-4" style="--i:3"><div class="text-xs text-muted">{{ __('Müqavilə') }}</div>
            @if($invoice->contract)<a href="{{ route('contracts.show', $invoice->contract) }}" class="block font-mono font-semibold hover:text-brand-ink">{{ $invoice->contract->number }}</a>@else<div>—</div>@endif
            <div class="text-[11px] text-faint">{{ $invoice->type === 'supplier' ? __('alış müqaviləsi') : __('satış müqaviləsi') }}</div></div>
        <div class="card p-4" style="--i:4"><div class="text-xs text-muted">{{ __('Status') }}</div>
            @if(auth()->user()->can('projects.update'))
                <form method="POST" action="{{ route('invoices.status', $invoice) }}" x-data class="mt-1">@csrf @method('PUT')
                    <select name="status" class="input !h-8 text-sm" @change="$el.form.requestSubmit()" aria-label="{{ __('Status') }}">
                        @foreach(\App\Models\Invoice::STATUSES as $k => [$l])<option value="{{ $k }}" @selected($invoice->status === $k)>{{ __($l) }}</option>@endforeach
                    </select>
                </form>
            @else
                <x-status group="invoice" :value="$invoice->status"/>
            @endif
        </div>
        </div>
    </div>

    @if($invoice->type === 'supplier')
        @if(! $manual && \App\Services\InvoiceApprovalService::flowEnabled())@include('invoices._approval')@endif
        @if($manual)
            <div class="card p-4 mb-5 flex gap-3 text-sm bg-surface-2"><x-icon name="info" class="size-5 text-brand shrink-0"/>
                <div>{{ __('Fakturasız məbləğ: mallar daxil edilmir, sənədlər hazırlanmır və hesablama aparılmır. Yekun məbləğ 0-cı addımda yazılır; logistika, komissiya və kurslar yalnız yadda saxlanılır.') }}</div></div>
        @endif
        @if($manual)@include('invoices._final')@endif
        @unless($manual)@include('invoices._terms')@endunless
        @include('invoices._payment_plan')
        <div class="flex items-baseline justify-between gap-3 mb-3">
            <h2 class="text-sm font-semibold text-ink-2">{{ __('Hesablama addımları') }}</h2>
            <p class="text-xs text-muted">{{ $manual ? __('Yalnız yadda saxlanılır — cədvələ və yekun məbləğə təsir etmir') : __('Hər addım tətbiq olunduqca cədvəldəki uyğun sütunlar dolur') }}</p>
        </div>
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4 mb-6 items-stretch">
            @if($invoice->isAdditional())
                <section class="card step-card" data-testid="additional-step">
                    <header class="step-head">
                        <span class="step-no">1</span>
                        <div class="min-w-0">
                            <h2 class="step-title">{{ __('Əlavə invoice') }}</h2>
                            <p class="step-sub">{{ __('Logistika yoxdur — yalnız komissiya') }}</p>
                        </div>
                        <span class="badge badge-blue ml-auto shrink-0">{{ __('Logistika: 0') }}</span>
                    </header>
                    <div class="step-summary">
                        <div class="step-meta">{{ __('Komissiya hər sətirdə Total × faiz kimi hesablanır; kurs və yuvarlaqlaşdırma əsas fakturadan götürülüb. Komissiyanı və kursu burada dəyişmək olar.') }}</div>
                    </div>
                </section>
            @else
                @include('invoices._logistics')
            @endif
            @include('invoices._commission')
            @include('invoices._rub')
        </div>
        @if($manual)@include('invoices._forecast_azn')@endif
    @endif

    @include('invoices._lines')

    @if($invoice->type === 'supplier' && ! $manual)
        @include('invoices._documents')
    @endif

    <div class="grid lg:grid-cols-[minmax(0,1fr)_380px] gap-6 items-start">
        @include('partials.history', ['history' => $history])
        <div class="space-y-6">
            @include('partials.attachments', ['model' => $invoice, 'type' => 'invoice', 'ability' => 'projects.update'])
            @if(auth()->user()->can('projects.delete'))
                <x-delete-form :action="route('invoices.destroy', $invoice)" :label="__('Fakturanı sil')" button="btn btn-ghost w-full text-danger hover:!bg-danger-soft" :message="__('Faktura :v1, onun sətirləri və alıcı üçün sənədləri silinəcək.', ['v1' => $invoice->number])"/>
            @endif
        </div>
    </div>
</x-layouts.app>
