{{-- What changed behind one revision: $detail from RevisionDetails (null: no journal entry) --}}
@if(! $detail || (! $detail['lines'] && ! $detail['inputs'] && ! $detail['source']))
    <p class="text-xs text-muted">{{ __('Bu dəyişikliyin təfərrüatı jurnalda tapılmadı.') }}</p>
@else
    @foreach([[__('Hesablamada dəyişən rəqəmlər').($detail['invoice'] ? ' · '.__('faktura').' '.$detail['invoice'] : ''), $detail['source']], [__('Sənədin öz hesablamasında dəyişən rəqəmlər'), $detail['inputs']]] as [$title, $rows])
        @if($rows)
            <div>
                <h4 class="text-xs font-semibold mb-1.5">{{ $title }}</h4>
                <dl class="space-y-1">
                    @foreach($rows as $r)
                        <div class="flex flex-wrap items-baseline gap-x-2 text-xs"><dt class="text-muted min-w-[180px]">{{ $r['label'] }}</dt>
                            <dd class="font-mono"><span class="text-muted">{{ $r['before'] ?? '—' }}</span> → <b>{{ $r['after'] ?? '—' }}</b>@if($r['diff']) <span @class(['ml-1', 'text-success' => str_starts_with($r['diff'], '+'), 'text-danger' => ! str_starts_with($r['diff'], '+')])>({{ $r['diff'] }})</span>@endif</dd></div>
                    @endforeach
                </dl>
            </div>
        @endif
    @endforeach
    @if($detail['lines'])
        <div>
            <h4 class="text-xs font-semibold mb-1.5">{{ __('Dəyişən sətirlər') }} <span class="font-mono font-normal text-muted">{{ count($detail['lines']) }}</span></h4>
            <div class="overflow-x-auto rounded-lg border border-line bg-surface">
                <table class="w-full text-xs">
                    <thead><tr class="bg-surface-2 text-muted text-left"><th class="px-3 py-1.5 font-medium">{{ __('Sətir') }}</th><th class="px-3 py-1.5 font-medium">{{ __('Nə dəyişib') }}</th><th class="px-3 py-1.5 font-medium text-right">{{ __('Əvvəl') }}</th><th class="px-3 py-1.5 font-medium text-right">{{ __('Sonra') }}</th><th class="px-3 py-1.5 font-medium text-right">{{ __('Fərq') }}</th></tr></thead>
                    @foreach($detail['lines'] as $l)
                        <tbody class="border-t border-line">
                        @foreach($l['changes'] as $r)
                            <tr>
                                @if($loop->first)
                                    <td class="px-3 py-1.5 align-top max-w-[280px]" rowspan="{{ count($l['changes']) }}"><span class="font-mono text-muted">{{ $l['n'] }}.</span> {{ $l['description'] }}
                                        @if($l['state'] !== 'changed')<span @class(['badge !h-5 ml-1', 'badge-green' => $l['state'] === 'added', 'badge-rose' => $l['state'] === 'removed'])>{{ $l['state'] === 'added' ? __('əlavə olunub') : __('silinib') }}</span>@endif</td>
                                @endif
                                <td class="px-3 py-1 text-ink-2">{{ $r['label'] }}</td>
                                <td class="px-3 py-1 text-right font-mono text-muted">{{ $r['before'] ?? '—' }}</td>
                                <td class="px-3 py-1 text-right font-mono font-semibold">{{ $r['after'] ?? '—' }}</td>
                                <td @class(['px-3 py-1 text-right font-mono whitespace-nowrap', 'text-success' => str_starts_with((string) $r['diff'], '+'), 'text-danger' => $r['diff'] && ! str_starts_with($r['diff'], '+')])>{{ $r['diff'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
        </div>
    @endif
@endif
