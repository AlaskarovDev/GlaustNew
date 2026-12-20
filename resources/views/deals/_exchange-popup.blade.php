{{-- «Valyuta alış-satışı» without leaving the Trade: the page's own form in a popup, this Trade already chosen.
     Closes only with its buttons: a click beside it or Escape must not lose what was typed. Other buttons open it
     with the window event «exchange-popup». The form is built on the first opening (it asks for the day's rates). --}}
@php
    $start = ['direction' => 'buy', 'currency' => $deal->currency === 'AZN' ? 'USD' : $deal->currency, 'project_id' => $deal->project_id, 'deal_id' => $deal->id];
@endphp
<div x-data="{ open: false, ready: false, show() { this.ready = true; this.open = true; } }" @exchange-popup.window="show()" class="shrink-0 lg:ml-auto">
    <button type="button" class="btn btn-secondary" aria-haspopup="dialog" @click="show()"><x-icon name="transfer" class="size-4"/> {{ __('Valyuta alış-satışı') }}</button>
    <template x-teleport="body">
        <div x-cloak x-show="open" class="fixed inset-0 z-[80] overflow-y-auto bg-night/50 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="exchange-popup-title" x-trap.noscroll="open">
            <div class="min-h-full grid place-items-center p-3 sm:p-6">
                <div class="relative w-full max-w-6xl min-w-0 card !shadow-[var(--shadow-pop)]">
                    <header class="flex items-start justify-between gap-3 px-5 py-4 border-b border-line">
                        <div class="min-w-0">
                            <h2 id="exchange-popup-title" class="text-base font-semibold">{{ __('Valyuta alış-satışı') }} · <span class="font-mono">{{ $deal->code }}</span></h2>
                            <p class="text-xs text-muted">{{ __('Əvvəlcə tarix — həmin günün CBAR kursu ilə hesablanır, sonra bankın kursunu daxil edirsiniz') }}</p>
                        </div>
                        <button type="button" class="btn btn-ghost btn-icon btn-sm shrink-0" aria-label="{{ __('Bağla') }}" title="{{ __('Bağla') }}" @click="open = false"><x-icon name="x" class="size-4"/></button>
                    </header>
                    <template x-if="ready">
                        @include('bank.exchanges._form', ['popup' => true, 'e' => null, 'accounts' => $exchangeAccounts, 'val' => fn ($k, $d = null) => $start[$k] ?? $d])
                    </template>
                </div>
            </div>
        </div>
    </template>
</div>
