<x-layouts.app :title="__('Üzləşmə aktları')">
    <x-page-header :title="__('Üzləşmə aktları')" icon="scale" :subtitle="__('Hər müştəri və layihə üzrə: göndərilən fakturalar, ödənişlər və kimin kimə borclu qaldığı')"/>
    <div class="flex flex-wrap gap-2 mb-4">
        @foreach(['' => __('Hamısı'), 'owes_us' => __('Müştəri borcludur'), 'we_owe' => __('Biz borcluyuq'), 'settled' => __('Bağlanıb')] as $k => $l)
            <a href="{{ route('reconciliation.index', array_filter(['state' => $k])) }}" @class(['btn btn-sm', 'btn-primary' => (string) $state === (string) $k, 'btn-secondary' => (string) $state !== (string) $k])>{{ $l }}</a>
        @endforeach
    </div>
    <section class="card overflow-hidden">
        @if($rows->isEmpty())
            <x-empty icon="scale" :title="__('Üzləşmə aktı yoxdur')" :text="__('Müştəriyə faktura (Commercial Invoice və ya fakturasız məbləğ) yazılanda burada görünür.')"/>
        @else
            <div class="overflow-x-auto"><table class="table-g table-stack text-[13px]">
                <thead><tr><th>{{ __('Müştəri') }}</th><th>{{ __('Layihə') }}</th><th class="!text-right">{{ __('Fakturalar') }}</th><th class="!text-right">{{ __('Ödənilib') }}</th><th class="!text-right">{{ __('Qalıq') }}</th><th></th></tr></thead>
                <tbody>
                @foreach($rows as $r)
                    @php $p = $r['project_id'] ? $projects[$r['project_id']] ?? null : null; @endphp
                    <tr>
                        <td data-label="{{ __('Müştəri') }}" class="font-medium text-ink">{{ $r['counterparty']->name }}</td>
                        <td data-label="{{ __('Layihə') }}" class="text-xs">{{ $p ? $p->code.' · '.$p->name : __('Layihəsiz') }}</td>
                        <td data-label="{{ __('Fakturalar') }}" class="num whitespace-nowrap">@foreach($r['totals'] as $cur => $t)<div>{{ money($t['invoiced'], $cur) }}</div>@endforeach</td>
                        <td data-label="{{ __('Ödənilib') }}" class="num whitespace-nowrap">@foreach($r['totals'] as $cur => $t)<div>{{ money($t['paid'], $cur) }}</div>@endforeach</td>
                        <td data-label="{{ __('Qalıq') }}" class="num whitespace-nowrap">@foreach($r['totals'] as $cur => $t)
                            <div @class(['font-semibold', 'text-saffron' => $t['balance'] > 0.005, 'text-brand-ink' => $t['balance'] < -0.005, 'text-success' => abs($t['balance']) < 0.005])>
                                {{ abs($t['balance']) < 0.005 ? __('bağlanıb') : money(abs($t['balance']), $cur) }}<span class="text-[10px] font-normal text-muted">@if($t['balance'] > 0.005) · {{ __('müştəri borcludur') }}@elseif($t['balance'] < -0.005) · {{ __('biz borcluyuq') }}@endif</span></div>
                        @endforeach</td>
                        <td class="text-right"><a href="{{ route('reconciliation.show', array_filter([$r['counterparty'], 'project_id' => $r['project_id']])) }}" class="btn btn-secondary btn-sm">{{ __('Akt') }}</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
</x-layouts.app>
