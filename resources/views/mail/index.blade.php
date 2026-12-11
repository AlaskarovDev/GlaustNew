<x-layouts.app :title="__('Poçt qutusu')">
    <x-page-header :title="__('Poçt qutusu')" icon="mail"
                   :subtitle="$account ? $account->email.($unread ? ' · '.__(':n oxunmamış', ['n' => $unread]) : '') : __('Gələn məktublar, AI-ın qısa hesabatı ilə')">
        @if($account)
            <x-slot:actions>
                <form method="POST" action="{{ route('mail.sync') }}">@csrf<button class="btn btn-ghost"><x-icon name="refresh" class="size-4"/> {{ __('Yenilə') }}</button></form>
                <a href="{{ route('mail.account') }}" class="btn btn-ghost"><x-icon name="settings" class="size-4"/> {{ __('Poçt ayarları') }}</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if(! $account)
        <section class="card max-w-3xl">
            <x-empty icon="mail" :title="__('Poçtunuzu qoşun')"
                     :text="__('E-poçtunuzu bir dəfə qoşun: gələn hər məktubu AI oxuyacaq, hansı layihəyə aid olduğunu, kimdən gəldiyini, o layihənin hansı addımda olduğunu yazacaq və sistemdə olarkən sizə bildiriş göstərəcək.')">
                <a href="{{ route('mail.account') }}" class="btn btn-primary"><x-icon name="link" class="size-4"/> {{ __('Poçtu qoş') }}</a>
            </x-empty>
        </section>
    @else
        @if($account->last_error)
            <div class="mb-4 rounded-xl bg-danger-soft/60 px-4 py-3 text-sm flex items-start gap-2 max-w-5xl">
                <x-icon name="alert" class="size-4 text-danger mt-0.5 shrink-0"/>
                <div>{{ __('Poçtu son dəfə oxumaq alınmadı') }}: {{ $account->last_error }} <a href="{{ route('mail.account') }}" class="underline font-medium">{{ __('Ayarları yoxlayın') }}</a></div>
            </div>
        @endif
        <div class="flex flex-wrap items-center gap-2 mb-4">
            @foreach(['all' => __('Hamısı'), 'unread' => __('Oxunmamış'), 'deal' => __('Layihəyə aid'), 'urgent' => __('Təcili'), 'noise' => __('Reklam / bülleten')] as $k => $label)
                <a href="{{ route('mail.index', array_filter(['filter' => $k === 'all' ? null : $k, 'q' => $q ?: null])) }}"
                   @class(['h-8 px-3 rounded-full text-sm inline-flex items-center border transition-colors', 'bg-brand text-white border-brand' => $filter === $k, 'border-line hover:border-brand text-ink-2' => $filter !== $k])>{{ $label }}</a>
            @endforeach
            <form method="GET" class="ml-auto flex items-center gap-2">
                @if($filter !== 'all')<input type="hidden" name="filter" value="{{ $filter }}">@endif
                <input type="search" name="q" value="{{ $q }}" class="input !h-9 w-64" placeholder="{{ __('Mövzu, göndərən və ya mətn…') }}" aria-label="{{ __('Axtar') }}">
            </form>
        </div>
        <section class="card overflow-hidden">
            @if($messages->isEmpty())
                <x-empty icon="inbox" :title="__('Məktub yoxdur')" :text="$account->last_sync_at ? __('Yeni məktublar gəldikcə burada görünəcək.') : __('Poçt ilk dəfə yoxlanılır — bir neçə dəqiqəyə məktublar görünəcək.')"/>
            @else
                <ul class="divide-y divide-line">
                    @foreach($messages as $m)
                        <li>
                            <a href="{{ route('mail.show', $m) }}" @class(['flex gap-3 px-5 py-3.5 hover:bg-surface-2 transition-colors', 'bg-brand-soft/20' => ! $m->read_at])>
                                <span class="grid place-items-center size-9 shrink-0 mt-0.5 rounded-full text-xs font-semibold text-white" style="background: hsl({{ crc32((string) $m->from_email) % 360 }} 45% 48%)">{{ mb_strtoupper(mb_substr($m->sender(), 0, 1)) }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2 min-w-0">
                                        @unless($m->read_at)<span class="size-2 rounded-full bg-brand shrink-0" aria-label="{{ __('Oxunmamış') }}"></span>@endunless
                                        <span @class(['truncate text-sm', 'font-semibold' => ! $m->read_at, 'font-medium' => $m->read_at])>{{ $m->sender() }}</span>
                                        @if($m->urgency === 'high')<span class="badge badge-rose !h-5 shrink-0">{{ __('Təcili') }}</span>@endif
                                        @if($m->category && $m->category !== 'other')<span class="badge badge-{{ \App\Models\MailMessage::CATEGORIES[$m->category][1] ?? 'slate' }} !h-5 shrink-0 hidden sm:inline-flex">{{ __(\App\Models\MailMessage::CATEGORIES[$m->category][0] ?? $m->category) }}</span>@endif
                                        @if($m->attachments)<x-icon name="paperclip" class="size-3.5 text-faint shrink-0"/>@endif
                                        <span class="ml-auto text-xs text-muted shrink-0 font-mono">{{ $m->sent_at?->isToday() ? $m->sent_at->format('H:i') : $m->sent_at?->format('d.m.Y') }}</span>
                                    </div>
                                    <div class="text-sm truncate {{ $m->read_at ? 'text-ink-2' : 'text-ink font-medium' }}">{{ $m->subject ?: __('(mövzusuz)') }}</div>
                                    <div class="mt-0.5 text-xs text-muted line-clamp-2">
                                        @if($m->deal)<span class="inline-flex items-center gap-1 rounded-md bg-brand-soft text-brand-ink px-1.5 py-px font-medium mr-1"><x-icon name="kanban" class="size-3"/>{{ $m->deal->code }}</span>@endif
                                        @if(in_array($m->status, ['pending', 'running']))<span class="italic">{{ __('AI oxuyur…') }}</span>
                                        @else{{ $m->summary() ?: \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', (string) $m->body), 200) }}@endif
                                    </div>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <div class="px-5 py-3">{{ $messages->links() }}</div>
            @endif
        </section>
    @endif
</x-layouts.app>
