    {{-- Once an invoice exists the import form folds into a button (a second proforma can still come in). --}}
    <section class="card overflow-hidden mb-6" x-data="{ importing: {{ ($supplierInvoices->isEmpty() || session('import_errors') || $errors->has('file')) && ! $errors->has('amount') && ! old('additional') ? 'true' : 'false' }}, manual: {{ $errors->has('amount') ? 'true' : 'false' }}, extra: {{ old('additional') ? 'true' : 'false' }} }">
        <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 bg-brand-soft border-b-2 border-brand/30 border-l-4 border-l-brand">
            <div>
                <h2 class="text-base font-semibold text-brand-ink flex items-center gap-2"><x-icon name="sheet" class="size-5"/> {{ __('Məhsul qiyməti formalaşdırma mərhələsi') }} <span class="font-mono font-normal text-sm opacity-70">{{ $supplierInvoices->count() }}</span></h2>
                <p class="text-xs text-ink-2">{{ __('Satıcının fakturası → logistika, komissiya, RUB konvertasiyası → alıcıya satış qiyməti. Alış müqaviləsi:') }} @if($deal->purchaseContract){{ $deal->purchaseContract->number }}@else<b class="text-danger">{{ __('Müqavilə əlavə edilməyib') }}</b>@endif</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('invoices.template') }}" class="btn btn-secondary btn-sm"><x-icon name="download" class="size-4"/> {{ __('Excel şablonu') }}</a>
                @can('projects.create')<button type="button" class="btn btn-secondary btn-sm" @click="manual = !manual; if (manual) importing = false" :aria-expanded="manual"><x-icon name="pencil" class="size-4"/> {{ __('Fakturasız məbləğ') }}</button>@endcan
                @if($supplierInvoices->isNotEmpty())
                    @can('projects.create')<button type="button" class="btn btn-primary btn-sm" @click="extra = true; importing = false; manual = false" data-testid="additional-invoice"><x-icon name="plus" class="size-4"/> {{ __('Əlavə invoice yarat') }}</button>@endcan
                    @can('projects.create')<button type="button" class="btn btn-primary btn-sm" @click="importing = !importing; if (importing) manual = false" :aria-expanded="importing"><x-icon name="upload" class="size-4"/> <span x-text="importing ? {{ \Illuminate\Support\Js::from(__('Bağla')) }} : 'Faktura import et'"></span></button>@endcan
                @endif
            </div>
        </header>

        @if($supplierInvoices->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="table-g table-stack">
                    <thead><tr><th>{{ __('Proforma №') }}</th><th>{{ __('Tarix') }}</th><th class="!text-right">{{ __('Sətir') }}</th><th class="!text-right">{{ __('Məbləğ') }}</th><th>{{ __('Status') }}</th><th class="w-12"></th></tr></thead>
                    <tbody>
                    @foreach($supplierInvoices as $inv)
                        <tr class="group cursor-pointer hover:bg-brand-soft/40" title="{{ __('Fakturanı açmaq üçün klikləyin') }}" @click="if (!$event.target.closest('a, button')) window.location = @js(route('invoices.show', $inv))">
                            <td data-label="Proforma №"><span class="inline-flex flex-wrap items-center gap-2">
                                <a href="{{ route('invoices.show', $inv) }}" class="btn btn-primary btn-sm" title="{{ __('Logistika, komissiya, konvertasiya və qiymət hesablaması — bu mərhələdə nə baş verdiyinə baxın') }}"><x-icon name="arrow-right" class="size-3.5"/> {{ __('Mərhələyə daxil ol') }}</a>
                                <a href="{{ route('invoices.show', $inv) }}" class="font-mono font-semibold text-brand-ink underline decoration-brand/40 underline-offset-4 group-hover:decoration-brand">{{ $inv->number }}</a></span>
                                @if($inv->isManual())<span class="badge badge-slate ml-1">{{ __('Fakturasız') }}</span>@endif
                                @if($inv->isAdditional())<span class="badge badge-blue ml-1" title="{{ __('Logistika yoxdur — yalnız komissiya') }}">{{ __('Əlavə invoice') }}</span>@endif</td>
                            <td data-label="{{ __('Tarix') }}" class="font-mono text-xs">{{ azdate($inv->invoice_date) }}</td>
                            <td data-label="{{ __('Sətir') }}" class="num">{{ $inv->isManual() ? '—' : $inv->items_count }}</td>
                            <td data-label="{{ __('Məbləğ') }}" class="num">{{ money($inv->total, $inv->currency) }}</td>
                            <td data-label="Status"><x-status group="invoice" :value="$inv->status"/>
                                @if($inv->approval_status)@php [$al, $at] = \App\Models\Invoice::APPROVAL_STATUSES[$inv->approval_status]; @endphp<span class="badge badge-{{ $at }} ml-1">{{ __($al) }}</span>@endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1">
                                <a href="{{ route('invoices.show', $inv) }}" class="btn btn-secondary btn-sm group-hover:!border-brand group-hover:!text-brand-ink">{{ __('Aç') }} <x-icon name="arrow-right" class="size-3.5"/></a>
                                @can('projects.delete')
                                    <x-delete-form :action="route('invoices.destroy', $inv)" label="" :message="__('Faktura :v1, onun sətirləri və alıcı üçün sənədləri silinəcək.', ['v1' => $inv->number])"/>
                                @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                    @if($supplierInvoices->count() > 1)
                        <tfoot class="hidden md:table-footer-group"><tr class="bg-surface-2 font-semibold">
                            <td class="px-4 py-3" colspan="3">{{ __('Cəmi') }}</td>
                            {{-- per invoice currency, never converted --}}
                            <td class="px-4 py-3 text-right font-mono">{!! $supplierInvoices->groupBy('currency')->map(fn ($g, $c) => e(money($g->sum('total'), $c)))->implode('<br>') !!}</td><td></td><td></td>
                        </tr></tfoot>
                    @endif
                </table>
            </div>
        @endif

        @can('projects.create')
            {{-- Fakturasız: only the Total, without lines and documents; logistics, commission and RUB follow on the invoice page --}}
            <form method="POST" action="{{ route('invoices.manual', $deal) }}" x-show="manual" x-collapse @unless($errors->has('amount')) x-cloak @endunless class="p-5 border-t border-line bg-surface-2/50" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <h3 class="text-sm font-semibold mb-1">{{ __('Fakturasız — birbaşa məbləğlə daxil et') }}</h3>
                <p class="text-xs text-muted mb-4">{{ __('Excel əvəzinə yalnız Total məbləği yazılır (mallar və sənədlər hazırlanmır). Sonra fakturada logistika, komissiya və RUB çevirməsi adi qaydada tətbiq olunur.') }}</p>
                <div class="grid sm:grid-cols-2 lg:grid-cols-[160px_170px_110px_1fr_auto] gap-3 items-end">
                    <x-input name="number" :label="__('Nömrə (istəyə bağlı)')" placeholder="M-…"/>
                    <x-input name="invoice_date" type="date" :label="__('Faktura tarixi')" :value="old('invoice_date', today())" required :max="today()->format('Y-m-d')" fresh/>
                    <x-field :label="__('Valyuta')" name="currency">
                        <select name="currency" class="input">@foreach(config('glaust.currencies') as $c)<option value="{{ $c }}" @selected(old('currency', $deal->currency ?: 'EUR') === $c)>{{ $c }}</option>@endforeach</select>
                    </x-field>
                    <x-field label="Total" name="amount" required>
                        <input name="amount" value="{{ old('amount') }}" inputmode="decimal" class="input font-mono text-right @error('amount') is-invalid @enderror" placeholder="191 922,00" required>
                    </x-field>
                    <button class="btn btn-primary" :disabled="busy"><x-icon name="check" class="size-4"/> {{ __('Daxil et') }}</button>
                </div>
            </form>

            <form method="POST" action="{{ route('invoices.import', $deal) }}" x-show="importing" x-collapse @if($supplierInvoices->isNotEmpty() && ! session('import_errors') && ! $errors->has('file')) x-cloak @endif enctype="multipart/form-data" class="p-5 border-t border-line bg-surface-2/50" x-data="{
                files: [], busy: false,
                {{-- choosing again adds to what is chosen; the field itself always holds the whole list --}}
                add(list) { for (const f of Array.from(list || [])) if (! this.files.some(x => x.name === f.name && x.size === f.size)) this.files.push(f); this.files = this.files.slice(0, {{ \App\Support\Invoices\InvoiceBundle::MAX_FILES }}); this.sync(); },
                remove(i) { this.files.splice(i, 1); this.sync(); },
                sync() { const d = new DataTransfer(); this.files.forEach(f => d.items.add(Alpine.raw(f))); this.$refs.files.files = d.files; },
                pdf(n) { return /\.(pdf|png|jpe?g|webp)$/i.test(n); },
                label() { return this.files.length === 0 ? @js(__('Excel və ya PDF fayllarını seçin (.xlsx, .pdf)')) : (this.files.length === 1 ? this.files[0].name : @js(__(':n sənəd seçildi')).replace(':n', this.files.length)); },
             }" @submit="busy = true">
                @csrf
                <h3 class="text-sm font-semibold mb-1">{{ __('Satıcının fakturasını import et (Excel və ya PDF)') }}</h3>
                <p class="text-xs text-muted mb-4">{{ __('Satıcının öz faylını olduğu kimi yükləyin — şablon tələb olunmur. Excel-də sistem lazım olan sütunları (təsvir, miqdar, vahid, qiymət, məbləğ, HS kodu, nömrə) özü tapır; PDF-i və ya fakturanın şəklini AI oxuyub bizim formaya salır (ölçülər təsvirə yazılır). Hər iki halda təsdiqdən əvvəl sizə göstərilir.') }} <b class="font-medium text-ink-2">{{ __('Bir neçə sənəd seçsəniz (:n-a qədər), onların bütün malları bir fakturada birləşir.', ['n' => \App\Support\Invoices\InvoiceBundle::MAX_FILES]) }}</b></p>
                <div class="grid sm:grid-cols-[1fr_180px_auto] gap-3 items-end">
                    <label class="flex items-center gap-3 h-10 px-3 rounded-[10px] border border-dashed border-line-strong bg-surface cursor-pointer hover:border-brand min-w-0">
                        <x-icon name="sheet" class="size-5 text-success shrink-0" x-show="! files.length || ! files.every(f => pdf(f.name))"/>
                        <x-icon name="file-pdf" class="size-5 text-danger shrink-0" x-show="files.length && files.every(f => pdf(f.name))" x-cloak/>
                        <span class="text-sm truncate" :class="! files.length && 'text-faint'" x-text="label()"></span>
                        <input type="file" name="files[]" multiple x-ref="files" accept=".xlsx,.xls,.csv,.pdf,.png,.jpg,.jpeg,.webp" class="sr-only" required @change="add($event.target.files)">
                    </label>
                    <x-input name="invoice_date" type="date" :label="__('Faktura tarixi')" :value="today()" required :max="today()->format('Y-m-d')"/>
                    <button class="btn btn-primary" :disabled="busy"><x-icon name="upload" class="size-4"/> {{ __('Yüklə və analiz et') }}</button>
                </div>
                <ul class="mt-3 flex flex-wrap gap-2" x-show="files.length > 1" x-cloak>
                    <template x-for="(f, i) in files" :key="f.name + f.size">
                        <li class="flex items-center gap-2 rounded-lg border border-line bg-surface px-2.5 py-1 text-xs"><span class="truncate max-w-[260px]" x-text="f.name"></span>
                            <button type="button" class="text-danger" @click="remove(i)" aria-label="{{ __('Sil') }}"><x-icon name="x" class="size-3.5"/></button></li>
                    </template>
                </ul>
                @error('file')<p class="field-error">{{ $message }}</p>@enderror
                @if($importErrors)
                    <div class="mt-4 rounded-xl border border-danger/30 bg-danger-soft/40 p-4" role="alert">
                        <div class="text-sm font-semibold text-danger mb-2">{{ __('Faylda xətalar (heç nə yadda saxlanmadı):') }}</div>
                        <ul class="text-xs space-y-1 max-h-60 overflow-y-auto">
                            @foreach($importErrors as $line => $msg)
                                <li><span class="font-mono text-muted">{{ $line ? $line.__('-ci sətir') : __('Fayl') }}:</span> {{ $msg }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </form>

            {{-- «Əlavə invoice yarat»: the seller's further invoice, read like any other; the review asks only for our commission --}}
            @if($supplierInvoices->isNotEmpty())
                <div x-cloak x-show="extra" class="fixed inset-0 z-[75] grid place-items-center p-4" role="dialog" aria-modal="true" aria-labelledby="extra-title" @keydown.escape.window="extra = false">
                    <div class="absolute inset-0 bg-night/50 backdrop-blur-sm" @click="extra = false"></div>
                    <form method="POST" action="{{ route('invoices.import', $deal) }}" enctype="multipart/form-data" x-show="extra" x-trap.noscroll="extra"
                          x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                          class="relative w-full max-w-lg card !shadow-[var(--shadow-pop)]" data-testid="additional-form" x-data="{
                            files: [], busy: false,
                            pdf(n) { return /\.(pdf|png|jpe?g|webp)$/i.test(n); },
                            label() { return this.files.length === 0 ? @js(__('Excel və ya PDF fayllarını seçin (.xlsx, .pdf)')) : (this.files.length === 1 ? this.files[0].name : @js(__(':n sənəd seçildi')).replace(':n', this.files.length)); },
                         }" @submit="busy = true">
                        @csrf
                        <input type="hidden" name="additional" value="1">
                        <header class="flex items-start justify-between gap-4 px-6 py-4 border-b border-line">
                            <div>
                                <h2 id="extra-title" class="text-lg font-semibold">{{ __('Əlavə invoice yarat') }}</h2>
                                <p class="text-xs text-muted">{{ __('Satıcının əlavə fakturasını seçin — Excel və ya PDF. AI oxuyur, sonra yalnız komissiya faizini soruşur: logistika yoxdur, hesablama əsas fakturadakı kimidir.') }}</p>
                            </div>
                            <button type="button" class="btn btn-ghost btn-icon" @click="extra = false" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-5"/></button>
                        </header>
                        <div class="px-6 py-5 space-y-4">
                            <label class="flex items-center gap-3 h-11 px-3 rounded-[10px] border border-dashed border-line-strong bg-surface cursor-pointer hover:border-brand min-w-0">
                                <x-icon name="sheet" class="size-5 text-success shrink-0" x-show="! files.length || ! files.every(f => pdf(f.name))"/>
                                <x-icon name="file-pdf" class="size-5 text-danger shrink-0" x-show="files.length && files.every(f => pdf(f.name))" x-cloak/>
                                <span class="text-sm truncate" :class="! files.length && 'text-faint'" x-text="label()"></span>
                                <input type="file" name="files[]" multiple accept=".xlsx,.xls,.csv,.pdf,.png,.jpg,.jpeg,.webp" class="sr-only" required @change="files = Array.from($event.target.files || []).slice(0, {{ \App\Support\Invoices\InvoiceBundle::MAX_FILES }})">
                            </label>
                            <x-input name="invoice_date" id="extra-date" type="date" :label="__('Faktura tarixi')" :value="today()" required :max="today()->format('Y-m-d')" fresh/>
                            @if(old('additional'))@error('file')<p class="field-error">{{ $message }}</p>@enderror @endif
                        </div>
                        <footer class="flex justify-end gap-2 px-6 py-4 border-t border-line">
                            <button type="button" class="btn btn-ghost" @click="extra = false">{{ __('Ləğv et') }}</button>
                            <button class="btn btn-primary" :disabled="busy || ! files.length"><x-icon name="upload" class="size-4"/> {{ __('Yüklə və oxu') }}</button>
                        </footer>
                    </form>
                </div>
            @endif
        @endcan
    </section>



    {{-- Documents for the buyer, generated from each calculated seller invoice --}}
    <section class="card overflow-hidden mb-6" x-data>
        @include('partials.doc-preview')
        @can('projects.update')@include('sales-documents._email-modal')@endcan
        <header class="px-5 py-4 bg-saffron-soft border-b-2 border-saffron/40 border-l-4 border-l-saffron">
            <h2 class="text-base font-semibold flex items-center gap-2"><x-icon name="send" class="size-5 text-saffron"/> {{ __('Alıcı üçün sənədlər') }} <span class="font-mono font-normal text-sm opacity-70">{{ $deal->listedDocuments()->count() }}</span></h2>
            <p class="text-xs text-ink-2">{{ __('Proforma, spesifikasiya, Commercial Invoice və Packing List — satış müqaviləsinə (') }}@if($deal->saleContract){{ $deal->saleContract->number }}@else<b class="text-danger">{{ __('Müqavilə əlavə edilməyib') }}</b>@endif{{ __(') görə; redaktə edilə bilən sənədlərdir') }}</p>
        </header>
        @if($deal->listedDocuments()->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="table-g table-stack">
                    <thead><tr><th>{{ __('Sənəd') }}</th><th>{{ __('Nömrə') }}</th><th>{{ __('Tarix') }}</th><th>{{ __('Hesablama') }}</th><th class="!text-right">{{ __('Məbləğ') }}</th><th class="w-40"></th></tr></thead>
                    <tbody>
                    @foreach($deal->listedDocuments() as $d)
                        <tr>
                            <td data-label="{{ __('Sənəd') }}"><button type="button" class="font-medium text-ink hover:text-brand-ink text-left" @click="$dispatch('open-doc', { title: @js($d->title().' '.$d->number), url: @js(route('sales-documents.pdf', [$d, 'inline' => 1])), download: @js(route('sales-documents.pdf', $d)), edit: @js(route('sales-documents.show', $d)) })">{{ $d->title() }}</button><div class="text-[11px] text-muted">{{ $d->label() }}</div>
                                @if($d->emailed_at)<div class="text-[11px] text-success flex items-center gap-1" title="{{ $d->emailed_to }}" data-testid="doc-emailed"><x-icon name="mail" class="size-3"/> {{ __('E-poçtla göndərilib') }} · {{ azdate($d->emailed_at, true) }}</div>@endif</td>
                            <td data-label="{{ __('Nömrə') }}" class="font-mono">{{ $d->number }}</td>
                            <td data-label="{{ __('Tarix') }}" class="font-mono text-xs">{{ azdate($d->doc_date) }}</td>
                            <td data-label="{{ __('Hesablama') }}">@if($inv = $supplierInvoices->firstWhere('id', $d->source_invoice_id))<a href="{{ route('invoices.show', $inv) }}" class="font-mono text-xs hover:text-brand-ink">{{ $inv->number }}</a>@else — @endif</td>
                            <td data-label="{{ __('Məbləğ') }}" class="num">{{ $d->summary() }}</td>
                            <td class="text-right whitespace-nowrap">
                                <button type="button" class="btn btn-ghost btn-sm" @click="$dispatch('open-doc', { title: @js($d->title().' '.$d->number), url: @js(route('sales-documents.pdf', [$d, 'inline' => 1])), download: @js(route('sales-documents.pdf', $d)), edit: @js(route('sales-documents.show', $d)) })"><x-icon name="eye" class="size-3.5"/> {{ __('Bax') }}</button>
                                <a href="{{ route('sales-documents.show', $d) }}" class="btn btn-ghost btn-sm"><x-icon name="pencil" class="size-3.5"/> {{ __('Redaktə et') }}</a>
                                <a href="{{ route('sales-documents.pdf', $d) }}" class="btn btn-ghost btn-sm"><x-icon name="download" class="size-4"/> PDF</a>
                                <a href="{{ route('sales-documents.xlsx', $d) }}" class="btn btn-ghost btn-sm" data-testid="doc-xlsx"><x-icon name="sheet" class="size-4"/> Excel</a>
                                @can('projects.update')<button type="button" class="btn btn-ghost btn-sm" data-testid="doc-email" @click="$dispatch('mail-doc', {{ \Illuminate\Support\Js::from(\App\Support\Mail\DocumentMailer::payload($d, auth()->user())) }})"><x-icon name="mail" class="size-4"/> {{ __('E-poçtla göndər') }}</button>@endcan
                                @if($d->kind === 'commercial' && $d->source_invoice_id)@can('projects.update')<form method="POST" action="{{ route('sales-documents.to-proforma', $d) }}" class="inline" data-confirm-title="{{ __('Proformaya çevrilsin?') }}" data-confirm="{{ __('Bu Commercial Invoice-un hazırkı halı proformanın yeni versiyası (v2, v3 …) kimi əlavə olunacaq, Commercial Invoice isə yenidən redaktə üçün qalacaq. Köhnə proforma silinmir.') }}" data-confirm-action="{{ __('Proformaya çevir') }}">@csrf<button class="btn btn-ghost btn-sm" data-testid="to-proforma"><x-icon name="refresh" class="size-3.5"/> {{ __('Proformaya çevir') }}</button></form>@endcan @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="px-5 py-5 text-sm text-muted">{{ __('Satıcının fakturasında logistika, komissiya və RUB konvertasiyası tətbiq olunan kimi proforma faktura və spesifikasiya burada avtomatik yaranacaq.') }}</p>
        @endif
    </section>

    {{-- Proforma vs commercial invoice, and every change of their totals --}}
    @php
        $revisions = \App\Models\SalesDocumentRevision::where('deal_id', $deal->id)->with('user', 'document')->orderByDesc('id')->get();
        $pairs = \App\Models\SalesDocument::currentOf($deal->salesDocuments)->where('kind', 'proforma')->map(fn ($pf) => [
            'proforma' => $pf,
            'hidden' => (bool) $supplierInvoices->firstWhere('id', $pf->source_invoice_id)?->hidesProforma(),   // nobody needs it: only the Commercial Invoice is shown
            'commercial' => $deal->salesDocuments->where('source_invoice_id', $pf->source_invoice_id)->firstWhere('kind', 'commercial'),
            'first' => (float) ($revisions->where('sales_document_id', $pf->id)->last()?->total_before ?? $pf->grandTotal()),
        ]);
    @endphp
    @if($pairs->isNotEmpty())
        <section class="card overflow-hidden mb-6" x-data="{ history: false }">
            <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 bg-surface-2 border-b-2 border-line-strong border-l-4 border-l-ink-2">
                <div>
                    <h2 class="text-base font-semibold flex items-center gap-2"><x-icon name="history" class="size-5 text-ink-2"/> {{ __('Proforma və Commercial Invoice məbləğləri') }}</h2>
                    <p class="text-xs text-ink-2">{{ __('Proformanın ilk və cari məbləği, Commercial Invoice ilə fərq; hər dəyişiklik fərqi ilə yadda saxlanılır') }}</p>
                </div>
                @if($revisions->isNotEmpty())
                    <button type="button" class="btn btn-ghost btn-sm" @click="history = !history"><x-icon name="history" class="size-4"/> {{ __('Dəyişikliklər') }} ({{ $revisions->count() }})</button>
                @endif
            </header>
            <div class="overflow-x-auto">
                <table class="table-g table-stack">
                    <thead><tr><th>{{ __('Proforma') }}</th><th class="!text-right">{{ __('İlk məbləğ') }}</th><th class="!text-right">{{ __('Cari məbləğ') }}</th><th class="!text-right">{{ __('Dəyişiklik') }}</th><th>Commercial Invoice</th><th class="!text-right">{{ __('Məbləğ') }}</th><th class="!text-right">{{ __('Fərq (CI − proforma)') }}</th></tr></thead>
                    <tbody>
                    @foreach($pairs as $row)
                        @php $pf = $row['proforma']; $ci = $row['commercial']; $stale = array_filter([$row['hidden'] ? null : $pf, $ci], fn ($d) => $d && app(\App\Support\Invoices\SalesDocumentBuilder::class)->isStale($d)); $cur = $pf->grandTotal(); $change = round($cur - $row['first'], 2); $gap = $ci && ! $row['hidden'] ? round($ci->grandTotal() - $cur, 2) : null; if ($row['hidden']) { $change = 0; } @endphp
                        <tr>
                            <td data-label="{{ __('Proforma') }}">@if($row['hidden'])<span class="text-muted text-xs">{{ __('ehtiyac yoxdur') }}</span>@else<a href="{{ route('sales-documents.show', $pf) }}" class="font-mono font-medium hover:text-brand-ink">{{ $pf->number }}</a>@endif
                                @foreach($stale as $sd)<a href="{{ route('sales-documents.show', $sd) }}" class="badge badge-amber ml-1" title="{{ __('Sətirlər hazırkı hesablamadan fərqlənir — sənədi açıb «yenilə» düyməsini basın.') }}"><x-icon name="refresh" class="size-3"/> {{ $sd->kind === 'commercial' ? 'CI' : __('Proforma') }}: {{ __('yenilənməlidir') }}</a>@endforeach</td>
                            <td data-label="{{ __('İlk məbləğ') }}" class="num">{{ $row['hidden'] ? '—' : money($row['first'], $pf->currency) }}</td>
                            <td data-label="{{ __('Cari məbləğ') }}" class="num font-medium">{{ $row['hidden'] ? '—' : money($cur, $pf->currency) }}</td>
                            <td data-label="{{ __('Dəyişiklik') }}" @class(['num', 'text-success' => $change > 0, 'text-danger' => $change < 0])>{{ $change ? ($change > 0 ? '+' : '−').money(abs($change), $pf->currency) : '—' }}</td>
                            <td data-label="Commercial Invoice">@if($ci)<a href="{{ route('sales-documents.show', $ci) }}" class="font-mono hover:text-brand-ink">{{ $ci->number }}</a>@else <span class="text-muted text-xs">{{ __('hələ yoxdur') }}</span> @endif</td>
                            <td data-label="{{ __('Məbləğ') }}" class="num">{{ $ci ? money($ci->grandTotal(), $ci->currency) : '—' }}</td>
                            <td data-label="{{ __('Fərq (CI − proforma)') }}" @class(['num font-semibold', 'text-success' => $gap > 0, 'text-danger' => $gap < 0])>{{ $gap === null ? '—' : ($gap ? ($gap > 0 ? '+' : '−').money(abs($gap), $pf->currency) : money(0, $pf->currency)) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{-- where the money stands against the final amounts --}}
            @php $obx = \App\Support\DealObligations::for($deal); @endphp
            @if($obx['buyer']['received'] || $obx['seller']['paid'])
                <div class="grid md:grid-cols-2 gap-px bg-line border-t border-line text-sm">
                    <div class="bg-surface px-5 py-3">
                        <div class="text-xs text-muted mb-1">{{ __('Alıcı') }} · {{ $deal->counterparty?->name }}</div>
                        <div class="flex justify-between gap-3"><span class="text-muted">{{ $obx['buyer']['final'] ? __('Commercial Invoice üzrə') : __('Proforma üzrə') }}</span><span class="font-mono">{{ collect($obx['buyer']['billed'])->map(fn ($v, $c) => money($v, $c))->implode(' · ') ?: '—' }}</span></div>
                        <div class="flex justify-between gap-3"><span class="text-muted">{{ __('Ödəyib') }}</span><span class="font-mono">{{ collect($obx['buyer']['received'])->map(fn ($v, $c) => money($v, $c))->implode(' · ') ?: '0' }}</span></div>
                        @if($obx['buyer']['overpaid'])
                            <div class="flex justify-between gap-3 font-semibold text-danger"><span>{{ __('Alıcıya qaytarmalıyıq') }}</span><span class="font-mono">{{ collect($obx['buyer']['overpaid'])->map(fn ($v, $c) => money($v, $c))->implode(' · ') }}</span></div>
                        @elseif($obx['buyer']['due'])
                            <div class="flex justify-between gap-3 font-semibold text-success"><span>{{ __('Alıcı bizə borcludur') }}</span><span class="font-mono">{{ collect($obx['buyer']['due'])->map(fn ($v, $c) => money($v, $c))->implode(' · ') }}</span></div>
                        @else
                            <div class="text-success font-medium">{{ __('Hesablaşma bağlanıb') }}</div>
                        @endif
                    </div>
                    <div class="bg-surface px-5 py-3">
                        <div class="text-xs text-muted mb-1">{{ __('Satıcı') }} · {{ $deal->supplier?->name }}</div>
                        @php
                            $sellerInvs = $supplierInvoices->loadMissing('adjustments');
                            $adjs = $sellerInvs->flatMap->adjustments;
                        @endphp
                        <div class="flex justify-between gap-3"><span class="text-muted">{{ __('Satıcının fakturaları') }}</span><span class="font-mono">{{ $sellerInvs->groupBy('currency')->map(fn ($g, $c) => money($g->sum('total'), $c))->implode(' · ') ?: '—' }}</span></div>
                        @foreach($adjs as $adj)
                            <div class="flex items-start justify-between gap-3 text-xs" x-data="{ edit: false }">
                                <div class="min-w-0">
                                    <span class="text-muted">{{ __('Düzəliş') }} · {{ azdate($adj->adjustment_date) }}</span>
                                    <div class="text-faint truncate" title="{{ $adj->reason }}">{{ $adj->reason }}</div>
                                    @can('projects.update')
                                        <form method="POST" action="{{ route('invoice-adjustments.update', $adj) }}" x-show="edit" x-cloak class="mt-1 flex items-center gap-1">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="adjustment_date" value="{{ $adj->adjustment_date->toDateString() }}"><input type="hidden" name="reason" value="{{ $adj->reason }}">
                                            <input name="amount" value="{{ (float) $adj->amount }}" class="input !h-7 !w-28 font-mono text-right text-xs" inputmode="decimal">
                                            <button class="btn btn-primary btn-sm !h-7">{{ __('Saxla') }}</button>
                                        </form>
                                    @endcan
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <span @class(['font-mono', 'text-success' => $adj->amount < 0, 'text-danger' => $adj->amount > 0])>{{ $adj->amount > 0 ? '+' : '−' }}{{ money(abs($adj->amount), $adj->currency) }}</span>
                                    @can('projects.update')
                                        <button type="button" class="btn btn-ghost btn-icon btn-sm !size-6" @click="edit = !edit" aria-label="{{ __('Redaktə') }}"><x-icon name="pencil" class="size-3.5"/></button>
                                        <form method="POST" action="{{ route('invoice-adjustments.destroy', $adj) }}" data-confirm="{{ __('Bu düzəliş silinsin?') }}" data-confirm-action="{{ __('Sil') }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-icon btn-sm !size-6 text-danger" aria-label="{{ __('Sil') }}"><x-icon name="trash" class="size-3.5"/></button></form>
                                    @endcan
                                </div>
                            </div>
                        @endforeach
                        @if($adjs->isNotEmpty())
                            <div class="flex justify-between gap-3"><span class="text-muted">{{ __('Düzəlişdən sonra') }}</span><span class="font-mono">{{ collect($obx['seller']['invoiced'])->map(fn ($v, $c) => money($v, $c))->implode(' · ') }}</span></div>
                        @endif
                        @can('projects.update')
                            @if($sellerInvs->count() === 1)
                                <details class="text-xs mt-1">
                                    <summary class="cursor-pointer text-brand-ink">{{ __('Satıcı fakturasına düzəliş əlavə et') }}</summary>
                                    <form method="POST" action="{{ route('invoices.adjustments.store', $sellerInvs->first()) }}" class="mt-2 grid grid-cols-[1fr_130px_auto] gap-1">
                                        @csrf
                                        <input name="reason" class="input !h-8 text-xs" placeholder="{{ __('Səbəb (məs: satıcı az göndərdi)') }}">
                                        <input name="amount" class="input !h-8 font-mono text-right text-xs" inputmode="decimal" placeholder="−6,08" required>
                                        <input type="hidden" name="adjustment_date" value="{{ today()->toDateString() }}">
                                        <button class="btn btn-secondary btn-sm !h-8">{{ __('Əlavə et') }}</button>
                                    </form>
                                    <p class="text-faint mt-1">{{ __('Mənfi məbləğ — satıcıya borcumuz azalır (o bizə qaytarır); müsbət — artır.') }}</p>
                                </details>
                            @endif
                        @endcan
                        <div class="flex justify-between gap-3"><span class="text-muted">{{ __('Ödəmişik') }}</span><span class="font-mono">{{ collect($obx['seller']['paid'])->map(fn ($v, $c) => money($v, $c))->implode(' · ') ?: '0' }}</span></div>
                        @if($obx['seller']['overpaid'])
                            <div class="flex justify-between gap-3 font-semibold text-success"><span>{{ __('Satıcı bizə borcludur') }}</span><span class="font-mono">{{ collect($obx['seller']['overpaid'])->map(fn ($v, $c) => money($v, $c))->implode(' · ') }}</span></div>
                        @elseif($obx['seller']['due'])
                            <div class="flex justify-between gap-3 font-semibold text-danger"><span>{{ __('Satıcıya borcluyuq') }}</span><span class="font-mono">{{ collect($obx['seller']['due'])->map(fn ($v, $c) => money($v, $c))->implode(' · ') }}</span></div>
                        @else
                            <div class="text-success font-medium">{{ __('Hesablaşma bağlanıb') }}</div>
                        @endif
                    </div>
                </div>
            @endif
            @if($revisions->isNotEmpty())
                @php $details = \App\Support\Invoices\RevisionDetails::for($revisions); @endphp
                <ol x-show="history" x-cloak class="border-t border-line divide-y divide-line text-sm">
                    @foreach($revisions as $rv)
                        <li class="px-5 py-2.5 flex flex-wrap items-baseline gap-x-3 gap-y-1" x-data="{ more: false }">
                            <span class="font-medium">{{ $rv->document?->title() }} {{ $rv->document?->number }}</span>
                            <span class="font-mono text-xs text-muted">{{ money($rv->total_before, $rv->currency) }} → {{ money($rv->total_after, $rv->currency) }}</span>
                            <span @class(['font-mono text-xs font-semibold', 'text-success' => $rv->difference > 0, 'text-danger' => $rv->difference < 0])>{{ $rv->difference > 0 ? '+' : '−' }}{{ money(abs($rv->difference), $rv->currency) }}</span>
                            <span class="text-xs text-faint ml-auto">{{ $rv->user?->name ?? __('Sistem') }} · {{ azdate($rv->created_at, true) }}</span>
                            <span class="flex-1 text-xs text-muted">{{ $rv->reason ?: __('Əl ilə düzəliş') }}</span>
                            <button type="button" class="btn btn-secondary btn-sm" @click="more = !more" :aria-expanded="more"><x-icon name="eye" class="size-3.5"/> <span x-text="more ? {{ \Illuminate\Support\Js::from(__('Bağla')) }} : {{ \Illuminate\Support\Js::from(__('Ətraflı bax')) }}">{{ __('Ətraflı bax') }}</span></button>
                            <div x-show="more" x-cloak class="w-full mt-2 rounded-xl bg-surface-2 p-4 space-y-4">@include('deals._revision-details', ['detail' => $details[$rv->id] ?? null])</div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endif
