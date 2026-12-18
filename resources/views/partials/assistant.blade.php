{{-- The AI assistant: a button at the bottom-right of every page, a chat that takes text, pasted screenshots and files. --}}
@php
    $assistantCfg = ['base' => url('assistant'), 'ready' => \App\Support\Ai\Assistant::configured(),
        'labels' => ['error' => __('Cavab alınmadı — yenidən cəhd edin.'),
            'noVoice' => __('Bu brauzer səsi tanımır — Google Chrome və ya Microsoft Edge ilə açın.'),
            'micDenied' => __('Mikrofona icazə verilmədi: ünvan sətrindəki 🔒 işarəsinə basıb mikrofona icazə verin.'),
            'noMic' => __('Mikrofon tapılmadı — qoşulduğunu yoxlayın.'),
            'safariMic' => __('Safari mikrofona icazə vermədi: Safari → Ayarlar → Vebsaytlar → Mikrofon — bu sayt üçün «İcazə ver» seçin (iPhone: Ayarlar → Safari → Mikrofon).'),
            'safariDictation' => __('Safari səsi Apple-ın Diktə xidməti ilə tanıyır və o söndürülüb: Mac-də Sistem Ayarları → Klaviatura → Diktə, iPhone-da Ayarlar → Ümumi → Klaviatura → Diktə-ni açın. Ən yaxşı nəticə Google Chrome-dadır.'),
            'safariAz' => __('Safari Azərbaycan dilini tanımır — türk dili ilə dinləyirəm. Dəqiq nəticə üçün Google Chrome-dan istifadə edin.'),
            'voiceNet' => __('Səsi tanımaq üçün internet lazımdır — bağlantını yoxlayın.'),
            'voiceLang' => __('Bu brauzer seçilmiş dildə səsi tanımır — Chrome-da yoxlayın.'), 'ticket' => __('Müraciət #:n developerə göndərildi.'),
            'forget' => __('Bu söhbət silinsin? Geri qaytarmaq olmayacaq.'), 'forgetAll' => __('Bütün söhbətləriniz silinsin? Geri qaytarmaq olmayacaq.'),
            'deleted' => __('Söhbət silindi.')]];
