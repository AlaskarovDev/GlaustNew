{{-- One piece of work of a card: ticked by hand, or by the system (then it links to where the work is done). --}}
@php
    $system = $it->rule !== null;
    $url = \App\Support\Workflow\WorkflowRules::url($deal, $it->rule);
@endphp
<li class="px-4 py-2.5 flex items-start gap-3">
    @if($canUpdate && ! ($system && $it->isDone() && ($facts[$it->rule] ?? false)))
        <form method="POST" action="{{ route('workflow.items.toggle', $base + ['item' => $it->id]) }}" class="mt-0.5">@csrf {!! $hidden !!}
            <button @class(['grid place-items-center size-5 rounded border', 'bg-success border-success text-white' => $it->isDone(), 'border-line-strong hover:border-brand' => ! $it->isDone()])
                    aria-label="{{ $it->isDone() ? __('Geri al') : __('Tamamlandı') }}" title="{{ $system ? __('Sistem özü işarələyir; əl ilə də işarələmək olar') : '' }}">@if($it->isDone())<x-icon name="check" class="size-3.5"/>@endif</button>
        </form>
    @else
        <span @class(['mt-0.5 grid place-items-center size-5 rounded border', 'bg-success border-success text-white' => $it->isDone(), 'border-line-strong' => ! $it->isDone()])>@if($it->isDone())<x-icon name="check" class="size-3.5"/>@endif</span>
    @endif
    <div class="min-w-0 flex-1">
        <div @class(['text-sm', 'line-through text-muted' => $it->isDone()])>
            {{ __($it->title) }}@if($it->required)<span class="text-danger" title="{{ __('Məcburi') }}"> *</span>@endif
        </div>
        <div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-muted">
            @if($system)<span class="inline-flex items-center gap-1"><x-icon name="zap" class="size-3"/>{{ __('sistem yoxlayır') }}</span>@endif
            @if($it->assignee)<span class="inline-flex items-center gap-1"><x-avatar :user="$it->assignee" size="xs" class="!size-4 !text-[8px]"/>{{ $it->assignee->name }}</span>@endif
            @if($it->due_date)<span @class(['font-mono', 'text-danger font-semibold' => $it->isLate()])>{{ azdate($it->due_date) }}</span>@endif
            @if($it->isDone())<span>{{ $it->doneBy?->name ?? __('Sistem') }} · {{ azdate($it->done_at, true) }}</span>@endif
        </div>
    </div>
    @if($url && ! $it->isDone() && (int) auth()->user()->company_id === (int) $deal->company_id)
        <a href="{{ $url }}" class="btn btn-secondary btn-sm shrink-0">{{ __('Aç') }} <x-icon name="arrow-right" class="size-3.5"/></a>
    @endif
    @if($canUpdate && ! $system)
        <form method="POST" action="{{ route('workflow.items.destroy', $base + ['item' => $it->id]) }}">@csrf @method('DELETE') {!! $hidden !!}
            <button class="btn btn-ghost btn-icon btn-sm text-faint hover:text-danger" aria-label="{{ __('İşi sil') }}" title="{{ __('Sil') }}"><x-icon name="trash" class="size-3.5"/></button>
        </form>
    @endif
</li>
