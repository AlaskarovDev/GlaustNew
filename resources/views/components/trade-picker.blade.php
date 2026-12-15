{{-- A report filter's Trades: none (every Trade), one or several — sent as deal_id[]. $items: [{id, p (project id), label}].
     Inside a component with a `project` field the list keeps to that project's Trades. --}}
@props(['items' => [], 'selected' => [], 'name' => 'deal_id'])
<div class="relative" x-data="{
        open: false, q: '', sel: @js(array_values(array_map('strval', (array) $selected))), items: @js(array_values(collect($items)->all())),
        proj() { const p = this.$data.project; return p === undefined || p === null ? '' : String(p); },
        shown() { const p = this.proj(), q = this.q.trim().toLowerCase();
            return this.items.filter(x => (!p || String(x.p) === p) && (!q || x.label.toLowerCase().includes(q))); },
        has(id) { return this.sel.includes(String(id)); },
        toggle(id) { id = String(id); this.sel = this.has(id) ? this.sel.filter(x => x !== id) : [...this.sel, id]; },
        text() {
            if (!this.sel.length) return {{ \Illuminate\Support\Js::from(__('Bütün sifarişlər')) }};
            if (this.sel.length === 1) { const x = this.items.find(i => String(i.id) === this.sel[0]); return x ? x.label : this.sel[0]; }
            return this.sel.length + ' ' + {{ \Illuminate\Support\Js::from(__('Sifariş seçilib')) }};
        },
     }" @click.outside="open = false" @keydown.escape.stop="open = false">
    <template x-for="id in sel" :key="id"><input type="hidden" name="{{ $name }}[]" :value="id"></template>
    <button type="button" class="input w-full text-left flex items-center justify-between gap-2" @click="open = !open; if (open) $nextTick(() => $refs.q.focus())" :aria-expanded="open" aria-haspopup="listbox">
        <span class="truncate" :class="!sel.length && 'text-muted'" x-text="text()"></span>
        <span class="flex items-center gap-1 shrink-0">
            <span x-show="sel.length > 1" class="badge badge-teal" x-text="sel.length"></span>
            <x-icon name="chevron-down" class="size-4 text-muted"/>
        </span>
    </button>
    <div x-show="open" x-cloak x-transition.opacity.duration.100ms class="absolute z-40 mt-1 left-0 w-[min(460px,92vw)] card shadow-xl p-2" role="listbox" aria-multiselectable="true">
        <input x-ref="q" x-model="q" class="input mb-2" placeholder="{{ __('Sifariş axtar…') }}" aria-label="{{ __('Sifariş axtar') }}" @keydown.enter.prevent>
        <div class="flex items-center justify-between gap-2 px-1 pb-1.5 text-xs">
            <button type="button" class="text-brand-ink hover:underline" @click="sel = [...new Set([...sel, ...shown().map(x => String(x.id))])]">{{ __('Görünənləri seç') }}</button>
            <span class="text-muted" x-text="sel.length ? sel.length + ' {{ __('seçilib') }}' : ''"></span>
            <button type="button" class="text-danger hover:underline" x-show="sel.length" @click="sel = []">{{ __('Təmizlə') }}</button>
        </div>
        <div class="max-h-72 overflow-auto -mx-1">
            <template x-for="x in shown()" :key="x.id">
                <label class="flex items-start gap-2.5 px-3 py-1.5 rounded-md hover:bg-surface-2 cursor-pointer text-[13px]">
                    <input type="checkbox" class="mt-0.5 accent-[var(--g-brand)]" :checked="has(x.id)" @change="toggle(x.id)">
                    <span x-text="x.label"></span>
                </label>
            </template>
            <p x-show="!shown().length" class="px-3 py-3 text-sm text-muted">{{ __('Sifariş tapılmadı.') }}</p>
        </div>
        <div class="flex justify-end pt-2 mt-1 border-t border-line"><button type="button" class="btn btn-secondary btn-sm" @click="open = false">{{ __('Hazır') }}</button></div>
    </div>
</div>
