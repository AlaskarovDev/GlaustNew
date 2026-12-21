{{-- The deal's two contracts: purchase (with the seller) and sale (with the buyer). --}}
    @include('partials.doc-preview')
    <div class="grid xl:grid-cols-2 gap-6 mb-6">
        @foreach([[__('Alqı-satqı müqaviləsi'), __('satıcı ilə'), $deal->purchaseContract, 'bg-saffron', 'purchase'], [__('Alqı-satqı müqaviləsi'), __('alıcı ilə'), $deal->saleContract, 'bg-brand', 'sale']] as [$title, $with, $c, $bar, $kind])
            @php $own = $deal->attachments->where('side', $kind); @endphp
            <section class="card relative overflow-hidden">
                <div class="absolute inset-x-0 top-0 h-1 {{ $bar }}"></div>
                <header class="flex items-center justify-between px-5 pt-5">
                    <h2 class="text-sm font-semibold">{{ $title }} <span class="text-muted font-normal">— {{ $with }}</span></h2>
                    @if($c)<x-status group="contract" :value="$c->status"/>@endif
                </header>
                @if($c)
                    <div class="px-5 py-4">
                        <a href="{{ route('contracts.show', $c) }}" class="font-mono font-semibold hover:text-brand-ink">{{ $c->number }}</a>
                        <div class="text-sm text-ink-2">{{ $c->subject }}</div>
                        <div class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-sm">
                            <span><span class="text-muted">{{ __('Məbləğ:') }}</span> <span class="font-mono">{{ money($c->amount, $c->currency) }}</span></span>
                            <span><span class="text-muted">AZN:</span> <span class="font-mono">{{ money($c->amount_azn) }}</span></span>
                            <span><span class="text-muted">{{ __('Tarix:') }}</span> <span class="font-mono">{{ azdate($c->contract_date) }}</span></span>
                        </div>
                        <div class="mt-4 space-y-1.5">
                            <div class="text-xs font-medium text-muted">{{ __('Müqavilə sənədləri') }}</div>
                            @forelse($c->attachments as $f)
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('attachments.download', $f) }}" class="min-w-0 flex-1 flex items-center gap-2 text-sm hover:text-brand-ink"><x-icon name="file-pdf" class="size-4 text-danger shrink-0"/> <span class="truncate">{{ $f->original_name }}</span> <span class="text-xs text-faint">{{ $f->humanSize() }}</span></a>
                                    @if($f->isViewable())<button type="button" class="btn btn-secondary btn-sm shrink-0" @click="$dispatch('open-doc', {{ \Illuminate\Support\Js::from($f->previewData()) }})"><x-icon name="eye" class="size-3.5"/> {{ __('Bax') }}</button>@endif
                                    @if(in_array(strtolower(pathinfo($f->original_name, PATHINFO_EXTENSION)), \App\Support\Contracts\ContractReader::EXTENSIONS, true) && auth()->user()->can('projects.update') && auth()->user()->can('contracts.create'))<form method="POST" action="{{ route('deals.contract-files.read', [$deal, $f]) }}" class="shrink-0">@csrf <button class="btn btn-secondary btn-sm" title="{{ __('Müqaviləni oxuyub CRM-in boş sahələrini və sənədləri doldurur') }}"><x-icon name="sparkles" class="size-3.5"/> {{ __('AI ilə oxu') }}</button></form>@endif
                                    @can('contracts.update')
                                        <x-delete-form :action="route('attachments.destroy', $f)" label="" :message="'«'.$f->original_name.'» silinsin?'" button="btn btn-ghost btn-sm btn-icon text-faint hover:text-danger"/>
                                    @endcan
                                </div>
                            @empty
                                <p class="text-xs text-faint">{{ __('Müqavilə faylı yoxdur — «Redaktə» ilə əlavə edin.') }}</p>
                            @endforelse
                            <a href="{{ route('contracts.pdf', $c) }}" target="_blank" class="inline-flex items-center gap-1.5 text-xs font-medium text-brand-ink hover:underline"><x-icon name="printer" class="size-3.5"/> {{ __('Müqavilə kartı (PDF)') }}</a>
                        </div>
                    </div>
                @elseif($own->isEmpty())
                    <div class="px-5 py-6 text-sm"><b class="text-danger">{{ __('Müqavilə əlavə edilməyib') }}.</b> @can('projects.update')<a href="{{ route('deals.edit', $deal) }}" class="text-brand-ink hover:underline">{{ __('Müqavilə faylı əlavə et') }}</a>@endcan</div>
                @endif
                @if($own->isNotEmpty())
                    <div class="px-5 py-4 space-y-1.5">
                        <div class="text-xs font-medium text-muted">{{ __('Müqavilə sənədləri') }}</div>
                        @foreach($own as $f)
                            <div class="flex items-center gap-2">
                                <a href="{{ route('attachments.download', $f) }}" class="min-w-0 flex-1 flex items-center gap-2 text-sm hover:text-brand-ink"><x-icon name="file-pdf" class="size-4 text-danger shrink-0"/> <span class="truncate">{{ $f->original_name }}</span> <span class="text-xs text-faint">{{ $f->humanSize() }}</span></a>
                                @if($f->isViewable())<button type="button" class="btn btn-secondary btn-sm shrink-0" @click="$dispatch('open-doc', {{ \Illuminate\Support\Js::from($f->previewData()) }})"><x-icon name="eye" class="size-3.5"/> {{ __('Bax') }}</button>@endif
                                @if(in_array(strtolower(pathinfo($f->original_name, PATHINFO_EXTENSION)), \App\Support\Contracts\ContractReader::EXTENSIONS, true) && auth()->user()->can('projects.update') && auth()->user()->can('contracts.create'))<form method="POST" action="{{ route('deals.contract-files.read', [$deal, $f]) }}" class="shrink-0">@csrf <button class="btn btn-secondary btn-sm" title="{{ __('Müqaviləni oxuyub CRM-in boş sahələrini və sənədləri doldurur') }}"><x-icon name="sparkles" class="size-3.5"/> {{ __('AI ilə oxu') }}</button></form>@endif
                                @can('projects.update')
                                    <x-delete-form :action="route('attachments.destroy', $f)" label="" :message="'«'.$f->original_name.'» silinsin?'" button="btn btn-ghost btn-sm btn-icon text-faint hover:text-danger"/>
                                @endcan
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach
    </div>
