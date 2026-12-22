<x-layouts.app :title="'Sifariş '.$deal->code">
    @php
        $supplierInvoices = $deal->invoices->where('type', 'supplier');
        $customerInvoices = $deal->invoices->where('type', 'customer');
        $importErrors = session('import_errors', []);
    @endphp
    <x-page-header :title="$deal->title" :back="route('projects.show', [$deal->project, 'tab' => 'deals'])"
                   :subtitle="'Sifariş '.$deal->code.' · '.azdate($deal->deal_date).__(' · Layihə ').$deal->project->code">
        <x-slot:actions>
            @can('warehouse.create')
                <a href="{{ route('warehouse.documents.create', ['type' => 'issue', 'deal' => $deal->id]) }}" class="btn btn-secondary"><x-icon name="package" class="size-4"/> {{ __('Anbardan məxaric') }}</a>
            @endcan
            @can('projects.update')
                <a href="{{ route('deals.edit', $deal) }}" class="btn btn-secondary"><x-icon name="pencil" class="size-4"/> {{ __('Redaktə') }}</a>
            @endcan
            @can('projects.delete')
                @php $sum = app(\App\Services\DealRemover::class)->summary($deal); @endphp
                <x-danger-delete :action="route('deals.destroy', $deal)" :code="$deal->code" :title="__('Sifariş :v1 silinsin?', ['v1' => $deal->code])"
                    :items="[__('Satıcı fakturaları') => $sum['invoices'], __('Alıcı sənədləri') => $sum['documents'], __('Mədaxillər (bank hərəkəti ilə)') => $sum['payments'],
                             __('Satıcıya ödənişlər (komissiya ilə)') => $sum['supplier_payments'], __('Logistika invoysları və ödənişləri') => $sum['logistics'], __('Valyuta alış-satışı') => $sum['exchanges'], __('Sifarişin xərcləri') => $sum['expenses']]"
                    :note="__('Bank hesablarından silinmələr, mədaxillər və valyuta alış-satışı (hər iki hesabdakı hərəkəti ilə) geri qaytarılır.')"/>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap items-center gap-2 -mt-4 mb-6">
        <x-status group="deal" :value="$deal->status"/>
        <span class="badge badge-slate">{{ __('Alış valyutası') }}: <span class="font-mono ml-1">{{ $deal->currency }}</span></span>
        <span class="badge badge-slate">{{ __('Satış valyutası') }}: <span class="font-mono ml-1">{{ $deal->saleCurrency() }}</span></span>
        @if($deal->responsible)<span class="badge badge-slate">{{ $deal->responsible->name }}</span>@endif
    </div>

    @if($deal->pl_external)
        <div data-testid="pl-external" class="card p-4 mb-6 text-sm flex items-start gap-2 border-brand/30 bg-brand-soft/40">
            <x-icon name="info" class="size-5 shrink-0"/>
            <span><b>{{ __('Mənfəət-zərərə artıq daxildir.') }}</b> {{ __('Bu sifariş şirkətin öz hesabatından köçürülüb: ödənişləri bank çıxarışındakı əməliyyatlara bağlanıb. Mənfəət-zərər, balans, pul axını və təsisçi hesabatı onu ikinci dəfə saymır.') }}
                <span class="block mt-1" data-testid="sale-act">@if($deal->act_date){{ __('1C satış aktı') }} № {{ $deal->act_number }} · {{ azdate($deal->act_date) }}@else{{ __('1C satış aktı hələ yoxdur — ödənişlər avans sayılır.') }}@endif</span></span>
        </div>
    @endif

    {{-- a contract file added on the order: AI reads it, has read it, or could not --}}
    @foreach(\App\Jobs\ReadDealContract::status($deal) as $side => $st)
        <div data-testid="contract-read" @class(['card p-4 mb-6 text-sm flex flex-wrap items-center gap-2', 'border-danger/30 bg-danger-soft/50' => $st['state'] === 'failed', 'border-success/40 bg-success-soft/50' => $st['state'] === 'done', 'border-brand/30 bg-brand-soft/40' => $st['state'] === 'reading'])>
            <x-icon name="sparkles" class="size-5 shrink-0"/> <b>{{ $side === 'sale' ? __('Alıcı ilə müqavilə') : __('Satıcı ilə müqavilə') }}:</b>
            @if($st['state'] === 'failed')
                <span>{{ $st['message'] }} {{ __('Fayl «Müqavilələr» bölməsində qalıb.') }}</span>
            @elseif($st['state'] === 'done')
                <span>{{ $st['message'] }}</span>
            @else
                <span>{{ __('AI faylı oxuyur: müqavilə, CRM və sənədlər bir dəqiqəyə doldurulacaq.') }}</span>
                @isset($st['at'])<x-seconds :since="$st['at']" class="font-semibold text-brand"/>@endisset
                <a href="{{ request()->fullUrl() }}" class="btn btn-secondary btn-sm ml-auto">{{ __('Yenilə') }}</a>
                @if($tab === 'contracts')<div x-data x-init="setTimeout(() => location.reload(), 5000)"></div>@endif
            @endif
        </div>
    @endforeach

    {{-- Flow: seller -> us -> buyer --}}
    <ol class="grid md:grid-cols-[1fr_auto_1fr_auto_1fr] items-stretch gap-3 mb-6" aria-label="{{ __('Sifariş axını') }}">
        <li class="card p-4">
            <div class="text-xs text-muted">{{ __('Satıcı (məhsulu ondan alırıq)') }}</div>
            <div class="font-semibold truncate">{{ $deal->supplier?->name ?? '—' }}</div>
            <div class="text-xs text-muted">{{ $deal->supplier?->country }}@if($deal->purchaseContract) · <a href="{{ route('deals.show', [$deal, 'tab' => 'contracts']) }}" class="font-mono hover:text-brand-ink">{{ $deal->purchaseContract->number }}</a>@endif</div>
        </li>
        <li class="hidden md:grid place-items-center text-faint"><x-icon name="arrow-right" class="size-5"/></li>
        <li class="card p-4 bg-brand-soft/40 border-brand/30">
            <div class="text-xs text-muted">{{ __('Vasitəçi') }}</div>
            <div class="font-semibold truncate">{{ tenant()->name }}</div>
            <div class="text-xs text-muted">{{ __('alış + xərclər → satış') }}</div>
        </li>
        <li class="hidden md:grid place-items-center text-faint"><x-icon name="arrow-right" class="size-5"/></li>
        <li class="card p-4">
            <div class="text-xs text-muted">{{ __('Alıcı (məhsulu ona satırıq)') }}</div>
            <div class="font-semibold truncate">{{ $deal->counterparty?->name ?? '—' }}</div>
            <div class="text-xs text-muted">{{ $deal->counterparty?->country }}@if($deal->saleContract) · <a href="{{ route('deals.show', [$deal, 'tab' => 'contracts']) }}" class="font-mono hover:text-brand-ink">{{ $deal->saleContract->number }}</a>@endif</div>
        </li>
    </ol>

    {{-- Work in its natural order: 1 invoices & documents -> 2 the buyer pays -> 3 logistics --}}
    @php
        $received = $deal->payments->groupBy('currency')->map(fn ($g) => $g->sum('amount'));
        $tabs = [
            'invoices' => ['1', __('Data'), $supplierInvoices->count() + $deal->listedDocuments()->count()],
            'income' => ['2', __('Pul köçürmələri'), $deal->payments->count()],
            'logistics' => ['3', 'Logistika', $deal->logisticsActs->count()],
            'finance' => ['₼', __('Maliyyə icmalı'), null],
            'contracts' => [null, __('Müqavilələr'), collect([$deal->purchaseContract, $deal->saleContract])->filter()->count()],
        ];
    @endphp
    @include('deals._obligations')
    @php $gaps = \App\Support\DealGaps::for($deal, \App\Support\DealObligations::for($deal)); @endphp

    <div @class(['flex flex-wrap items-center gap-3', $gaps ? 'mb-3' : 'mb-6'])>
    <nav class="deal-steps min-w-0" aria-label="{{ __('Sifariş bölmələri') }}">
        @foreach($tabs as $key => [$no, $label, $count])
            <a href="{{ route('deals.show', [$deal, 'tab' => $key]) }}" @class(['deal-step', 'is-active' => $tab === $key, 'is-missing' => isset($gaps[$key])]) @if($tab === $key) aria-current="page" @endif>
                <span class="deal-step-no">@if($no){{ $no }}@else<x-icon name="signature" class="size-4"/>@endif</span>
                <span class="font-medium">{{ $label }}</span>
                @if($count)<span class="deal-step-count">{{ $count }}</span>@endif
            </a>
            @if($key === 'logistics')<span class="mx-1 h-6 w-px bg-line shrink-0" aria-hidden="true"></span>@elseif(! $loop->last)<x-icon name="chevron-right" class="size-4 text-faint shrink-0 hidden sm:block"/>@endif
        @endforeach
    </nav>
    @can('bank.create') @include('deals._exchange-popup') @endcan
    </div>

    @if($gaps)
        <ul class="flex flex-wrap gap-2 mb-6" data-testid="deal-gaps" aria-label="{{ __('Çatışmayanlar') }}">
            @foreach($gaps as $key => $text)
                <li><a href="{{ route('deals.show', [$deal, 'tab' => $key]) }}" class="inline-flex items-center gap-2 rounded-lg border border-danger/30 bg-danger-soft px-3 py-1.5 text-sm font-medium text-danger hover:border-danger"><x-icon name="alert" class="size-4 shrink-0"/> {{ $text }}</a></li>
            @endforeach
        </ul>
    @endif

    @if($tab === 'invoices')
        @include('deals._tab-invoices')
    @elseif($tab === 'income')
        @include('deals._tab-income')
    @elseif($tab === 'logistics')
        @include('deals._tab-logistics')
    @elseif($tab === 'finance')
        @include('deals._tab-finance')
    @else
        @include('deals._tab-contracts')
    @endif

    <div class="grid lg:grid-cols-[minmax(0,1fr)_380px] gap-6 items-start">
        @include('partials.history', ['history' => $history])
        <div class="space-y-6">
            @if($deal->notes)<section class="card p-5"><h2 class="text-sm font-semibold mb-2">{{ __('Qeydlər') }}</h2><p class="text-sm whitespace-pre-line">{{ $deal->notes }}</p></section>@endif
            @include('partials.attachments', ['model' => $deal, 'type' => 'deal', 'ability' => 'projects.update'])
        </div>
    </div>
</x-layouts.app>
