{{-- We pay the seller: amount in the invoice currency, from any account (bank's rate when it differs), bank fee as an expense. --}}
@php
    $list = $deal->supplierPayments;
    // ?edit_sp=<id>: the same form, filled with that payment, saves it again (recalculated) instead of adding one
    $editing = request('edit_sp') && auth()->user()->can('bank.update') ? $list->firstWhere('id', (int) request('edit_sp')) : null;
    $mine = old('direction') === 'out';
    $sellerDue = \App\Support\DealObligations::for($deal)['seller']['due'];
    $payCur = $mine ? old('currency') : ($editing?->currency ?? array_key_first($sellerDue) ?? ($deal->invoices->where('type', 'supplier')->first()?->currency ?? 'EUR'));
    $payAmount = $mine ? old('amount') : ($editing ? (string) (float) $editing->amount : ($sellerDue[$payCur] ?? ''));
    $fees = \App\Models\BankFeeRule::timeline();
    // while editing, the account balances shown get back what this payment took from them
    $accountsData = $accounts->map(fn ($a) => ['id' => $a->id, 'label' => $a->bank_name.' · '.$a->name, 'bank' => \App\Models\BankFeeRule::bankKey($a->bank_name), 'currency' => $a->currency,
        'balance' => round($a->currentBalance() + ($editing && (int) $editing->bank_account_id === $a->id ? (float) $editing->account_amount : 0)
            + ($editing && (int) ($editing->fee_account_id ?? $editing->bank_account_id) === $a->id ? (float) $editing->fee_account_amount : 0), 2)])->values();
    $autoPurpose = $editing && str_starts_with((string) $editing->purpose, 'Sifariş '.$deal->code.' üzrə satıcıya ödəniş: ');
    // the fee as the bank took it, in its account's currency (when that differs from the payment's): the way it is typed unless a bank rate was given
    $feeOwnVal = $mine ? old('fee_account_amount') : ($editing && ! $editing->fee_bank_rate && $editing->feeCurrency() !== $editing->currency ? (string) (float) $editing->fee_account_amount : null);
    $feeOwn = $mine ? old('fee_account_amount') !== null || ! old('fee_bank_rate') : ! $editing?->fee_bank_rate;
    $ed = fn (string $k, $v) => $mine ? old($k, '') : ($editing ? $v : '');
@endphp
@canany(['bank.create', 'bank.update'])
@if($editing || auth()->user()->can('bank.create'))
<section id="sp-form" class="card mb-6" x-data="{ open: {{ ($mine && $errors->any()) || $list->isEmpty() || $editing ? 'true' : 'false' }} }">
    <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4" :class="open && 'border-b border-line'">
        <div>
            <h2 class="text-base font-semibold flex items-center gap-2"><x-icon name="arrow-up-right" class="size-5 text-danger"/> {{ $editing ? __('Satıcıya ödənişi redaktə et') : __('Satıcıya ödəniş') }}</h2>
            <p class="text-xs text-muted">{{ __('Köçürmə tarixinə görə CBAR kursu, bankın kursu və bank komissiyası (həmin tarixdə qüvvədə olan qayda ilə)') }}</p>
        </div>
        @if($editing)
            <a href="{{ route('deals.show', [$deal, 'tab' => 'income']) }}" class="btn btn-secondary btn-sm">{{ __('Redaktədən çıx') }}</a>
        @else
            <button type="button" class="btn btn-secondary btn-sm" @click="open = !open"><span x-text="open ? {{ \Illuminate\Support\Js::from(__('Bağla')) }} : {{ \Illuminate\Support\Js::from(__('Ödəniş et')) }}"></span></button>
        @endif
    </header>
    <form method="POST" action="{{ $editing ? route('deals.supplier-payments.update', [$deal, $editing]) : route('deals.payments.store', $deal) }}" x-show="open" x-collapse class="p-5" @if($list->isNotEmpty() && ! ($mine && $errors->any()) && ! $editing) x-cloak @endif
          x-data="{
            date: @js($mine ? old('payment_date') : ($editing?->payment_date?->toDateString() ?? today()->toDateString())),
            cur: @js($payCur),
            amount: @js((string) $payAmount),
            accounts: @js($accountsData),
            account: @js((string) $ed('bank_account_id', $editing?->bank_account_id)),
            feeAccount: @js((string) $ed('fee_account_id', $editing?->fee_account_id)), accountTouched: @js($mine || $editing),
            feeDefault: @js($editing ? '' : (string) \App\Models\BankAccount::feeDefaultId($accounts)), feeAccountTouched: {{ ($mine && old('fee_account_id')) || (! $mine && $editing?->feeFromOtherAccount()) ? 'true' : 'false' }},
            bankRate: @js((string) $ed('bank_rate', $editing && $editing->currency !== $editing->account_currency ? (float) $editing->bank_rate : '')),
            fee: @js((string) $ed('fee_amount', $editing ? (float) $editing->fee_amount : '')), feeTouched: {{ ($mine && old('fee_amount') !== null) || (! $mine && $editing) ? 'true' : 'false' }},
            feeOwn: @js($feeOwn), feeOwnVal: @js((string) $feeOwnVal), feeOwnTouched: @js($feeOwnVal !== null),
            fees: @js($fees),
            feeByBank: {{ ($mine && old('fee_bank_rate')) || (! $mine && $editing?->fee_bank_rate) ? 'true' : 'false' }}, feeRate: @js((string) $ed('fee_bank_rate', $editing?->fee_bank_rate ? (float) $editing->fee_bank_rate : '')),
            rate: { cur: null, acc: null, fee: null }, loading: false, error: '',
            num(v) { return parseFloat(String(v ?? '').replace(/[\s ]/g, '').replace(',', '.')) || 0; },
            // the first account in the payment's currency: the list starts with TuranBank
            offer() { const m = this.accounts.find(a => a.currency === this.cur); this.account = String((m || this.accounts[0]).id); },
            acc() { return this.accounts.find(a => String(a.id) === String(this.account)); },
            accCur() { return this.acc()?.currency; },
            same() { return this.accCur() === this.cur; },
            async one(c) { if (c === 'AZN') return 1; const d = await glaustApi('/ajax/rate?currency=' + c + '&date=' + encodeURIComponent(this.date)); if (!d.ok) throw new Error(d.message); return d.rate; },
            feeAcct() { return this.accounts.find(a => String(a.id) === String(this.feeAccount)) || this.acc(); },
            feeCur() { return this.feeAcct()?.currency; },
            feeSeparate() { return !!this.feeAcct() && !!this.acc() && String(this.feeAcct().id) !== String(this.acc().id); },
            async load() {
                this.error = ''; this.rate = { cur: null, acc: null, fee: null };
                if (!this.date || !this.accCur()) return;
                this.loading = true;
                try { this.rate = { cur: await this.one(this.cur), acc: await this.one(this.accCur()), fee: this.feeCur() ? await this.one(this.feeCur()) : null }; } catch (e) { this.error = e.message; }
                this.loading = false;
            },
            cross() { return this.rate.cur && this.rate.acc ? this.rate.cur / this.rate.acc : null; },
            appliedRate() { return this.same() ? 1 : this.num(this.bankRate); },
            accCbar() { return this.cross() ? Math.round(this.num(this.amount) * this.cross() * 100) / 100 : null; },
            accBank() { return this.appliedRate() ? Math.round(this.num(this.amount) * this.appliedRate() * 100) / 100 : null; },
            diff() { return this.accCbar() !== null && this.accBank() !== null ? Math.round((this.accBank() - this.accCbar()) * 100) / 100 : null; },
            rule() { return glaustFeeRule(this.fees, this.cur, this.date, this.acc()?.bank); },
            ruleFee() { const r = this.rule(); if (!r) return 0; return Math.round(Math.min(Math.max(this.num(this.amount) * r.percent / 100, r.minimum), r.maximum ?? Infinity) * 100) / 100; },
            // typed in the fee account's own currency (the manats the bank took), when it differs from the payment's
            feeOwnMode() { return this.feeOwn && !!this.feeCur() && this.feeCur() !== this.cur; },
            feeOwnTyped() { return this.feeOwnMode() && this.feeOwnTouched; },
            feeConv() { return this.feeSeparate() ? (this.rate.cur && this.rate.fee ? this.rate.cur / this.rate.fee : null) : (this.appliedRate() || null); },
            feeValue() {
                if (this.feeOwnTyped()) return this.feeConv() ? Math.round(this.num(this.feeOwnVal) / this.feeConv() * 100) / 100 : 0;
                return this.feeTouched ? this.num(this.fee) : this.ruleFee();
            },
            feeReset() { this.feeTouched = false; this.fee = ''; this.feeOwnTouched = false; this.feeOwnVal = ''; },
            feeIn(own) {   // switching the currency it is typed in takes the figure along
                if (own === this.feeOwn) return;
                if (!own && this.feeOwnTouched) { this.fee = String(this.feeValue()); this.feeTouched = true; }
                this.feeOwnTouched = false; this.feeOwnVal = ''; this.feeByBank = false; this.feeOwn = own;
            },
            // the fee in the currency of the account it comes off: the payment account at the bank's rate, another one at CBAR
            feeAcc() {
                if (this.feeOwnTyped()) return this.num(this.feeOwnVal);
                if (!this.feeSeparate()) return this.appliedRate() ? Math.round(this.feeValue() * this.appliedRate() * 100) / 100 : null;
                if (this.feeBankMode()) return this.num(this.feeRate) ? Math.round(this.feeValue() * this.num(this.feeRate) * 100) / 100 : null;
                return this.feeCbar();
            },
            feeCbar() { return this.rate.cur && this.rate.fee ? Math.round(this.feeValue() * this.rate.cur / this.rate.fee * 100) / 100 : null; },
            feeConvertible() { return this.feeSeparate() && this.feeCur() !== this.cur; },
            feeBankMode() { return this.feeConvertible() && this.feeByBank && !this.feeOwnMode(); },
            feeDiff() {   // + paid more than at CBAR, in the fee account's currency
                if (!this.feeBankMode() || this.feeAcc() === null || this.feeCbar() === null) return null;
                return Math.round((this.feeAcc() - this.feeCbar()) * 100) / 100;
            },
            total() { if (this.accBank() === null) return null; if (this.feeSeparate()) return this.accBank(); return this.feeAcc() !== null ? Math.round((this.accBank() + this.feeAcc()) * 100) / 100 : null; },
            fmt: (v) => glaustFmt.fmt(v, 2), rf: (v) => glaustFmt.fmtRate(v),
          }" x-init="if (!account && accounts.length) offer(); load(); $watch('date', () => load()); $watch('cur', () => { if (!accountTouched && accounts.length) offer(); load(); }); $watch('account', () => { if (!feeAccountTouched && !feeDefault) feeAccount = account; load(); }); $watch('feeAccount', () => load()); if (!feeAccount) feeAccount = feeDefault || account; $watch('amount', () => { if (!feeTouched) fee = ''; }); $watch('feeCur()', () => { feeOwnTouched = false; feeOwnVal = ''; })">
        @csrf @if($editing) @method('PUT') @endif
        <input type="hidden" name="direction" value="out">
        <div class="grid xl:grid-cols-[minmax(0,1fr)_400px] gap-6">
            <div class="space-y-5 min-w-0">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <span class="field-label">{{ __('Kimə') }}</span>
                        <div class="input flex items-center gap-2 bg-surface-2 text-ink" aria-readonly="true"><x-icon name="building" class="size-4 text-muted shrink-0"/><span class="truncate">{{ $deal->supplier?->name ?? __('Satıcı seçilməyib') }}</span></div>
                        <p class="text-[11px] text-muted mt-1">{{ __('Satıcı tərəf — avtomatik') }}</p>
                    </div>
                    <x-field :label="__('Köçürmə tarixi')" name="payment_date" required><input type="date" name="payment_date" x-model="date" max="{{ today()->toDateString() }}" class="input @error('payment_date') is-invalid @enderror" required></x-field>
                    <x-field :label="__('Ödəniş valyutası')" name="currency" required>
                        <select name="currency" x-model="cur" class="input">@foreach(config('glaust.currencies') as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select>
                    </x-field>
                    <x-field :label="__('Məbləğ')" name="amount" required>
                        <input name="amount" x-model="amount" inputmode="decimal" class="input font-mono text-right @error('amount') is-invalid @enderror" required>
                        @if($sellerDue)<p class="text-[11px] text-muted mt-1">{{ __('Qalıq borc:') }} {{ collect($sellerDue)->map(fn ($v, $c) => money($v, $c))->implode(' · ') }}</p>@endif
                    </x-field>
                </div>
                <div class="grid md:grid-cols-2 gap-4">
                    <x-field :label="__('Silinəcək bank hesabımız')" name="bank_account_id" required>
                        <select name="bank_account_id" x-model="account" @change="accountTouched = true" class="input @error('bank_account_id') is-invalid @enderror" required>
                            <template x-for="a in accounts" :key="a.id"><option :value="String(a.id)" x-text="a.label + ' (' + a.currency + ')'"></option></template>
                        </select>
                        <p class="text-[11px] mt-1" x-show="acc() && total() !== null" :class="acc() && acc().balance - total() < 0 ? 'text-danger' : 'text-muted'">
                            {{ __('Qalıq:') }} <span class="font-mono" x-text="acc() && fmt(acc().balance)"></span> → <span class="font-mono" x-text="acc() && total() !== null && fmt(acc().balance - total())"></span> <span x-text="accCur()"></span></p>
                    </x-field>
                    <div class="grid grid-cols-2 gap-4">
                        <x-field :label="__('İstinad / ödəniş tapşırığı №')" name="reference"><input name="reference" value="{{ $ed('reference', $editing?->reference) }}" class="input font-mono"></x-field>
                        <x-field :label="__('Təyinat')" name="purpose"><input name="purpose" value="{{ $ed('purpose', $autoPurpose ? '' : $editing?->purpose) }}" placeholder="{{ __('Sifariş :v1 üzrə ödəniş', ['v1' => $deal->code]) }}" class="input"></x-field>
                    </div>
                </div>
            </div>

            {{-- CBAR vs bank, fee, total debit --}}
            <div class="rounded-xl border border-line overflow-hidden self-start">
                <div class="px-4 py-3 bg-surface-2/60 border-b border-line">
                    <div class="text-xs text-muted">{{ __('CBAR kursu ·') }} <span x-text="date ? date.split('-').reverse().join('.') : '—'"></span></div>
                    <div class="font-mono font-semibold mt-0.5"><span x-show="loading" class="text-faint">{{ __('yüklənir…') }}</span>
                        <span x-show="!loading && cross() && !same()">1 <span x-text="cur"></span> = <span x-text="rf(cross())"></span> <span x-text="accCur()"></span></span>
                        <span x-show="!loading && same()" class="font-sans text-sm font-normal text-muted">{{ __('Hesab') }} <span x-text="cur"></span> {{ __('valyutasındadır — çevirmə yoxdur') }}</span></div>
                    <div class="text-[11px] text-danger" x-show="error" x-text="error"></div>
                </div>
                <dl class="px-4 py-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3" x-show="!same()"><dt class="text-muted">{{ __('CBAR ilə hesabdan') }}</dt><dd class="font-mono" x-text="accCbar() !== null ? fmt(accCbar()) + ' ' + accCur() : '—'"></dd></div>
                </dl>
                <div class="px-4 pb-3" x-show="accCur() && !same()">
                    <label class="field-label" for="sp-rate">{{ __('Bankın kursu: 1') }} <span x-text="cur"></span> = ? <span x-text="accCur()"></span> <span class="text-danger">*</span></label>
                    <input id="sp-rate" name="bank_rate" x-model="bankRate" :disabled="same()" inputmode="decimal" :placeholder="cross() ? rf(cross()) : ''" class="input font-mono text-right @error('bank_rate') is-invalid @enderror">
                    @error('bank_rate')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <dl class="px-4 py-3 border-t border-line space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Ödəniş (bank kursu ilə)') }}</dt><dd class="font-mono" x-text="accBank() !== null ? fmt(accBank()) + ' ' + accCur() : '—'"></dd></div>
                    <div class="flex justify-between gap-3" x-show="!same() && diff() !== null"><dt class="text-muted">{{ __('CBAR ilə fərq') }}</dt>
                        <dd class="font-mono" :class="diff() > 0 ? 'text-danger' : (diff() < 0 ? 'text-success' : '')" x-text="(diff() > 0 ? '−' : (diff() < 0 ? '+' : '')) + fmt(Math.abs(diff())) + ' ' + accCur()"></dd></div>
                </dl>
                <div class="px-4 py-3 border-t border-line space-y-1.5">
                    <div class="flex items-end justify-between gap-3">
                        <label class="field-label" :for="feeOwnMode() ? 'sp-fee-own' : 'sp-fee'">{{ __('Bank komissiyası (') }}<span x-text="feeOwnMode() ? feeCur() : cur"></span>)</label>
                        {{-- the fee's account is in another currency: typed in either of the two --}}
                        <div class="flex gap-0.5 p-0.5 mb-1 rounded-lg bg-surface-2 border border-line" x-show="feeCur() && feeCur() !== cur" role="radiogroup" aria-label="{{ __('Komissiyanın yazıldığı valyuta') }}" data-testid="fee-currency">
                            <button type="button" class="h-7 px-2.5 rounded-md text-xs font-medium" :class="!feeOwn ? 'bg-surface shadow-sm text-ink' : 'text-muted'" :aria-pressed="!feeOwn" @click="feeIn(false)" x-text="cur"></button>
                            <button type="button" class="h-7 px-2.5 rounded-md text-xs font-medium" :class="feeOwn ? 'bg-surface shadow-sm text-ink' : 'text-muted'" :aria-pressed="feeOwn" @click="feeIn(true)" x-text="feeCur()"></button>
                        </div>
                    </div>
                    <input id="sp-fee" name="fee_amount" x-show="!feeOwnMode()" :value="feeOwnTyped() ? feeValue() : (feeTouched ? fee : (ruleFee() || ''))" @input="fee = $event.target.value; feeTouched = true" inputmode="decimal" class="input font-mono text-right">
                    <input id="sp-fee-own" x-show="feeOwnMode()" :name="feeOwnTyped() ? 'fee_account_amount' : null" :value="feeOwnTouched ? feeOwnVal : (feeAcc() || '')" @input="feeOwnVal = $event.target.value; feeOwnTouched = true" inputmode="decimal" class="input font-mono text-right @error('fee_account_amount') is-invalid @enderror">
                    <p class="text-[11px] text-muted" x-show="rule()">{{ __('Qayda:') }} <span x-text="rule() && String(rule().percent).replace('.', ',')"></span>{{ __('% — ən az') }} <span x-text="rule() && rule().minimum"></span>{{ __(', ən çox') }} <span x-text="rule() && (rule().maximum ?? '—')"></span> <span x-text="cur"></span>
                        <button type="button" class="underline ml-1" x-show="feeTouched || feeOwnTouched" @click="feeReset()">{{ __('qaydaya qaytar') }}</button></p>
                    <label class="field-label pt-2" for="sp-fee-account">{{ __('Komissiya hansı hesabdan ödənilsin') }}</label>
                    <select id="sp-fee-account" name="fee_account_id" x-model="feeAccount" @change="feeAccountTouched = true" class="input @error('fee_account_id') is-invalid @enderror">
                        <template x-for="a in accounts" :key="a.id"><option :value="String(a.id)" x-text="a.label + ' (' + a.currency + ')'"></option></template>
                    </select>
                    @error('fee_account_id')<p class="field-error">{{ $message }}</p>@enderror
                    {{-- the fee off an account in another currency: at CBAR, or at the bank's rate typed for it --}}
                    <div class="flex gap-1 p-1 rounded-lg bg-surface-2 border border-line" x-show="feeConvertible() && !feeOwnMode()">
                        <button type="button" class="flex-1 h-8 rounded-md text-xs font-medium" :class="!feeByBank ? 'bg-surface shadow-sm text-ink' : 'text-muted'" @click="feeByBank = false">{{ __('CBAR kursu ilə') }}</button>
                        <button type="button" class="flex-1 h-8 rounded-md text-xs font-medium" :class="feeByBank ? 'bg-surface shadow-sm text-ink' : 'text-muted'" @click="feeByBank = true; $nextTick(() => $refs.feeRate?.focus())">{{ __('Bank kursu ilə hesabla') }}</button>
                    </div>
                    <template x-if="feeBankMode()">
                        <div class="space-y-1">
                            <label class="field-label" for="sp-fee-rate">{{ __('Komissiya üçün bankın kursu: 1') }} <span x-text="cur"></span> = ? <span x-text="feeCur()"></span> <span class="text-danger">*</span></label>
                            <input id="sp-fee-rate" x-ref="feeRate" name="fee_bank_rate" x-model="feeRate" inputmode="decimal" :placeholder="rate.cur && rate.fee ? rf(rate.cur / rate.fee) : ''" class="input font-mono text-right @error('fee_bank_rate') is-invalid @enderror" required>
                            @error('fee_bank_rate')<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                    </template>
                    <p class="text-[11px] text-muted" x-show="feeOwnMode() && feeValue()">= <span class="font-mono font-medium text-ink" x-text="fmt(feeValue()) + ' ' + cur"></span>
                        <span x-show="feeSeparate()">{{ __('— ödəniş tarixinin CBAR kursları ilə') }} (1 <span x-text="cur"></span> = <span x-text="rate.cur && rate.fee ? rf(rate.cur / rate.fee) : '—'"></span> <span x-text="feeCur()"></span>)</span></p>
                    <p class="text-[11px] text-muted" x-show="!feeOwnMode() && feeAcc() && (feeSeparate() ? feeCur() !== cur : !same())">= <span class="font-mono font-medium text-ink" x-text="fmt(feeAcc()) + ' ' + feeCur()"></span>
                        <span x-show="feeSeparate() && !feeBankMode()">{{ __('— ödəniş tarixinin CBAR kursları ilə') }} (1 <span x-text="cur"></span> = <span x-text="rate.cur && rate.fee ? rf(rate.cur / rate.fee) : '—'"></span> <span x-text="feeCur()"></span>)</span>
                        <span x-show="feeBankMode()">{{ __('— bankın kursu ilə') }} · CBAR: <span class="font-mono" x-text="feeCbar() !== null ? fmt(feeCbar()) + ' ' + feeCur() : '—'"></span>
                            <span class="font-mono" x-show="feeDiff()" :class="feeDiff() > 0 ? 'text-danger' : 'text-success'" x-text="'(' + (feeDiff() > 0 ? '−' : '+') + fmt(Math.abs(feeDiff())) + ' ' + feeCur() + ')'"></span></span></p>
                    <p class="text-[11px] text-muted">{{ __('«Xərclər»də «Bank komissiyası» kimi yazılır.') }}</p>
                </div>
                <div class="px-4 py-3 border-t border-line bg-surface-2/60 space-y-1.5">
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="text-sm font-semibold" x-text="feeSeparate() ? {{ \Illuminate\Support\Js::from(__('Ödəniş hesabından silinəcək')) }} : {{ \Illuminate\Support\Js::from(__('Hesabdan cəmi silinəcək')) }}"></span>
                        <span class="font-mono text-lg font-semibold" x-text="total() !== null ? fmt(total()) + ' ' + accCur() : '—'"></span>
                    </div>
                    <div class="flex items-baseline justify-between gap-3" x-show="feeSeparate()">
                        <span class="text-sm">{{ __('Komissiya hesabından silinəcək') }} <span class="text-xs text-muted" x-text="feeAcct() ? '· ' + feeAcct().label : ''"></span></span>
                        <span class="font-mono font-semibold" x-text="feeAcc() !== null ? fmt(feeAcc()) + ' ' + feeCur() : '—'"></span>
                    </div>
                </div>
                <div class="p-4">
                    <button class="btn btn-primary w-full" :disabled="total() === null || feeAcc() === null || !num(amount)"><x-icon name="check" class="size-4"/> {{ $editing ? __('Dəyişikliyi saxla') : __('Ödənişi icra et') }}</button>
                    @if($editing)<p class="text-[11px] text-muted mt-2">{{ __('Kurslar, komissiya, bank əməliyyatı və komissiya xərci yeni rəqəmlərlə yenidən hesablanır.') }}</p>@endif
                </div>
            </div>
        </div>
    </form>
</section>
@endif
@endcanany
