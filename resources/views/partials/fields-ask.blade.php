{{-- The Commercial Invoice's number / date was changed: on the other documents too? Says what changes and where. Asked by askFields() in resources/js/app.js. --}}
<div x-data="{ open: false, done: null, changes: [], any() { return this.changes.some(c => c.docs.some(d => d.on)); }, say(v) { this.open = false; this.done?.resolve(v); this.done = null; } }"
     @ask-fields.window="done = $event.detail; changes = done.changes; open = true">
    <template x-teleport="body">
        <div x-cloak x-show="open" class="fixed inset-0 z-[80] overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="fields-title" @keydown.escape.window="open && say(null)">
            <div class="fixed inset-0 bg-night/50 backdrop-blur-sm" @click="say(null)"></div>
            <div class="relative min-h-full grid place-items-center p-4 pointer-events-none">
                <div class="pointer-events-auto w-full max-w-lg min-w-0 card p-6 space-y-4 !shadow-[var(--shadow-pop)]" x-trap.noscroll="open">
                    <div class="flex items-start gap-3">
                        <span class="grid place-items-center size-10 rounded-xl bg-brand-soft text-brand shrink-0"><x-icon name="layers" class="size-5"/></span>
                        <div>
                            <h2 id="fields-title" class="text-lg font-semibold">{{ __('Bu dəyişiklik digər sənədlərdə də olsun?') }}</h2>
                            <p class="text-sm text-muted">{{ __('Commercial Invoice-də dəyişdiniz:') }}</p>
                        </div>
                    </div>
                    <template x-for="c in changes" :key="c.field">
                        <div class="rounded-xl border border-line bg-surface-2/60 p-3 space-y-2">
                            <div class="text-sm"><span class="text-muted" x-text="c.label + ':'"></span> <span class="font-mono line-through text-muted" x-text="c.from"></span> → <b class="font-mono" x-text="c.to"></b></div>
                            <template x-for="d in c.docs" :key="d.id">
                                <label class="flex items-center gap-2 text-sm cursor-pointer">
                                    <input type="checkbox" x-model="d.on"> <span class="flex-1" x-text="d.title"></span>
                                    <span class="font-mono text-xs text-muted" x-text="d.now + ' → ' + c.to"></span>
                                </label>
                            </template>
                        </div>
                    </template>
                    <p class="text-xs text-muted">{{ __('İşarəsiz sənədin öz nömrəsi və ya tarixi var — o da dəyişsin deyə işarələyin.') }}</p>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button type="button" class="btn btn-ghost" @click="say(null)">{{ __('Ləğv et') }}</button>
                        <button type="button" class="btn btn-secondary" @click="say(false)">{{ __('Xeyr, yalnız bu sənəddə') }}</button>
                        <button type="button" class="btn btn-primary" @click="say(true)" :disabled="! any()" autofocus><x-icon name="check" class="size-4"/> {{ __('Bəli, işarələnənlərdə də') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
