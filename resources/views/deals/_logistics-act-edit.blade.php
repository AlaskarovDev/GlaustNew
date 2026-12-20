{{-- «Redaktə et» of a logistics invoice: its own data; the payments are edited one by one in the table. Inside x-data with editOpen. --}}
@php
    $again = $errors->any() && (int) old('edit_act') === $act->id;
    $f = fn (string $k, $v) => $again ? old($k) : $v;
@endphp
<template x-teleport="body">
<div x-cloak x-show="editOpen" class="fixed inset-0 z-[75] grid place-items-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="editOpen = false">
    <div class="absolute inset-0 bg-night/50 backdrop-blur-sm" @click="editOpen = false"></div>
    <form method="POST" action="{{ route('deals.logistics-acts.update', [$deal, $act]) }}" enctype="multipart/form-data" x-show="editOpen" x-transition.opacity
          class="relative w-full max-w-2xl max-h-[92vh] card !shadow-[var(--shadow-pop)] flex flex-col" x-trap.noscroll="editOpen" data-testid="logistics-act-edit">
        @csrf @method('PUT')
        <input type="hidden" name="edit_act" value="{{ $act->id }}">
        <header class="flex items-start justify-between gap-4 px-6 py-4 border-b border-line">
            <div><h2 class="text-lg font-semibold">{{ $act->label() }} — {{ __('redaktə') }}</h2><p class="text-xs text-muted">{{ __('AZN, RUB və EUR məbləğləri invoys tarixinin CBAR kursları ilə yenidən hesablanır.') }}</p></div>
            <button type="button" class="btn btn-ghost btn-icon" @click="editOpen = false" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-5"/></button>
        </header>
        <div class="overflow-y-auto p-6 space-y-4">
            @if($again)<div class="rounded-lg bg-danger-soft/60 text-danger text-sm px-3 py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
            <x-combobox name="counterparty_id" :label="__('Logistika şirkəti')" :url="route('ajax.lookup', ['counterparties', 'role' => 'logistics'])" :value="$act->counterparty_id" :display="$act->counterparty?->name" :placeholder="__('CRM-dən seçin')"/>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field :label="__('Invoys nömrəsi')" name="logistics_invoice_number"><input name="logistics_invoice_number" value="{{ $f('logistics_invoice_number', $act->logistics_invoice_number) }}" class="input font-mono"></x-field>
                <x-field :label="__('Invoys tarixi')" name="logistics_invoice_date" required><input type="date" name="logistics_invoice_date" value="{{ $f('logistics_invoice_date', $act->docDate()?->toDateString()) }}" max="{{ $today }}" class="input" required></x-field>
            </div>
            <div class="grid grid-cols-[1fr_110px] gap-3">
                <x-field :label="__('Ödənişin məbləği')" name="amount" required><input name="amount" value="{{ $f('amount', (string) (float) $act->amount) }}" inputmode="decimal" class="input font-mono text-right" required></x-field>
                <x-field :label="__('Valyuta')" name="currency" required>
                    @if($act->payments->isNotEmpty())
                        <input type="hidden" name="currency" value="{{ $act->currency }}"><div class="input flex items-center bg-surface-2" aria-readonly="true">{{ $act->currency }}</div>
                    @else
                        <select name="currency" class="input">@foreach(config('glaust.currencies') as $c)<option value="{{ $c }}" @selected($f('currency', $act->currency) === $c)>{{ $c }}</option>@endforeach</select>
                    @endif
                </x-field>
            </div>
            @if($act->payments->isNotEmpty())
                <p class="text-[11px] text-muted">{{ __('Ödənilib:') }} {{ money($act->paid(), $act->currency) }}. {{ __('Ödənişin özünü (məbləğ, hesab, kurs, komissiya) cədvəldəki qələm düyməsi ilə dəyişin.') }}</p>
            @endif
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field :label="__('Akt nömrəsi')" name="act_number"><input name="act_number" value="{{ $f('act_number', $act->act_number) }}" class="input font-mono"></x-field>
                <x-field :label="__('Akt tarixi')" name="act_date"><input type="date" name="act_date" value="{{ $f('act_date', $act->act_date?->toDateString()) }}" max="{{ $today }}" class="input"></x-field>
                <x-field :label="__('Aktın sənədi')" name="act_file" :hint="__('PDF və ya şəkil, istəyə bağlı')" class="sm:col-span-2"><input type="file" name="act_file" accept="application/pdf,image/jpeg,image/png" class="input !h-auto py-2 text-sm"></x-field>
            </div>
            @if($withLogistics->isNotEmpty())
                <x-field :label="__('Hansı fakturanın logistikası')" name="invoice_id">
                    <select name="invoice_id" class="input"><option value="">—</option>@foreach($withLogistics as $inv)<option value="{{ $inv->id }}" @selected((int) $f('invoice_id', $act->invoice_id) === $inv->id)>{{ $inv->number }} · {{ money($inv->logistics_amount, $inv->logistics_currency) }}</option>@endforeach</select>
                </x-field>
            @elseif($act->invoice_id)
                <input type="hidden" name="invoice_id" value="{{ $act->invoice_id }}">
            @endif
        </div>
        <footer class="flex items-center justify-end gap-3 px-6 py-4 border-t border-line">
            <button type="button" class="btn btn-secondary" @click="editOpen = false">{{ __('Bağla') }}</button>
            <button class="btn btn-primary"><x-icon name="check" class="size-4"/> {{ __('Dəyişikliyi saxla') }}</button>
        </footer>
    </form>
</div>
</template>
