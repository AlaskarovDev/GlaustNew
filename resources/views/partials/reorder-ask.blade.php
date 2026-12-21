{{-- The goods were dragged: only on this document, or on the others too? Asked by askOrder() in resources/js/app.js (`done` is an object: Alpine would call a bare function). --}}
<div x-data="{ open: false, done: null, say(v) { this.open = false; this.done?.resolve(v); this.done = null; } }" @ask-order.window="done = $event.detail; open = true">
    <template x-teleport="body">
        <div x-cloak x-show="open" class="fixed inset-0 z-[80] overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="reorder-title" @keydown.escape.window="open && say(null)">
            <div class="fixed inset-0 bg-night/50 backdrop-blur-sm" @click="say(null)"></div>
            <div class="relative min-h-full grid place-items-center p-4 pointer-events-none">
                <div class="pointer-events-auto w-full max-w-md min-w-0 card p-6 space-y-4 !shadow-[var(--shadow-pop)]" x-trap.noscroll="open">
                    <div class="flex items-start gap-3">
                        <span class="grid place-items-center size-10 rounded-xl bg-brand-soft text-brand shrink-0"><x-icon name="layers" class="size-5"/></span>
                        <div>
                            <h2 id="reorder-title" class="text-lg font-semibold">{{ __('Digər sənədlərdə də bu sıralama olsun?') }}</h2>
                            <p class="text-sm text-muted">{{ __('«Bəli» — bu fakturanın bütün sənədlərində (satıcının fakturası, proforma, spesifikasiya, Commercial Invoice, Packing List) mallar eyni sıraya düzülür. «Xeyr» — sıra yalnız bu sənəddə dəyişir. Rəqəmlər dəyişmir.') }}</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button type="button" class="btn btn-ghost" @click="say(null)">{{ __('Ləğv et') }}</button>
                        <button type="button" class="btn btn-secondary" @click="say(false)">{{ __('Xeyr, yalnız bu sənəddə') }}</button>
                        <button type="button" class="btn btn-primary" @click="say(true)" autofocus><x-icon name="check" class="size-4"/> {{ __('Bəli, hamısında') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
