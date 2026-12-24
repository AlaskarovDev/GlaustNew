{{-- «E-poçtla göndər»: opened by $dispatch('mail-doc', DocumentMailer::payload(...)). The letter is written in the window
     (AZ / RU / EN), the document's PDF goes attached, from the user's own mailbox — none connected: it asks for one first. --}}
@php
    $mailAccount = \App\Models\MailAccount::mine();
    $again = session('mail_doc') ? \App\Models\SalesDocument::find(session('mail_doc')) : null;   // the server refused: the letter as it was
    $againData = $again ? \App\Support\Mail\DocumentMailer::payload($again, auth()->user()) + ['old' => ['to' => (string) old('to'), 'cc' => (string) old('cc'), 'subject' => (string) old('subject'), 'body' => (string) old('body')]] : null;
@endphp
<div x-data="{
        open: false, d: null, lang: 'en', to: '', cc: '', subject: '', body: '', busy: false,
        show(x) { this.d = x; this.to = x.to; this.cc = ''; this.pick(x.lang); if (x.old) { Object.assign(this, x.old); } this.busy = false; this.open = true; },
        pick(l) { this.lang = l; this.subject = this.d.drafts[l].subject; this.body = this.d.drafts[l].body; },
        has(e) { return this.to.toLowerCase().split(/[,;\s]+/).includes(e); },
        add(e) { if (! this.has(e)) this.to = (this.to.trim() ? this.to.trim().replace(/[,;]$/, '') + ', ' : '') + e; },
     }" @mail-doc.window="show($event.detail)" @if($againData) x-init="$nextTick(() => show({{ \Illuminate\Support\Js::from($againData) }}))" @endif>
    <div x-cloak x-show="open" class="fixed inset-0 z-[80] grid place-items-center p-4" role="dialog" aria-modal="true" aria-labelledby="mail-doc-title" @keydown.escape.window="open = false">
        <div class="absolute inset-0 bg-night/50 backdrop-blur-sm" @click="open = false"></div>
        <div x-show="open" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
             class="relative w-full max-w-2xl max-h-[92vh] card !shadow-[var(--shadow-pop)] flex flex-col" x-trap.noscroll="open" data-testid="mail-doc">
            <header class="flex items-start justify-between gap-4 px-6 py-4 border-b border-line">
                <div class="min-w-0">
                    <h2 id="mail-doc-title" class="text-lg font-semibold flex items-center gap-2"><x-icon name="mail" class="size-5 text-brand"/> {{ __('E-poçtla göndər') }}</h2>
                    <p class="text-xs text-muted truncate" x-text="d?.title"></p>
                </div>
                <button type="button" class="btn btn-ghost btn-icon" @click="open = false" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-5"/></button>
            </header>
            @if(! $mailAccount)
                <div class="px-6 py-6 space-y-4" data-testid="mail-doc-connect">
                    <div class="rounded-xl bg-saffron-soft/60 border border-saffron/40 px-4 py-3 text-sm flex gap-3">
                        <x-icon name="alert" class="size-5 text-saffron shrink-0"/>
                        <div>{{ __('Sənəd sizin öz e-poçtunuzdan göndərilir. Əvvəlcə «Poçt qutusu» bölməsində e-poçtunuzu sistemə qoşun, sonra bu düyməni yenidən basın.') }}</div>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-ghost" @click="open = false">{{ __('Bağla') }}</button>
                        <a href="{{ route('mail.account') }}" class="btn btn-primary"><x-icon name="link" class="size-4"/> {{ __('Poçtu qoş') }}</a>
                    </div>
                </div>
            @else
                <form method="POST" :action="d?.action" @submit="busy = true" class="flex flex-col min-h-0">
                    @csrf
                    <div class="overflow-y-auto px-6 py-5 space-y-4">
                        <div class="text-xs text-muted">{{ __('Kimdən') }}: <span class="font-mono text-ink-2">{{ $mailAccount->email }}</span></div>
                        <div class="space-y-1.5">
                            <label class="field-label" for="mail-to">{{ __('Kimə') }} <span class="text-danger">*</span></label>
                            <input id="mail-to" name="to" x-model="to" required class="input" placeholder="buyer@company.com" autocomplete="off">
                            <div class="flex flex-wrap gap-1.5" x-show="d?.known.length" x-cloak>
                                <span class="text-[11px] text-muted self-center">{{ __('Alıcının ünvanları:') }}</span>
                                <template x-for="e in (d?.known || [])" :key="e">
                                    <button type="button" class="badge" :class="has(e) ? 'badge-green' : 'badge-slate'" @click="add(e)" x-text="e"></button>
                                </template>
                            </div>
                            <p class="text-[11px] text-saffron" x-show="d && ! d.known.length" x-cloak>{{ __('Alıcının kartında e-poçt yoxdur — ünvanı yazın.') }}</p>
                        </div>
                        <div class="space-y-1.5">
                            <label class="field-label" for="mail-cc">{{ __('Surət') }}</label>
                            <input id="mail-cc" name="cc" x-model="cc" class="input" placeholder="{{ __('istəyə bağlı') }}" autocomplete="off">
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-xs text-muted">{{ __('Məktubun dili:') }}</span>
                            @foreach(\App\Support\Mail\DocumentMailer::LANGUAGES as $code => $label)
                                <button type="button" class="btn btn-sm" :class="lang === '{{ $code }}' ? 'btn-primary' : 'btn-secondary'" @click="pick('{{ $code }}')" :aria-pressed="lang === '{{ $code }}'">{{ $label }}</button>
                            @endforeach
                        </div>
                        <div class="space-y-1.5">
                            <label class="field-label" for="mail-subject">{{ __('Mövzu') }} <span class="text-danger">*</span></label>
                            <input id="mail-subject" name="subject" x-model="subject" required maxlength="250" class="input">
                        </div>
                        <div class="space-y-1.5">
                            <label class="field-label" for="mail-body">{{ __('Məktubun mətni') }} <span class="text-danger">*</span></label>
                            <textarea id="mail-body" name="body" x-model="body" required rows="10" class="input !h-auto leading-relaxed"></textarea>
                        </div>
                        <div class="flex items-center gap-3 rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm">
                            <x-icon name="file-pdf" class="size-5 text-danger shrink-0"/>
                            <span class="truncate font-medium" x-text="d?.file"></span>
                            <span class="text-[11px] text-muted">{{ __('qoşma') }}</span>
                            <a :href="d?.preview" target="_blank" rel="noopener" class="btn btn-ghost btn-sm ml-auto"><x-icon name="eye" class="size-3.5"/> {{ __('Bax') }}</a>
                        </div>
                    </div>
                    <footer class="flex flex-wrap items-center justify-end gap-2 px-6 py-4 border-t border-line">
                        <span class="text-[11px] text-faint mr-auto">{{ __('PDF sənədin son yadda saxlanmış halından hazırlanır.') }}</span>
                        <button type="button" class="btn btn-ghost" @click="open = false">{{ __('Ləğv et') }}</button>
                        <button class="btn btn-primary" :disabled="busy || ! to.trim() || ! subject.trim() || ! body.trim()" data-testid="mail-doc-send">
                            <x-icon name="send" class="size-4"/> <span x-text="busy ? {{ \Illuminate\Support\Js::from(__('Göndərilir…')) }} : {{ \Illuminate\Support\Js::from(__('Göndər')) }}"></span></button>
                    </footer>
                </form>
            @endif
        </div>
    </div>
</div>
