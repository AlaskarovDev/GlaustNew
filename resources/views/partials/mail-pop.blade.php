{{-- New letters, read by the AI: cards that slide in at the top-right while the user is in the system. --}}
@php
    $mailPopCfg = ['url' => route('mail.popups'), 'dismiss' => url('mail'), 'all' => route('mail.dismiss-all'), 'index' => route('mail.index')];
@endphp
<div x-data="mailPop(@js($mailPopCfg))" class="no-print fixed top-[4.5rem] right-3 sm:right-5 z-[78] w-[calc(100vw-1.5rem)] sm:w-[400px] flex flex-col gap-3 pointer-events-none" aria-live="polite">
    <template x-for="m in shown" :key="m.id">
        <article class="mail-pop pointer-events-auto card !shadow-[var(--shadow-pop)] overflow-hidden" :class="m.urgent ? 'ring-2 ring-danger/50' : ''" role="status">
            <header class="flex items-center gap-2 px-4 pt-3">
                <span class="mail-pop-icon grid place-items-center size-8 rounded-xl bg-brand text-white shrink-0"><x-icon name="mail" class="size-4"/></span>
                <div class="min-w-0 flex-1 leading-tight">
                    <div class="text-[11px] font-semibold uppercase tracking-wide text-brand-ink flex items-center gap-1.5">
                        <span>{{ __('Yeni məktub') }}</span><span x-show="m.urgent" class="badge badge-rose !h-4 !text-[10px]">{{ __('Təcili') }}</span>
                        <span x-show="m.category" class="text-muted font-normal normal-case" x-text="'· ' + m.category"></span>
                    </div>
                    <div class="text-[11px] text-muted" x-text="m.at"></div>
                </div>
                <button type="button" class="grid place-items-center size-7 rounded-md text-faint hover:text-ink hover:bg-surface-2" @click="close(m)" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-4"/></button>
            </header>
            <div class="px-4 pt-2 pb-3 space-y-2">
                <div class="min-w-0">
                    <div class="text-sm font-semibold truncate" x-text="m.from"></div>
                    <div class="text-sm truncate text-ink-2" x-text="m.subject"></div>
                    <div x-show="m.sender" class="text-[11px] text-muted truncate" x-text="m.sender"></div>
                </div>
                <p class="text-[13px] leading-snug text-ink-2 line-clamp-4" x-text="m.summary"></p>
                <template x-if="m.deal">
                    <a :href="m.deal.url" class="block rounded-lg border border-line bg-surface-2/60 px-3 py-2 hover:border-brand transition-colors">
                        <div class="flex items-center gap-1.5 text-xs">
                            <x-icon name="kanban" class="size-3.5 text-brand shrink-0"/>
                            <b class="truncate" x-text="m.deal.code + ' · ' + m.deal.title"></b>
                        </div>
                        <div class="mt-0.5 text-[11px] text-muted" x-show="m.deal.stage" x-text="m.deal.stage + (m.deal.assignee ? ' · ' + m.deal.assignee : '')"></div>
                        <p x-show="m.status" class="mt-1 text-xs text-ink-2 line-clamp-3" x-text="m.status"></p>
                    </a>
                </template>
                <div x-show="m.action" class="rounded-lg bg-saffron/10 px-3 py-1.5 text-xs flex gap-1.5"><x-icon name="zap" class="size-3.5 text-saffron shrink-0 mt-px"/><span x-text="m.action"></span></div>
                <div class="flex items-center gap-2 pt-0.5">
                    <a :href="m.url" class="btn btn-primary btn-sm">{{ __('Məktubu aç') }}</a>
                    <a x-show="m.deal" :href="m.deal ? m.deal.url : '#'" class="btn btn-ghost btn-sm">{{ __('Layihəyə keç') }}</a>
                    <span x-show="m.files" class="ml-auto text-[11px] text-muted inline-flex items-center gap-1"><x-icon name="paperclip" class="size-3"/><span x-text="m.files"></span></span>
                </div>
            </div>
        </article>
    </template>
    <div x-show="items.length > shown.length" class="pointer-events-auto self-end flex items-center gap-2 text-xs">
        <a :href="cfg.index" class="rounded-full bg-surface shadow-[var(--shadow-pop)] px-3 py-1.5 font-medium hover:text-brand" x-text="'+' + (items.length - shown.length) + ' ' + @js(__('məktub daha'))"></a>
        <button type="button" class="rounded-full bg-surface shadow-[var(--shadow-pop)] px-3 py-1.5 text-muted hover:text-ink" @click="closeAll()">{{ __('Hamısını bağla') }}</button>
    </div>
</div>