@endphp
<div x-data="assistant(@js($assistantCfg))" class="no-print" @keydown.escape.window="open = false">
    <button type="button" x-show="!open" x-transition.scale.origin.bottom.right @click="toggle()" aria-label="{{ __('AI köməkçi') }}"
            class="assistant-fab group fixed bottom-5 right-5 z-[80] flex items-center">
        <span class="assistant-fab-label">{{ __('AI köməkçi') }}</span>
        <span class="assistant-fab-orb">
            <span class="assistant-fab-ring"></span><span class="assistant-fab-ring [animation-delay:1.2s]"></span>
            <x-icon name="sparkles" class="assistant-fab-icon size-8"/>
            <span class="assistant-fab-dot"></span>
        </span>
    </button>

    <section x-cloak x-show="open" x-transition.origin.bottom.right role="dialog" aria-label="{{ __('AI köməkçi') }}"
             :class="wide ? 'sm:w-[720px] sm:h-[85vh]' : 'sm:w-[400px] sm:h-[620px]'"
             class="fixed z-[85] inset-x-2 bottom-2 top-16 sm:inset-auto sm:bottom-5 sm:right-5 max-h-[calc(100vh-2.5rem)] flex flex-col card !shadow-[var(--shadow-pop)] overflow-hidden"
             @dragover.prevent="over = true" @dragleave.prevent="over = false" @drop.prevent="drop($event)">
        <header class="flex items-center gap-2 px-3 h-12 border-b border-line shrink-0 bg-brand-soft/40">
            <span class="grid place-items-center size-7 rounded-lg bg-brand text-white"><x-icon name="sparkles" class="size-4"/></span>
            <div class="min-w-0 flex-1 leading-tight">
                <div class="text-sm font-semibold">{{ __('AI köməkçi') }}</div>
                <div class="text-[10px] text-muted truncate">{{ __('Sistem haqqında soruşun, ekran şəklini yapışdırın') }}</div>
            </div>
            <button type="button" class="btn btn-ghost btn-icon !size-8" @click="history()" title="{{ __('Söhbətlər') }}" aria-label="{{ __('Söhbətlər') }}"><x-icon name="history" class="size-4"/></button>
            <button type="button" class="btn btn-ghost btn-icon !size-8" @click="fresh()" title="{{ __('Yeni söhbət') }}" aria-label="{{ __('Yeni söhbət') }}"><x-icon name="plus" class="size-4"/></button>
            <button type="button" class="btn btn-ghost btn-icon !size-8 hidden sm:grid" @click="wide = !wide; scroll()" title="{{ __('Böyüt / kiçilt') }}" aria-label="{{ __('Böyüt / kiçilt') }}"><x-icon name="external" class="size-4"/></button>
            <button type="button" class="btn btn-ghost btn-icon !size-8" @click="open = false" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-4"/></button>
        </header>

        <div x-show="showList" class="border-b border-line max-h-60 overflow-y-auto bg-surface">
            <template x-for="c in list" :key="c.id">
                <div class="group/row flex items-center hover:bg-surface-2" :class="c.id === conv ? 'bg-brand-soft/40' : ''">
                    <button type="button" class="min-w-0 flex-1 text-left pl-4 pr-2 py-2 flex gap-2 text-sm" @click="pickConv(c.id)">
                        <span class="truncate flex-1" x-text="c.title"></span><span class="text-[10px] text-faint font-mono shrink-0" x-text="c.at"></span>
                    </button>
                    <button type="button" class="shrink-0 mr-2 grid place-items-center size-7 rounded-md text-faint hover:text-danger hover:bg-danger-soft/60 sm:opacity-0 sm:group-hover/row:opacity-100 focus:opacity-100 transition"
                            @click="forget(c.id)" title="{{ __('Söhbəti sil') }}" aria-label="{{ __('Söhbəti sil') }}"><x-icon name="trash" class="size-3.5"/></button>
                </div>
            </template>
            <p x-show="!list.length" class="px-4 py-3 text-xs text-muted">{{ __('Hələ söhbət yoxdur.') }}</p>
            <div x-show="list.length > 1" class="px-4 py-2 border-t border-line text-right">
                <button type="button" class="text-xs text-muted hover:text-danger inline-flex items-center gap-1" @click="forgetAll()"><x-icon name="trash" class="size-3.5"/>{{ __('Bütün söhbətləri sil') }}</button>
            </div>
        </div>

        <div x-ref="body" class="flex-1 overflow-y-auto px-3 py-3 space-y-3 relative">
            <div x-show="over" class="absolute inset-2 z-10 grid place-items-center rounded-xl border-2 border-dashed border-brand bg-brand-soft/70 text-sm font-medium text-brand-ink">{{ __('Faylı buraya atın') }}</div>
            <template x-if="!messages.length && !loading">
                <div class="pt-4 text-center">
                    <span class="mx-auto grid place-items-center size-12 rounded-2xl bg-brand-soft text-brand-ink"><x-icon name="sparkles" class="size-6"/></span>
                    <p class="mt-3 text-sm font-semibold">{{ __('Salam! Nə ilə kömək edim?') }}</p>
                    <p class="mt-1 text-xs text-muted px-4">{{ __('Sistemdə bir işi necə görmək olar — soruşun. Ekranın şəklini Ctrl+V ilə yapışdırın və ya fayl əlavə edin. Sistemdə olmayan bir şey lazımdırsa, developerə ötürərəm.') }}</p>
                    <div class="mt-4 flex flex-col gap-1.5 px-2">
                        @foreach([__('Komissiya faizini necə dəyişim?'), __('Satıcının Excel fakturasını necə import edim?'), __('Packing List-i necə hazırlayım?')] as $s)
                            <button type="button" class="text-left text-xs rounded-lg border border-line px-3 py-2 hover:border-brand hover:bg-brand-soft/30" @click="text = @js($s); send()">{{ $s }}</button>
                        @endforeach
                    </div>
                    <p x-show="!ready" class="mt-4 mx-2 rounded-lg bg-saffron/10 px-3 py-2 text-xs">{{ __('AI köməkçi üçün Claude API açarı lazımdır: Tənzimləmələr → AI.') }}</p>
                </div>
            </template>
            <div x-show="loading" class="text-center text-xs text-muted py-6">{{ __('Yüklənir…') }}</div>
            <template x-for="m in messages" :key="m.id">
                <div :class="m.role === 'user' ? 'flex justify-end' : 'flex justify-start'">
                    <div :class="m.role === 'user' ? 'bg-brand text-white rounded-2xl rounded-br-md max-w-[85%]' : 'bg-surface-2 text-ink rounded-2xl rounded-bl-md max-w-[92%]'" class="px-3 py-2 text-sm">
                        <template x-if="m.files && m.files.length">
                            <div class="flex flex-wrap gap-1.5 mb-1.5">
                                <template x-for="f in m.files" :key="f.name">
                                    <span class="inline-flex items-center gap-1 rounded-md bg-black/10 px-1.5 py-0.5 text-[11px]">
                                        <template x-if="f.preview"><img :src="f.preview" class="h-10 rounded" alt=""></template>
                                        <span x-show="!f.preview" x-text="'📎 ' + f.name"></span>
                                    </span>
                                </template>
                            </div>
                        </template>
                        <div x-show="m.voice" class="mb-0.5 inline-flex items-center gap-1 text-[10px] opacity-80"><x-icon name="mic" class="size-3"/>{{ __('səsli') }}</div>
                        <div class="assistant-md break-words" x-html="m.html"></div>
                        <div x-show="m.ticket" class="mt-1.5 text-[11px] font-medium text-success">✓ {{ __('Müraciət developerə göndərildi') }} <span x-text="'#' + m.ticket"></span></div>
                    </div>
                </div>
            </template>
            <div x-show="busy" class="flex justify-start"><div class="bg-surface-2 rounded-2xl rounded-bl-md px-3 py-2.5 flex gap-1" aria-label="{{ __('Düşünür…') }}">
                <span class="size-1.5 rounded-full bg-muted animate-bounce"></span><span class="size-1.5 rounded-full bg-muted animate-bounce [animation-delay:150ms]"></span><span class="size-1.5 rounded-full bg-muted animate-bounce [animation-delay:300ms]"></span>
            </div></div>
            <div x-show="error" class="rounded-lg bg-danger-soft/60 text-danger text-xs px-3 py-2" x-text="error"></div>
        </div>

        <footer class="border-t border-line p-2 shrink-0">
            <div x-show="listening" x-cloak class="mb-2 flex items-center gap-2 rounded-xl bg-danger-soft/50 px-3 py-2">
                <span class="assistant-wave" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>
                <div class="min-w-0 flex-1 leading-tight">
                    <div class="text-xs font-semibold text-danger">{{ __('Dinləyirəm — danışın') }} <span class="font-mono font-normal" x-text="clock()"></span></div>
                    <div class="text-[10px] text-muted">{{ __('Aydın və normal sürətlə danışın. Bitirəndə ■ basın, mətni yoxlayıb göndərin.') }}</div>
                    <div x-show="voiceNote" x-cloak class="text-[10px] text-ink" x-text="voiceNote"></div>
                </div>
                <select x-model="voiceLang" @change="saveLang()" class="input !h-7 !w-auto !py-0 !pl-2 !pr-7 text-xs" aria-label="{{ __('Danışıq dili') }}">
                    <option value="az-AZ">AZ</option><option value="ru-RU">RU</option><option value="en-US">EN</option><option value="tr-TR">TR</option>
                </select>
            </div>
            <div x-show="files.length" class="flex flex-wrap gap-1.5 px-1 pb-2">
                <template x-for="(f, i) in files" :key="i">
                    <span class="inline-flex items-center gap-1 rounded-md border border-line bg-surface px-1.5 py-0.5 text-[11px]">
                        <template x-if="f.preview"><img :src="f.preview" class="h-8 rounded" alt=""></template>
                        <span class="max-w-28 truncate" x-text="f.name"></span>
                        <button type="button" class="text-faint hover:text-danger" @click="remove(i)" aria-label="{{ __('Sil') }}"><x-icon name="x" class="size-3"/></button>
                    </span>
                </template>
            </div>
            <div class="flex items-end gap-1.5">
                <label class="btn btn-ghost btn-icon !size-9 shrink-0 cursor-pointer" title="{{ __('Fayl əlavə et') }}">
                    <x-icon name="paperclip" class="size-4"/><span class="sr-only">{{ __('Fayl əlavə et') }}</span>
                    <input type="file" multiple class="sr-only" accept=".png,.jpg,.jpeg,.webp,.gif,.pdf,.txt,.csv" @change="add($event.target.files); $event.target.value = ''">
                </label>
                <textarea x-ref="input" x-model="text" @keydown="key($event)" @paste="paste($event)" rows="1" maxlength="8000"
                          class="input !min-h-9 max-h-32 resize-none text-sm py-2" placeholder="{{ __('Sualınızı yazın və ya ekran şəklini yapışdırın…') }}"
                          x-effect="text; $el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 128) + 'px'" aria-label="{{ __('Sual') }}"></textarea>
                <button type="button" class="btn btn-icon !size-9 shrink-0 transition-colors" @click="toggleVoice()"
                        :class="listening ? 'bg-danger text-white hover:bg-danger assistant-mic-on' : 'btn-ghost'"
                        :title="listening ? @js(__('Dayandır')) : @js(__('Səsli mesaj (Azərbaycanca)'))" :aria-label="listening ? @js(__('Dayandır')) : @js(__('Səsli mesaj'))" :aria-pressed="listening">
                    <x-icon name="mic" class="size-4" x-show="!listening"/><x-icon name="square" class="size-3.5" x-show="listening"/>
                </button>
                <button type="button" class="btn btn-primary btn-icon !size-9 shrink-0" @click="send()" :disabled="busy || (!text.trim() && !files.length)" aria-label="{{ __('Göndər') }}"><x-icon name="send" class="size-4"/></button>
            </div>
        </footer>
    </section>
</div>
