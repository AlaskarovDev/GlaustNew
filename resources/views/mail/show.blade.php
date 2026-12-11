<x-layouts.app :title="$m->subject ?: __('Məktub')">
    @php $a = $m->analysis ?? []; @endphp
    <x-page-header :title="$m->subject ?: __('(mövzusuz)')" icon="mail" :back="route('mail.index')"/>
    <div class="grid xl:grid-cols-[minmax(0,1fr)_400px] gap-6 items-start">
        <article class="card overflow-hidden min-w-0">
            <header class="px-5 py-4 border-b border-line flex flex-wrap items-start gap-3">
                <span class="grid place-items-center size-10 shrink-0 rounded-full text-sm font-semibold text-white" style="background: hsl({{ crc32((string) $m->from_email) % 360 }} 45% 48%)">{{ mb_strtoupper(mb_substr($m->sender(), 0, 1)) }}</span>
                <div class="min-w-0 flex-1 text-sm">
                    <div class="font-semibold">{{ $m->sender() }} <span class="font-normal text-muted">&lt;{{ $m->from_email }}&gt;</span></div>
                    <div class="text-xs text-muted break-words">{{ __('Kimə') }}: {{ $m->to }}@if($m->cc) · Cc: {{ $m->cc }}@endif</div>
                    @if($m->counterparty)<a href="{{ route('counterparties.show', $m->counterparty) }}" class="mt-1 inline-flex items-center gap-1 text-xs text-brand-ink hover:underline"><x-icon name="users" class="size-3"/>CRM: {{ $m->counterparty->name }}</a>@endif
                </div>
                <div class="text-xs text-muted font-mono">{{ $m->sent_at?->format('d.m.Y H:i') }}</div>
            </header>
            @if($m->attachments)
                <div class="px-5 py-3 border-b border-line flex flex-wrap gap-2">
                    @foreach($m->attachments as $i => $f)
                        @if($f['path'])
                            <a href="{{ route('mail.attachment', [$m, $i]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-line px-2.5 py-1.5 text-xs hover:border-brand"><x-icon name="paperclip" class="size-3.5 text-muted"/>{{ $f['name'] }} <span class="text-faint">{{ number_format($f['size'] / 1024, 0) }} KB</span></a>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-lg border border-dashed border-line px-2.5 py-1.5 text-xs text-muted" title="{{ __('Çox böyükdür — poçtunuzda açın') }}"><x-icon name="paperclip" class="size-3.5"/>{{ $f['name'] }}</span>
                        @endif
                    @endforeach
                </div>
            @endif
            <div class="px-5 py-5 text-sm leading-relaxed whitespace-pre-wrap break-words">{{ $m->body ?: __('Məktubun mətni yoxdur.') }}</div>
            @if($m->truncated)<p class="px-5 pb-4 text-xs text-muted">{{ __('Məktub çox böyükdür — tam halını poçtunuzda açın.') }}</p>@endif
        </article>

        <aside class="space-y-4 xl:sticky xl:top-20">
            <section class="card p-5 space-y-3">
                <h2 class="text-sm font-semibold flex items-center gap-2"><x-icon name="sparkles" class="size-4 text-brand"/> {{ __('AI hesabatı') }}
                    @if($m->urgency === 'high')<span class="badge badge-rose !h-5">{{ __('Təcili') }}</span>@endif
                    @if($m->category)<span class="badge badge-{{ \App\Models\MailMessage::CATEGORIES[$m->category][1] ?? 'slate' }} !h-5">{{ __(\App\Models\MailMessage::CATEGORIES[$m->category][0] ?? $m->category) }}</span>@endif
                </h2>
                @if(in_array($m->status, ['pending', 'running']))
                    <p class="text-sm text-muted">{{ __('AI məktubu oxuyur — bir dəqiqəyə hazır olacaq. Səhifəni yeniləyin.') }}</p>
                @elseif($m->status !== 'done')
                    <p class="text-sm text-danger">{{ $m->error ?: __('Analiz alınmadı.') }}</p>
                @else
                    <p class="text-sm">{{ $a['summary'] ?? '' }}</p>
                    @if(! empty($a['sender']))<p class="text-xs text-muted"><b class="text-ink-2">{{ __('Göndərən') }}:</b> {{ $a['sender'] }}</p>@endif
                    @if(! empty($a['action']))
                        <div class="rounded-lg bg-saffron/10 px-3 py-2 text-sm flex gap-2"><x-icon name="zap" class="size-4 text-saffron shrink-0 mt-0.5"/><span><b>{{ __('Nə etməli') }}:</b> {{ $a['action'] }}</span></div>
                    @endif
                @endif
                <form method="POST" action="{{ route('mail.analyze', $m) }}" class="pt-1">@csrf
                    <button class="text-xs text-muted hover:text-brand inline-flex items-center gap-1" @disabled(in_array($m->status, ['pending', 'running']))><x-icon name="refresh" class="size-3.5"/>{{ __('Yenidən analiz et') }}</button>
                </form>
            </section>

            @if($canDeals)
                <section class="card p-5 space-y-3">
                    <h2 class="text-sm font-semibold flex items-center gap-2"><x-icon name="kanban" class="size-4 text-brand"/> {{ __('Layihə') }}</h2>
                    @if($m->deal)
                        <a href="{{ route('deals.show', $m->deal) }}" class="block rounded-xl border border-line p-3 hover:border-brand transition-colors">
                            <div class="text-xs text-muted">{{ $m->deal->project?->code }} {{ $m->deal->project?->name }}</div>
                            <div class="font-semibold text-sm">{{ $m->deal->code }} · {{ $m->deal->title }}</div>
                            @if($card)
                                <div class="mt-2 flex flex-wrap items-center gap-1.5 text-xs">
                                    <span class="badge {{ \App\Models\WorkflowStage::BADGE[$card->stage?->color] ?? 'badge-slate' }} !h-5">{{ __((string) $card->stage?->name) }}</span>
                                    @if($card->assignee)<span class="text-muted">{{ $card->assignee->name }}</span>@endif
                                    <span class="text-faint">· {{ __(':d-dən bu addımda', ['d' => $card->stage_entered_at?->format('d.m')]) }}</span>
                                </div>
                            @endif
                        </a>
                        @if(! empty($a['status']))<p class="text-sm">{{ $a['status'] }}</p>@endif
                    @else
                        <p class="text-sm text-muted">{{ __('AI bu məktubu heç bir layihəyə bağlamadı.') }}</p>
                    @endif
                    @if(! empty($a['deal_reason']))<p class="text-xs text-muted">{{ $a['deal_reason'] }}</p>@endif
                    <form method="POST" action="{{ route('mail.deal', $m) }}" class="flex gap-2 pt-1">
                        @csrf @method('PUT')
                        <select name="deal_id" class="input !h-9 text-sm flex-1 min-w-0" aria-label="{{ __('Layihəni dəyiş') }}">
                            <option value="">{{ __('— layihəsiz —') }}</option>
                            @foreach($deals as $d)<option value="{{ $d->id }}" @selected($d->id === $m->deal_id)>{{ $d->code }} · {{ \Illuminate\Support\Str::limit($d->title, 50) }}</option>@endforeach
                        </select>
                        <button class="btn btn-ghost !h-9">{{ __('Dəyiş') }}</button>
                    </form>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.app>
