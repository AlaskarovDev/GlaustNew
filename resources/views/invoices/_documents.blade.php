{{-- The buyer's documents generated from this calculation: proforma (EN), specification (RU), commercial invoice (EN), packing list — all editable. --}}
@php $docs = $invoice->listedDocuments(); @endphp
<section class="card mb-6 overflow-hidden" id="documents" x-data>
    <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-b border-line">
        <div>
            <h2 class="text-base font-semibold flex items-center gap-2"><x-icon name="send" class="size-5 text-brand"/> {{ __('Alıcı üçün sənədlər') }}</h2>
            <p class="text-xs text-muted">{{ __('3 addım tamamlananda avtomatik yaradılır; sonra hər sahə redaktə edilə və PDF yenidən yüklənə bilər.') }}</p>
        </div>
        @if(session('documents_created'))
            <span class="badge badge-green">{{ __('Yeni yaradıldı:') }} {{ implode(', ', session('documents_created')) }}</span>
        @endif
        @if(! $invoice->isManual())
            <form method="POST" action="{{ route('invoices.needs-proforma', $invoice) }}" class="flex items-center gap-2 text-xs" data-testid="needs-proforma">@csrf
                <span class="text-muted">{{ __('Proformaya ehtiyac varmı?') }}</span> <b>{{ $invoice->hidesProforma() ? __('Xeyr') : __('Bəli') }}</b>
                @can('projects.update')<input type="hidden" name="needs_proforma" value="{{ $invoice->hidesProforma() ? 1 : 0 }}"><button class="text-brand-ink hover:underline">{{ __('Dəyiş') }}</button>@endcan
            </form>
        @endif
    </header>

    @if($docs->isNotEmpty())
        <div class="grid md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-line">
            @foreach($docs as $d)
                <div class="p-5 flex items-start gap-4 cursor-pointer hover:bg-surface-2/50 transition-colors" @click="if (!$event.target.closest('a, button')) $dispatch('open-doc', { title: @js($d->title().' '.$d->number), url: @js(route('sales-documents.pdf', [$d, 'inline' => 1])), download: @js(route('sales-documents.pdf', $d)), edit: @js(route('sales-documents.show', $d)) })">
                    <span class="grid place-items-center size-11 shrink-0 rounded-xl {{ $d->isProforma() ? 'bg-brand-soft text-brand-ink' : 'bg-saffron-soft text-saffron' }}"><x-icon name="file-pdf" class="size-5"/></span>
                    <div class="min-w-0 flex-1">
                        <button type="button" class="font-semibold text-left hover:text-brand-ink" @click="$dispatch('open-doc', { title: @js($d->title().' '.$d->number), url: @js(route('sales-documents.pdf', [$d, 'inline' => 1])), download: @js(route('sales-documents.pdf', $d)), edit: @js(route('sales-documents.show', $d)) })">{{ $d->title() }} <span class="font-mono">{{ $d->number }}</span></button>
                        <div class="text-xs text-muted">{{ $d->label() }} · {{ azdate($d->doc_date) }} · <span class="font-mono text-ink">{{ $d->summary() }}</span></div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button type="button" class="btn btn-secondary btn-sm" @click="$dispatch('open-doc', { title: @js($d->title().' '.$d->number), url: @js(route('sales-documents.pdf', [$d, 'inline' => 1])), download: @js(route('sales-documents.pdf', $d)), edit: @js(route('sales-documents.show', $d)) })"><x-icon name="eye" class="size-3.5"/> {{ __('Bax') }}</button>
                            <a href="{{ route('sales-documents.show', $d) }}" class="btn btn-ghost btn-sm"><x-icon name="pencil" class="size-3.5"/> {{ __('Redaktə et') }}</a>
                            <a href="{{ route('sales-documents.pdf', $d) }}" class="btn btn-ghost btn-sm"><x-icon name="download" class="size-4"/> PDF</a>
                            <a href="{{ route('sales-documents.xlsx', $d) }}" class="btn btn-ghost btn-sm"><x-icon name="sheet" class="size-4"/> Excel</a>
                            @if($d->kind === 'commercial' && $d->source_invoice_id)@can('projects.update')<form method="POST" action="{{ route('sales-documents.to-proforma', $d) }}" class="inline" data-confirm-title="{{ __('Proformaya çevrilsin?') }}" data-confirm="{{ __('Bu Commercial Invoice-un hazırkı halı proformanın yeni versiyası (v2, v3 …) kimi əlavə olunacaq, Commercial Invoice isə yenidən redaktə üçün qalacaq. Köhnə proforma silinmir.') }}" data-confirm-action="{{ __('Proformaya çevir') }}">@csrf<button class="btn btn-ghost btn-sm" data-testid="to-proforma"><x-icon name="refresh" class="size-3.5"/> {{ __('Proformaya çevir') }}</button></form>@endcan @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @php $missing = array_diff($invoice->hidesProforma() ? ['specification', 'commercial', 'packing'] : ['proforma', 'specification', 'commercial', 'packing'], $docs->pluck('kind')->all()); @endphp
    @include('partials.doc-preview')

    @if($missing)
        <div class="px-5 py-4 {{ $docs->isNotEmpty() ? 'border-t border-line' : '' }} flex flex-wrap items-center gap-3 text-sm">
            @if($invoice->rubReady())
                <span class="flex-1 text-muted">{{ $docs->isEmpty() ? __('Sənədlər hələ yaradılmayıb.') : __('Yaradılmayıb və ya silinib:').' '.collect($missing)->map(fn ($k) => \App\Models\SalesDocument::KINDS[$k][0])->implode(', ') }}</span>
                @can('projects.update')
                    <form method="POST" action="{{ route('invoices.documents', $invoice) }}">@csrf
                        <button class="btn btn-primary btn-sm"><x-icon name="sparkles" class="size-4"/> {{ __('Hesablamadan yarat') }}</button>
                    </form>
                @endcan
            @else
                <span class="text-muted">{{ __('Proforma, spesifikasiya, Commercial Invoice və Packing List logistika, komissiya və RUB konvertasiyası tətbiq olunan kimi burada avtomatik yaranacaq.') }}</span>
            @endif
        </div>
    @endif
</section>
