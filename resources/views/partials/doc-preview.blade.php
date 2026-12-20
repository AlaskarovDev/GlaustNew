{{-- A document looked at, not edited: its PDF in a window over the page. Opened by $dispatch('open-doc', {title, url, edit, download, label}). --}}
@once
<div class="hidden" x-data="{ doc: null }" @open-doc.window="doc = $event.detail" @keydown.escape.window="doc = null">
    <template x-teleport="body">
        <div x-cloak x-show="doc" class="fixed inset-0 z-50 flex items-stretch justify-center p-2 sm:p-6" role="dialog" aria-modal="true" :aria-label="doc?.title">
            <div class="absolute inset-0 bg-night/60 backdrop-blur-[2px]" x-show="doc" x-transition.opacity @click="doc = null"></div>
            <div class="relative flex flex-col w-full max-w-5xl rounded-[var(--radius-card)] bg-canvas shadow-2xl overflow-hidden" x-show="doc" x-transition>
                <header class="flex flex-wrap items-center gap-2 px-4 h-14 border-b border-line shrink-0">
                    <x-icon name="eye" class="size-4 text-brand"/>
                    <h2 class="text-sm font-semibold truncate" x-text="doc?.title"></h2>
                    <span class="badge badge-slate !h-5 !text-[10px]">{{ __('Yalnız baxış') }}</span>
                    <div class="ml-auto flex items-center gap-1">
                        <a :href="doc?.url" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"><x-icon name="external" class="size-4"/> <span class="hidden sm:inline">{{ __('Yeni tabda') }}</span></a>
                        <a :href="doc?.download" class="btn btn-ghost btn-sm"><x-icon name="download" class="size-4"/> <span x-text="doc?.label || 'PDF'">PDF</span></a>
                        <a x-show="doc?.edit" :href="doc?.edit" class="btn btn-secondary btn-sm"><x-icon name="pencil" class="size-3.5"/> <span class="hidden sm:inline">{{ __('Redaktə et') }}</span></a>
                        <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="doc = null" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-5"/></button>
                    </div>
                </header>
                <div class="relative flex-1 bg-surface-2">
                    <div class="absolute inset-0 grid place-items-center text-sm text-muted">{{ __('Yüklənir…') }}</div>
                    <template x-if="doc"><iframe :src="doc.url" class="relative w-full h-full bg-white" :title="doc.title"></iframe></template>
                </div>
            </div>
        </div>
    </template>
</div>
@endonce
