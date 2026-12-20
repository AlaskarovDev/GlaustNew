{{-- The pencil of one logistics payment: the pay form filled with it; saving takes the old one back and books the new figures. --}}
@php
    $again = $errors->any() && (int) old('edit_payment') === $p->id;
    $otherFeeCur = $p->feeFromOtherAccount() && $p->fee_account_currency && $p->fee_account_currency !== $p->currency;
    $num = fn ($v) => (string) (float) $v;
    $part = [
        'currency' => $p->currency, 'date' => $p->payment_date->toDateString(), 'account' => (string) $p->bank_account_id, 'amountTouched' => true,
        'amount' => $num((float) $p->amount + ($p->fee_included ? (float) $p->fee_amount : 0)), 'feeIncluded' => (bool) $p->fee_included,
        'bankRate' => $p->currency === 'AZN' && $act->currency !== 'AZN' ? $num($p->bank_rate) : '',
        'bankRateAzn' => $p->currency !== $act->currency && $p->currency !== 'AZN' && (float) $p->bank_rate > 0 ? $num(round((float) $p->cbar_act_rate / (float) $p->bank_rate, 8)) : '',
        'fee' => $num($p->fee_amount), 'feeTouched' => true, 'feeAccount' => $p->feeFromOtherAccount() ? (string) $p->fee_account_id : '',
        'feeByBank' => (bool) $p->fee_bank_rate, 'feeRate' => $p->fee_bank_rate ? $num($p->fee_bank_rate) : '', 'feeOwn' => ! $p->fee_bank_rate,
        'feeOwnVal' => $otherFeeCur && ! $p->fee_bank_rate ? $num($p->fee_account_amount) : '', 'feeOwnTouched' => $otherFeeCur && ! $p->fee_bank_rate,
    ];
    // the balances shown get back what this payment took
    $mine = $accountsData->map(fn ($a) => ['balance' => round($a['balance'] + ((int) $p->bank_account_id === $a['id'] ? $p->totalDebit() : 0)
        + ($p->feeFromOtherAccount() && (int) $p->fee_account_id === $a['id'] ? (float) $p->fee_account_amount : 0), 2)] + $a);
@endphp
<div x-data="{ payOpen: @js($again) }" class="inline-block text-left">
    <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="payOpen = true" title="{{ __('Redaktə et') }}" aria-label="{{ __('Ödənişi redaktə et') }}"><x-icon name="pencil" class="size-4"/></button>
    <template x-teleport="body">
    <div x-cloak x-show="payOpen" class="fixed inset-0 z-[75] grid place-items-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="payOpen = false">
        <div class="absolute inset-0 bg-night/50 backdrop-blur-sm" @click="payOpen = false"></div>
        <form method="POST" action="{{ route('deals.logistics-payments.update', [$deal, $p]) }}" x-show="payOpen" x-transition.opacity data-testid="logistics-payment-edit"
              class="relative w-full max-w-3xl max-h-[92vh] card !shadow-[var(--shadow-pop)] flex flex-col" x-trap.noscroll="payOpen"
              x-data="logisticsPay({ mode: 'pay', currency: @js($act->currency), amount: @js($num($act->remaining() + (float) $p->act_amount)), today: @js($today), accounts: @js($mine), fees: @js($fees), part: @js($part) })">
            @csrf @method('PUT')
            <input type="hidden" name="edit_payment" value="{{ $p->id }}">
            <input type="hidden" name="payment_date" :value="parts[0]?.date || today">
            <header class="flex items-start justify-between gap-4 px-6 py-4 border-b border-line">
                <div><h2 class="text-lg font-semibold">{{ $act->label() }} — {{ __('ödənişi redaktə et') }}</h2><p class="text-xs text-muted">{{ __('Kurslar, komissiya, bank əməliyyatı və komissiya xərci yeni rəqəmlərlə yenidən hesablanır.') }}</p></div>
                <button type="button" class="btn btn-ghost btn-icon" @click="payOpen = false" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-5"/></button>
            </header>
            <div class="overflow-y-auto p-6 space-y-5">
                @if($again)<div class="rounded-lg bg-danger-soft/60 text-danger text-sm px-3 py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
                <x-field :label="__('İstinad / ödəniş tapşırığı №')" name="reference" class="max-w-xs"><input name="reference" value="{{ $p->reference }}" class="input font-mono"></x-field>
                @include('deals._logistics-terms')
            </div>
            <footer class="flex items-center justify-end gap-3 px-6 py-4 border-t border-line">
                <button type="button" class="btn btn-secondary" @click="payOpen = false">{{ __('Bağla') }}</button>
                <button class="btn btn-primary" :disabled="!canSubmit()"><x-icon name="check" class="size-4"/> {{ __('Dəyişikliyi saxla') }}</button>
            </footer>
        </form>
    </div>
    </template>
</div>
