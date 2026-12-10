<x-layouts.app :title="__('Müraciətlər')">
    <x-page-header :title="__('Tənzimləmələr')" icon="settings"/>
    @include('settings._nav')
    <section class="card overflow-hidden max-w-5xl">
        <header class="px-5 py-4 border-b border-line">
            <h2 class="text-base font-semibold flex items-center gap-2"><x-icon name="sparkles" class="size-4 text-brand"/> {{ __('Developerə müraciətlər') }}</h2>
            <p class="text-xs text-muted mt-0.5">{{ __('AI köməkçi istifadəçinin razılığı ilə açıb və developerə mail göndərib: sistemdə olmayan funksiyalar, xətalar, cavabsız suallar.') }}</p>
        </header>
        @if($tickets->isEmpty())
            <x-empty icon="inbox" :title="__('Hələ müraciət yoxdur')"/>
        @else
            <ul class="divide-y divide-line">
                @foreach($tickets as $t)
                    <li class="px-5 py-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs text-muted">#{{ $t->id }}</span>
                            <span @class(['badge !h-5', 'badge-violet' => $t->kind === 'feature', 'badge-rose' => $t->kind === 'bug', 'badge-slate' => $t->kind === 'question'])>{{ __(\App\Models\SupportTicket::KINDS[$t->kind] ?? $t->kind) }}</span>
                            <b class="text-sm">{{ $t->subject }}</b>
                            <span class="ml-auto text-xs text-muted">{{ $t->user?->name }} · {{ azdate($t->created_at, true) }}</span>
                            @if($t->emailed_at)<span class="badge badge-green !h-5">{{ __('mail göndərilib') }}</span>@else<span class="badge badge-amber !h-5">{{ __('mail getmədi') }}</span>@endif
                        </div>
                        <p class="mt-2 text-sm whitespace-pre-line">{{ $t->request }}</p>
                        @if($t->answer)<p class="mt-1 text-xs text-muted whitespace-pre-line"><b>{{ __('Köməkçinin cavabı') }}:</b> {{ $t->answer }}</p>@endif
                    </li>
                @endforeach
            </ul>
            <div class="px-5 py-3">{{ $tickets->links() }}</div>
        @endif
    </section>
</x-layouts.app>
