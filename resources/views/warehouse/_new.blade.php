{{-- «Yeni sənəd»: one menu of every document type --}}
@can('warehouse.create')
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" class="btn btn-primary" @click="open = !open" :aria-expanded="open"><x-icon name="plus" class="size-4"/> {{ __('Yeni sənəd') }} <x-icon name="chevron-down" class="size-4"/></button>
    <div x-show="open" x-cloak x-transition.opacity class="absolute right-0 z-40 mt-1 w-64 card shadow-xl py-1">
        @foreach(\App\Models\StockDocument::TYPES as $t => [$label, $prefix])
            <a href="{{ route('warehouse.documents.create', ['type' => $t]) }}" class="flex items-center justify-between gap-3 px-4 py-2 text-sm hover:bg-surface-2">{{ __($label) }} <span class="font-mono text-[11px] text-faint">{{ $prefix }}</span></a>
        @endforeach
    </div>
</div>
@endcan
