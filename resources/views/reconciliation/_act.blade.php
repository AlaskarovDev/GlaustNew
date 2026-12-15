{{-- The act itself: the summary per currency, the invoices (first billed, each change and why, paid, left), the payments and what each settled, the statement. --}}
@php
    $status = ['paid' => [__('Tam ödənilib'), 'green'], 'partial' => [__('Natamam ödənilib'), 'amber'], 'unpaid' => [__('Ödənilməyib'), 'rose']];
    $signed = fn ($v) => ($v > 0 ? '+' : ($v < 0 ? '−' : '')).num(abs($v));
@endphp

{{-- the outcome --}}
<div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4 mb-6">
    @forelse($act['totals'] as $cur => $t)
        <div @class(['card p-5 break-inside-avoid', 'border-saffron/50' => $t['balance'] > 0.005, 'border-brand/50' => $t['balance'] < -0.005, 'border-success/50' => abs($t['balance']) < 0.005])>
            <div class="text-xs text-muted uppercase tracking-wider">{{ $cur }}</div>
            <dl class="mt-2 space-y-1 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Fakturalar (ilkin)') }}</dt><dd class="font-mono">{{ num($t['initial']) }}</dd></div>
                @if(abs($t['changes']) >= 0.005)<div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Dəyişmələr') }}</dt><dd @class(['font-mono', 'text-success' => $t['changes'] > 0, 'text-danger' => $t['changes'] < 0])>{{ $signed($t['changes']) }}</dd></div>@endif
                <div class="flex justify-between gap-3 font-medium"><dt>{{ __('Fakturalar (yekun)') }}</dt><dd class="font-mono">{{ num($t['invoiced']) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Ödənilib') }}</dt><dd class="font-mono">−{{ num($t['paid']) }}</dd></div>
                @if($t['refunded'] >= 0.005)<div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Geri ödənilib') }}</dt><dd class="font-mono">+{{ num($t['refunded']) }}</dd></div>@endif
            </dl>
            <div class="mt-3 pt-3 border-t border-line">
                @if($t['balance'] > 0.005)
                    <div class="text-xs text-muted">{{ __('Müştəri bizə borcludur') }}</div><div class="text-2xl font-semibold font-mono text-saffron">{{ money($t['balance'], $cur) }}</div>
                @elseif($t['balance'] < -0.005)
                    <div class="text-xs text-muted">{{ __('Biz müştəriyə borcluyuq (artıq ödəniş / avans)') }}</div><div class="text-2xl font-semibold font-mono text-brand-ink">{{ money(-$t['balance'], $cur) }}</div>
                @else
                    <div class="text-xs text-muted">{{ __('Hesablaşma bağlanıb') }}</div><div class="text-2xl font-semibold font-mono text-success">0,00 {{ $cur }}</div>
                @endif
            </div>
        </div>
    @empty
        <div class="card p-5 text-sm text-muted sm:col-span-2 xl:col-span-3">{{ __('Bu müştəri ilə faktura və ya ödəniş yoxdur.') }}</div>
    @endforelse
</div>

{{-- the invoices --}}
@if($act['invoices'])
<section class="card overflow-hidden mb-6 break-inside-avoid">
    <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('Müştəriyə göndərilən fakturalar və onların ödənilməsi') }}</h2></header>
    <div class="overflow-x-auto"><table class="table-g text-[13px]">
        <thead><tr><th>{{ __('Faktura') }}</th><th>{{ __('Tarix') }}</th><th class="!text-right">{{ __('İlkin məbləğ') }}</th><th>{{ __('Dəyişmələr və səbəbi') }}</th><th class="!text-right">{{ __('Yekun') }}</th><th class="!text-right">{{ __('Ödənilib') }}</th><th class="!text-right">{{ __('Qalıq') }}</th><th>{{ __('Vəziyyət') }}</th></tr></thead>
        <tbody>
        @foreach($act['invoices'] as $i)
            <tr>
                <td><a href="{{ $i['url'] }}" class="font-medium text-ink hover:text-brand-ink">{{ $i['kind'] }} № {{ $i['number'] }}</a>@if($i['deal'])<div class="text-[11px] text-muted">Sifariş {{ $i['deal']->code }}</div>@endif</td>
                <td class="font-mono text-xs whitespace-nowrap">{{ azdate($i['date']) }}</td>
                <td class="num whitespace-nowrap">{{ money($i['initial'], $i['cur']) }}</td>
                <td class="text-xs min-w-[220px]">
                    @forelse($i['changes'] as $c)
                        <div class="py-0.5"><span class="font-mono text-muted">{{ azdate($c['date']) }}</span>
                            <span @class(['font-mono font-semibold', 'text-success' => $c['diff'] > 0, 'text-danger' => $c['diff'] < 0])>{{ $signed($c['diff']) }}</span>
                            <span class="text-ink-2">— {{ $c['reason'] }}</span></div>
                    @empty<span class="text-faint">—</span>@endforelse
                </td>
                <td class="num font-semibold whitespace-nowrap">{{ money($i['final'], $i['cur']) }}</td>
                <td class="num whitespace-nowrap">{{ money($i['paid'], $i['cur']) }}</td>
                <td @class(['num font-semibold whitespace-nowrap', 'text-saffron' => $i['left'] > 0.005])>{{ money($i['left'], $i['cur']) }}</td>
                <td>@php [$sl, $st] = $status[$i['status']]; @endphp<span class="badge badge-{{ $st }}">{{ $sl }}</span>
                    @if($i['status'] === 'partial')<div class="text-[10px] text-muted mt-0.5">{{ round($i['paid'] / max($i['final'], 0.01) * 100) }}%</div>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</section>
