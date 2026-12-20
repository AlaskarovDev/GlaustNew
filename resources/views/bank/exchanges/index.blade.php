<x-layouts.app :title="__('Valyuta alış-satışı')" wide>
    @php
        $diffAzn = (float) $totals->diff_azn;
        $e = $editing;   // a conversion being corrected: the form below is filled with it
        $val = fn ($k, $d = null) => old($k, $e ? ($e->{$k} instanceof \DateTimeInterface ? $e->{$k}->format('Y-m-d') : $e->{$k}) : $d);
    @endphp
    <x-page-header :title="__('Valyuta alış-satışı')" icon="transfer" :subtitle="__('Bank hesablarımız arasında valyuta alışı və satışı — CBAR kursu və bankın kursu yan-yana saxlanılır')"/>
    @include('bank._tabs')

    <div class="grid sm:grid-cols-3 gap-4 mb-6 stagger">
        <div class="card p-4" style="--i:0"><div class="text-xs text-muted">{{ __('Əməliyyat') }}</div><div class="text-xl font-semibold font-mono">{{ $totals->n }}</div></div>
        <div class="card p-4" style="--i:1"><div class="text-xs text-muted">{{ __('Bank ilə CBAR fərqi (cəmi, AZN)') }}</div>
            <div @class(['text-xl font-semibold font-mono', 'text-danger' => $diffAzn > 0, 'text-success' => $diffAzn < 0])>{{ $diffAzn > 0 ? '−' : ($diffAzn < 0 ? '+' : '') }}{{ money(abs($diffAzn)) }}</div>
            <div class="text-[11px] text-muted">{{ $diffAzn > 0 ? __('CBAR-a görə itki') : ($diffAzn < 0 ? __('CBAR-a görə qazanc') : __('fərq yoxdur')) }}</div></div>
        <div class="card p-4" style="--i:2"><div class="text-xs text-muted">{{ __('Hesablanma qaydası') }}</div><div class="text-[12px] text-ink-2 mt-1 leading-relaxed">{{ __('Alışda: bankın tələb etdiyi − CBAR ilə lazım olan · Satışda: CBAR ilə gələcək − bankın verdiyi') }}</div></div>
    </div>

    @can($e ? 'bank.update' : 'bank.create')
        @if($e)
            <div class="card p-4 mb-3 border-brand/40 bg-brand-soft/40 text-sm flex flex-wrap items-center justify-between gap-3">
                <span><x-icon name="pencil" class="size-4 inline text-brand"/> {{ __('Əməliyyatı redaktə edirsiniz') }}: {{ azdate($e->exchange_date) }} · {{ money($e->amount, $e->currency) }} — {{ __('saxlananda köhnə bank hərəkətləri silinib yeniləri yazılacaq.') }}</span>
                <a href="{{ route('bank.exchanges.index') }}" class="btn btn-ghost btn-sm">{{ __('Ləğv et') }}</a>
            </div>
        @endif
        @include('bank.exchanges._form')
    @endcan

    @if($orphans && auth()->user()->can('bank.delete'))
        <div class="card border-saffron/40 bg-saffron-soft/50 p-4 mb-6 flex flex-wrap items-center gap-3" role="alert">
            <x-icon name="alert" class="size-5 text-saffron shrink-0"/>
            <div class="min-w-0 flex-1 text-sm">
                <div class="font-semibold">{{ __('Silinmiş sifarişlərdən qalan :v1 valyuta əməliyyatı', ['v1' => $orphans]) }}</div>
                <div class="text-muted">{{ __('Bunlar ATF importu ilə yaradılıb, sifarişləri isə silinib. Silsəniz, bank hesablarındakı hər iki hərəkət də silinəcək.') }}</div>
            </div>
            <x-delete-form :action="route('bank.exchanges.orphans')" :label="__('Hamısını sil')" button="btn btn-danger btn-sm"
                           :message="__(':v1 valyuta əməliyyatı və bank hərəkətləri silinəcək.', ['v1' => $orphans])"/>
        </div>
    @endif

    <section class="card overflow-hidden">
        <header class="px-5 py-4 border-b border-line"><h2 class="text-base font-semibold">{{ __('Əməliyyatlar') }}</h2><p class="text-xs text-muted">{{ __('Hər əməliyyat üzrə CBAR və bank kursları, məbləğlər və fərq saxlanılır') }}</p></header>
        @if($list->isEmpty())
            <x-empty icon="transfer" :title="__('Hələ əməliyyat yoxdur')" :text="__('Yuxarıdakı formadan valyuta alışı və ya satışı edin.')"/>
        @else
            <div class="overflow-x-auto">
                <table class="table-g table-stack text-[13px]">
                    <thead><tr><th>{{ __('Tarix') }}</th><th>{{ __('Əməliyyat') }}</th><th class="!text-right">{{ __('Məbləğ') }}</th><th class="!text-right">{{ __('CBAR kursu') }}</th><th class="!text-right">{{ __('Bank kursu') }}</th><th class="!text-right">{{ __('CBAR ilə') }}</th><th class="!text-right">{{ __('Bank ilə') }}</th><th class="!text-right">{{ __('Fərq') }}</th><th>{{ __('Hesablar') }}</th><th class="w-12"></th></tr></thead>
                    <tbody>
                    @foreach($list as $x)
                        <tr>
                            <td data-label="{{ __('Tarix') }}" class="font-mono text-xs">{{ azdate($x->exchange_date) }}@if($x->reference)<div class="text-faint">{{ $x->reference }}</div>@endif</td>
                            <td data-label="{{ __('Əməliyyat') }}"><span class="badge {{ $x->direction === 'buy' ? 'badge-teal' : 'badge-amber' }}">{{ __(\App\Models\CurrencyExchange::DIRECTIONS[$x->direction]) }}</span>
                                @if($x->deal)<div class="text-[11px] mt-1"><a href="{{ route('deals.show', $x->deal) }}" class="text-brand-ink hover:underline">Sifariş {{ $x->deal->code }}</a></div>
                                @elseif($x->project)<div class="text-[11px] mt-1"><a href="{{ route('projects.show', $x->project) }}" class="text-brand-ink hover:underline">{{ $x->project->name }}</a></div>@endif</td>
                            <td data-label="{{ __('Məbləğ') }}" class="num font-medium">{{ money($x->amount, $x->currency) }}</td>
                            <td data-label="{{ __('CBAR kursu') }}" class="num text-xs">{{ rate_fmt($x->cbar_cross) }}<div class="text-faint">{{ $x->currency }}/{{ $x->counter_currency }}</div></td>
                            <td data-label="{{ __('Bank kursu') }}" class="num text-xs font-medium">{{ rate_fmt($x->bank_rate) }}</td>
                            <td data-label="{{ __('CBAR ilə') }}" class="num">{{ money($x->counter_amount_cbar, $x->counter_currency) }}</td>
                            <td data-label="{{ __('Bank ilə') }}" class="num font-medium">{{ money($x->counter_amount, $x->counter_currency) }}</td>
                            <td data-label="{{ __('Fərq') }}" @class(['num', 'text-danger' => $x->difference > 0, 'text-success' => $x->difference < 0])>{{ $x->difference > 0 ? '−' : ($x->difference < 0 ? '+' : '') }}{{ money(abs($x->difference), $x->counter_currency) }}
                                @if($x->counter_currency !== 'AZN')<div class="text-[11px] text-faint">{{ money(abs($x->difference_azn)) }}</div>@endif</td>
                            <td data-label="{{ __('Hesablar') }}" class="text-xs">{{ $x->fromAccount?->name }} → {{ $x->toAccount?->name }}</td>
                            <td class="text-right whitespace-nowrap">
                                @can('bank.update')<a href="{{ route('bank.exchanges.edit', $x) }}" class="btn btn-ghost btn-icon btn-sm inline-flex" aria-label="{{ __('Redaktə et') }}" title="{{ __('Redaktə et') }}"><x-icon name="pencil" class="size-4"/></a>@endcan
                                @can('bank.delete')
                                    <form method="POST" class="inline" action="{{ route('bank.exchanges.destroy', $x) }}" data-confirm="{{ __('Əməliyyat ləğv edilsin? Hər iki bank hərəkəti silinəcək.') }}" data-confirm-action="{{ __('Ləğv et') }}">
                                        @csrf @method('DELETE')<button class="btn btn-ghost btn-icon btn-sm text-danger" aria-label="{{ __('Ləğv et') }}"><x-icon name="trash" class="size-4"/></button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $list->links() }}
        @endif
    </section>
</x-layouts.app>
