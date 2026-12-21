{{-- A new order of a project that already had one: asks whether to fill the form from it; «Bəli» opens the form filled (?from=).
     $earlier: the orders to choose from, the latest first; $project --}}
@php
    $rows = $earlier->map(fn ($d) => [
        'id' => $d->id, 'label' => $d->code.' · '.$d->title.' · '.azdate($d->deal_date), 'url' => route('deals.create', [$project, 'from' => $d->id]),
        'rows' => array_values(array_filter([
            [__('Alıcı'), $d->counterparty?->name], [__('Satış müqaviləsi'), $d->saleContract?->number],
            [__('Satıcı'), $d->supplier?->name], [__('Alış müqaviləsi'), $d->purchaseContract?->number],
            [__('Alış valyutası'), $d->currency], [__('Satış valyutası'), $d->saleCurrency()], [__('Məsul şəxs'), $d->responsible?->name],
        ], fn ($r) => filled($r[1]))),
    ])->values();
@endphp
<div x-data="{ open: true, busy: false, list: {{ \Illuminate\Support\Js::from($rows) }}, pick: '{{ $rows[0]['id'] }}', get deal() { return this.list.find(d => String(d.id) === String(this.pick)) } }">
    <template x-teleport="body">
        <div x-cloak x-show="open" class="fixed inset-0 z-[80] overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="fill-from-title" @keydown.escape.window="open = false">
            <div class="fixed inset-0 bg-night/50 backdrop-blur-sm" @click="open = false"></div>
            <div class="relative min-h-full grid place-items-center p-4 pointer-events-none">
                <div class="pointer-events-auto w-full max-w-lg min-w-0 card p-6 space-y-4 !shadow-[var(--shadow-pop)]" x-trap.noscroll="open">
                    <div class="flex items-start gap-3">
                        <span class="grid place-items-center size-10 rounded-xl bg-brand-soft text-brand shrink-0"><x-icon name="folder" class="size-5"/></span>
                        <div>
                            <h2 id="fill-from-title" class="text-lg font-semibold">{{ __('Köhnə sifarişdən doldurulsun?') }}</h2>
                            <p class="text-sm text-muted">{{ __('Bu məlumatlar yeni sifarişdə də eynidirsə, «Bəli» vurun — forma avtomatik dolacaq.') }}</p>
                        </div>
                    </div>
                    @if($rows->count() > 1)
                        <label class="block">
                            <span class="field-label">{{ __('Hansı sifarişdən') }}</span>
                            <select class="input" x-model="pick">
                                @foreach($rows as $r)<option value="{{ $r['id'] }}">{{ $r['label'] }}</option>@endforeach
                            </select>
                        </label>
                    @else
                        <div class="text-sm font-medium">{{ $rows[0]['label'] }}</div>
                    @endif
                    <dl class="rounded-xl border border-line bg-surface-2/60 p-3 text-sm space-y-1.5">
                        <template x-for="r in deal.rows" :key="r[0]">
                            <div class="flex justify-between gap-4"><dt class="text-muted shrink-0" x-text="r[0]"></dt><dd class="font-medium text-right min-w-0 break-words" x-text="r[1]"></dd></div>
                        </template>
                    </dl>
                    <p class="text-xs text-muted">{{ __('Kod, ad və tarix yeni olacaq. Yaratmazdan əvvəl hər sahəni dəyişə bilərsiniz.') }}</p>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="open = false">{{ __('Xeyr') }}</button>
                        <a :href="deal.url" href="{{ $rows[0]['url'] }}" class="btn btn-primary" :class="busy && 'opacity-60 pointer-events-none'" @click="busy = true" autofocus><x-icon name="check" class="size-4"/> {{ __('Bəli, doldur') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