@endif

{{-- the payments --}}
@if($act['payments'])
<section class="card overflow-hidden mb-6 break-inside-avoid">
    <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('Müştərinin ödənişləri') }}</h2>
        <p class="text-[11px] text-muted">{{ __('Hər ödəniş əvvəl öz sifarişinin fakturasını, sonra ən köhnə açıq fakturanı bağlayır; artığı avans sayılır.') }}</p></header>
    <div class="overflow-x-auto"><table class="table-g text-[13px]">
        <thead><tr><th>{{ __('Tarix') }}</th><th>{{ __('Təyinat') }}</th><th class="!text-right">{{ __('Məbləğ') }}</th><th>{{ __('Hansı fakturanı bağladı') }}</th></tr></thead>
        <tbody>
        @foreach($act['payments'] as $p)
            <tr>
                <td class="font-mono text-xs whitespace-nowrap">{{ azdate($p['date']) }}</td>
                <td class="text-xs">@if($p['url'])<a href="{{ $p['url'] }}" class="hover:text-brand-ink">@endif{{ $p['in'] ? __('Daxilolma') : __('Geri ödəniş') }}@if($p['deal']) · sifariş {{ $p['deal']->code }}@endif @if($p['purpose'])<span class="text-muted">· {{ \Illuminate\Support\Str::limit($p['purpose'], 90) }}</span>@endif @if($p['url'])</a>@endif</td>
                <td @class(['num font-semibold whitespace-nowrap', 'text-danger' => ! $p['in']])>{{ $p['in'] ? '' : '−' }}{{ money($p['amount'], $p['cur']) }}</td>
                <td class="text-xs">
                    @foreach($p['covers'] as $c)
                        <div>{{ $c['number'] ? '№ '.$c['number'] : __('avans (artıq ödəniş)') }}: <span class="font-mono">{{ num($c['amount']) }}</span></div>
                    @endforeach
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</section>
@endif

{{-- the statement --}}
<section class="card overflow-hidden mb-6">
    <header class="px-5 py-3 border-b border-line"><h2 class="text-sm font-semibold">{{ __('Hesab hərəkəti (debet — müştərinin borcu artır, kredit — ödəniş)') }}</h2></header>
    <div class="overflow-x-auto"><table class="table-g text-[13px]">
        <thead><tr><th>{{ __('Tarix') }}</th><th>{{ __('Sənəd') }}</th><th>{{ __('Təsvir') }}</th><th class="!text-right">{{ __('Debet') }}</th><th class="!text-right">{{ __('Kredit') }}</th><th class="!text-right">{{ __('Qalıq') }}</th></tr></thead>
        <tbody>
        @foreach($act['opening'] as $cur => $v)
            <tr class="bg-surface-2/60"><td class="font-mono text-xs">{{ $act['from'] ? azdate($act['from']) : '' }}</td><td colspan="4" class="text-xs font-medium">{{ __('Dövrün əvvəlinə qalıq') }} ({{ $cur }})</td><td class="num font-semibold">{{ money($v, $cur) }}</td></tr>
        @endforeach
        @forelse($act['entries'] as $e)
            <tr>
                <td class="font-mono text-xs whitespace-nowrap">{{ azdate($e['date']) }}</td>
                <td class="text-xs">@if($e['url'])<a href="{{ $e['url'] }}" class="hover:text-brand-ink">{{ $e['doc'] }}</a>@else{{ $e['doc'] }}@endif</td>
                <td class="text-xs text-muted max-w-[320px]">{{ \Illuminate\Support\Str::limit($e['text'], 120) }}</td>
                <td class="num">{{ $e['debit'] ? money($e['debit'], $e['cur']) : '' }}</td>
                <td class="num">{{ $e['credit'] ? money($e['credit'], $e['cur']) : '' }}</td>
                <td @class(['num font-semibold', 'text-saffron' => $e['balance'] > 0.005, 'text-brand-ink' => $e['balance'] < -0.005])>{{ money($e['balance'], $e['cur']) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-sm text-muted py-6">{{ __('Dövrdə hərəkət yoxdur.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
