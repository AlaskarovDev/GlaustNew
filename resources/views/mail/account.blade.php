<x-layouts.app :title="__('Poçtu qoş')">
    <x-page-header :title="__('Poçtu qoş')" icon="mail" :back="route('mail.index')"
                   :subtitle="__('Öz e-poçtunuzu qoşun: gələn məktublar bura düşəcək, AI onları oxuyub hansı layihəyə aid olduğunu deyəcək.')"/>
    <div class="grid lg:grid-cols-[minmax(0,1fr)_380px] gap-6 items-start max-w-5xl">
        <form method="POST" action="{{ route('mail.connect') }}" class="card p-6 space-y-5" autocomplete="off">
            @csrf
            @if($account)
                <div @class(['rounded-xl px-4 py-3 text-sm flex items-start gap-3', 'bg-success-soft/60' => ! $account->last_error, 'bg-danger-soft/60' => $account->last_error])>
                    <x-icon :name="$account->last_error ? 'alert' : 'check-circle'" @class(['size-5 shrink-0 mt-0.5', 'text-success' => ! $account->last_error, 'text-danger' => $account->last_error])/>
                    <div class="min-w-0">
                        <div class="font-semibold">{{ $account->email }}</div>
                        <div class="text-xs text-muted">{{ $account->host }}:{{ $account->port }} ·
                            {{ $account->last_sync_at ? __('son yoxlama :t', ['t' => $account->last_sync_at->diffForHumans()]) : __('hələ yoxlanmayıb') }}</div>
                        @if($account->last_error)<div class="mt-1 text-xs text-danger">{{ $account->last_error }}</div>@endif
                    </div>
                </div>
            @endif
            <x-input name="email" type="email" :label="__('E-poçt ünvanı')" :value="$account?->email" required placeholder="ad@sirket.az" autocomplete="off"/>
            <x-input name="password" type="password" :label="__('Parol')" autocomplete="new-password" :required="! $account"
                     :hint="$account ? __('Parol saxlanılıb (şifrələnmiş). Dəyişmək istəmirsinizsə boş saxlayın.') : __('Gmail, Yandex, Mail.ru və iki addımlı doğrulama olan poçtlarda adi parol yox, «tətbiq parolu» lazımdır.')"/>
            <details class="group rounded-xl border border-line" @if($account || $errors->hasAny(['host', 'port', 'username', 'smtp_host', 'smtp_port'])) open @endif>
                <summary class="cursor-pointer px-4 py-2.5 text-sm font-medium flex items-center gap-2"><x-icon name="settings" class="size-4 text-muted"/> {{ __('Ətraflı ayarlar') }}
                    <span class="text-xs text-muted font-normal">{{ __('boş qalsa, ünvana görə özü tapılır') }}</span></summary>
                <div class="px-4 pb-4 grid sm:grid-cols-2 gap-4">
                    <x-input name="host" :label="__('IMAP server')" :value="$account?->host" placeholder="mail.sirket.az" wrapper="sm:col-span-2"/>
                    <x-input name="port" type="number" :label="__('Port')" :value="$account?->port ?? 993"/>
                    <x-select name="encryption" :label="__('Şifrələmə')" :options="['ssl' => 'SSL/TLS (993)', 'tls' => 'STARTTLS (143)']" :value="$account?->encryption ?? 'ssl'"/>
                    <x-input name="username" :label="__('İstifadəçi adı')" :value="$account?->username" :hint="__('Adətən e-poçt ünvanının özü.')" wrapper="sm:col-span-2"/>
                    {{-- sending documents («E-poçtla göndər»): the same login, the SMTP server found from the IMAP one unless set --}}
                    <div class="sm:col-span-2 pt-2 border-t border-line text-xs text-muted">{{ __('Göndərmə (SMTP) — sənədləri e-poçtla göndərmək üçün. Boş qalsa, IMAP serverinə görə tapılır:') }} <span class="font-mono text-ink-2">@if($account){{ $account->smtp()['host'] }}:{{ $account->smtp()['port'] }}@else smtp.… @endif</span></div>
                    <x-input name="smtp_host" :label="__('SMTP server')" :value="$account?->smtp_host" placeholder="smtp.sirket.az" wrapper="sm:col-span-2"/>
                    <x-input name="smtp_port" type="number" :label="__('SMTP port')" :value="$account?->smtp_port" placeholder="465"/>
                    <x-select name="smtp_encryption" :label="__('SMTP şifrələmə')" :options="['' => __('Avtomatik'), 'ssl' => 'SSL/TLS (465)', 'tls' => 'STARTTLS (587)']" :value="$account?->smtp_encryption ?? ''"/>
                </div>
            </details>
            <div class="flex items-center gap-2 justify-end">
                <button class="btn btn-primary"><x-icon name="link" class="size-4"/> {{ $account ? __('Yoxla və yadda saxla') : __('Yoxla və qoş') }}</button>
            </div>
        </form>
        <aside class="space-y-4">
            <div class="card p-6 space-y-3 text-sm">
                <h2 class="text-base font-semibold flex items-center gap-2"><x-icon name="sparkles" class="size-4 text-brand"/> {{ __('Necə işləyir') }}</h2>
                <ol class="list-decimal pl-5 space-y-1.5 text-ink-2">
                    <li>{{ __('Sistem poçtunuzu hər 2 dəqiqədən bir yoxlayır (yalnız oxuyur: məktublar poçtda «oxunmamış» qalır).') }}</li>
                    <li>{{ __('Yeni məktubu AI oxuyur: nə haqqındadır, kimdəndir, hansı sifarişə aiddir, o sifariş hansı addımdadır və nə etmək lazımdır.') }}</li>
                    <li>{{ __('Sistemdə olduğunuz vaxt ekranda bildiriş çıxır; bütün məktublar «Poçt qutusu» səhifəsindədir.') }}</li>
                </ol>
                <p class="text-xs text-muted">{{ __('Qoşulanda son :n məktub gətirilir (bildirişsiz). Məktublar və qoşmalar yalnız sizə görünür. Analiz üçün məktub şirkətin Claude API açarı ilə Anthropic-ə göndərilir.', ['n' => \App\Support\Mail\MailboxSync::FIRST]) }}</p>
                @unless(\App\Support\Packing\PackingAi::configured())
                    <p class="rounded-lg bg-saffron/10 px-3 py-2 text-xs">{{ __('Şirkətin Claude API açarı yoxdur: məktublar gələcək, amma AI analizi olmayacaq (Tənzimləmələr → AI).') }}</p>
                @endunless
            </div>
            @if($account)
                <div class="card p-6 space-y-3 text-sm">
                    <h2 class="text-base font-semibold">{{ __('Poçtu ayır') }}</h2>
                    <p class="text-xs text-muted">{{ __('Poçt qutusu sistemdən ayrılır, onun buraya gəlmiş məktubları və qoşmaları silinir. Poçtunuzun özündə heç nə silinmir.') }}</p>
                    <x-delete-form :action="route('mail.disconnect')" :label="__('Poçtu ayır')" :message="__('Poçt qutusu ayrılsın və buradakı məktublar silinsin?')"/>
                </div>
            @endif
        </aside>
    </div>
</x-layouts.app>
