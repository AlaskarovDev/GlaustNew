<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\Category;
use App\Models\Deal;
use App\Models\Expense;
use App\Models\LogisticsAct;
use App\Models\LogisticsPayment;
use App\Models\Reminder;
use App\Services\Cbar\CurrencyRates;
use App\Services\Cbar\RateUnavailable;
use App\Support\Finance\BankFee;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Logistika aktı and its payment. The act is valued at the CBAR rates of its date in AZN, RUB and
 * EUR; it is paid today or later (a reminder for the planned day), in one or more parts — each part
 * a share of the act, in its own currency, from an account in that currency, at the bank's rate,
 * with the bank's fee added on top and booked as a "Bank komissiyası" expense.
 */
class LogisticsService
{
    public function __construct(private BankLedger $ledger, private CurrencyRates $rates, private ExpenseService $expenses) {}

    /** $d: the logistics invoice (its date values the amount at CBAR), the act if any; paid on $payDate when $parts are given. */
    public function createAct(Deal $deal, array $d, array $parts = [], ?string $payDate = null): LogisticsAct
    {
        $valueDate = $d['logistics_invoice_date'] ?? $d['act_date'];
        $rate = fn (string $cur) => $this->rate($cur, $valueDate, isset($d['logistics_invoice_date']) ? 'logistics_invoice_date' : 'act_date');
        $cbar = $rate($d['currency']);
        $rub = $rate('RUB');
        $eur = $rate('EUR');
        $amount = round((float) $d['amount'], 2);
        $later = ($d['payment_plan'] ?? 'later') === 'later';

        return DB::transaction(function () use ($deal, $d, $parts, $cbar, $rub, $eur, $amount, $later, $payDate, $valueDate) {
            $act = LogisticsAct::create([
                'deal_id' => $deal->id, 'invoice_id' => $d['invoice_id'] ?? null, 'counterparty_id' => $d['counterparty_id'] ?? null,
                'act_number' => $d['act_number'] ?? null, 'act_date' => $d['act_date'] ?? null, 'currency' => $d['currency'], 'amount' => $amount,
                'cbar_rate' => $cbar, 'cbar_rub' => $rub, 'cbar_eur' => $eur,
                'amount_azn' => round($amount * $cbar, 2), 'amount_rub' => round($amount * $cbar / $rub, 2), 'amount_eur' => round($amount * $cbar / $eur, 2),
                'logistics_invoice_number' => $d['logistics_invoice_number'] ?? null, 'logistics_invoice_date' => $valueDate,
                'payment_plan' => $later ? 'later' : 'today', 'planned_date' => $later ? ($d['planned_date'] ?? null) : null,
                'notes' => $d['notes'] ?? null, 'created_by' => auth()->id(),
            ]);
            if ($later && ! empty($d['remind']) && $act->planned_date) {
                $this->remind($act);
            }
            if (! $later && $parts) {
                $this->pay($act, $parts, $payDate ?? today()->toDateString(), $d['reference'] ?? null);
            }

            return $act->fresh();
        });
    }

    /**
     * @param  list<array{act_amount: float|string, currency: string, bank_account_id: int, bank_rate?: float|string|null, fee_amount?: float|string|null, payment_date?: string|null}>  $parts
     *         each part may carry its own payment date (rates and fee of that day); $date is the default
     */
    public function pay(LogisticsAct $act, array $parts, string $date, ?string $reference = null): array
    {
        $act->loadMissing('payments', 'deal', 'counterparty');
        // The bank's rate typed as "1 RUB = ? AZN" (as the bank gives it): the act currency goes through
        // CBAR of the part's date (1 EUR = CBAR EUR in AZN ÷ AZN per RUB).
        foreach ($parts as $i => &$p) {
            if (! empty($p['bank_rate_azn']) && $p['currency'] !== $act->currency && $p['currency'] !== 'AZN') {
                $p['bank_rate'] = $this->rate($act->currency, ! empty($p['payment_date']) ? $p['payment_date'] : $date, "parts.$i.payment_date") / (float) $p['bank_rate_azn'];
            }
        }
        unset($p);
        // A part given as an amount in its own currency settles amount / bank rate of the act.
        foreach ($parts as $i => &$p) {
            if ((! isset($p['act_amount']) || $p['act_amount'] === null) && isset($p['amount'])) {
                $same = $p['currency'] === $act->currency;
                if (! $same && empty($p['bank_rate'])) {
                    throw ValidationException::withMessages(["parts.$i.bank_rate" => ($i + 1).__('-ci hissə: bankın kursunu daxil edin (1 :v1 = ? :v2).', ['v1' => $act->currency, 'v2' => $p['currency']])]);
                }
                $paid = round((float) $p['amount'], 2);
                if (! empty($p['fee_included'])) {
                    // the amount already includes the bank fee: the carrier gets the amount minus the fee
                    // (the fee as typed, else by the bank's rule on the amount)
                    if (! empty($p['fee_account_id']) && (int) $p['fee_account_id'] !== (int) $p['bank_account_id']) {
                        throw ValidationException::withMessages(["parts.$i.fee_account_id" => ($i + 1).__('-ci hissə: komissiya məbləğə daxildirsə, eyni hesabdan ödənilir.')]);
                    }
                    if (! isset($p['fee_amount']) || $p['fee_amount'] === null || $p['fee_amount'] === '') {
                        $d = ! empty($p['payment_date']) ? $p['payment_date'] : $date;
                        $p['fee_amount'] = BankFee::for($p['currency'], $paid, $this->rate($p['currency'], $d, "parts.$i.payment_date"), $this->rate('EUR', $d, "parts.$i.payment_date"), $d, BankAccount::find($p['bank_account_id'])?->bank_name)['amount'] ?? 0.0;
                    }
                    $paid = round($paid - (float) $p['fee_amount'], 2);
                    if ($paid <= 0) {
                        throw ValidationException::withMessages(["parts.$i.fee_amount" => ($i + 1).__('-ci hissə: komissiya ödənilən məbləğdən çox ola bilməz.')]);
                    }
                }
                $p['act_amount'] = round($paid / ($same ? 1 : (float) $p['bank_rate']), 2);
                $p['paid'] = $paid;
            }
        }
        unset($p);
        $total = round(array_sum(array_map(fn ($p) => (float) $p['act_amount'], $parts)), 2);
        if ($total <= 0) {
            throw ValidationException::withMessages(['parts' => __('Ödəniş hissələrinin məbləğini daxil edin.')]);
        }
        if ($total > $act->remaining() + 0.05) {
            throw ValidationException::withMessages(['parts' => __('Hissələrin cəmi (').money($total, $act->currency).__(') aktın qalığından (').money($act->remaining(), $act->currency).__(') çoxdur.')]);
        }

        return DB::transaction(function () use ($act, $parts, $date, $reference) {
            $out = [];
            foreach (array_values($parts) as $i => $p) {
                $partDate = ! empty($p['payment_date']) ? $p['payment_date'] : $date;
                $cbarAct = $this->rate($act->currency, $partDate, "parts.$i.payment_date");
                $eur = $this->rate('EUR', $partDate, "parts.$i.payment_date");
                $account = BankAccount::findOrFail($p['bank_account_id']);
                $cur = $p['currency'];
                if ($account->currency !== $cur) {
                    throw ValidationException::withMessages(["parts.$i.bank_account_id" => ($i + 1).__('-ci hissə: hesab :v1, ödəniş :v2 — :v3 hesabı seçin.', ['v1' => $account->currency, 'v2' => $cur, 'v3' => $cur])]);
                }
                $share = round((float) $p['act_amount'], 2);
                $cbar = $this->rate($cur, $partDate, "parts.$i.payment_date");
                $same = $cur === $act->currency;
                if (! $same && empty($p['bank_rate'])) {
                    throw ValidationException::withMessages(["parts.$i.bank_rate" => ($i + 1).__('-ci hissə: bankın kursunu daxil edin (1 :v1 = ? :v2).', ['v1' => $act->currency, 'v2' => $cur])]);
                }
                $cross = $cbarAct / $cbar;
                $bankRate = $same ? 1.0 : (float) $p['bank_rate'];
                $amount = isset($p['paid']) ? $p['paid'] : round($share * $bankRate, 2); // what actually left the account
                $amountCbar = round($share * $cross, 2);
                $rule = BankFee::for($cur, $amount, $cbar, $eur, $partDate, $account->bank_name);
                $fee = isset($p['fee_amount']) && $p['fee_amount'] !== null && $p['fee_amount'] !== '' ? round((float) $p['fee_amount'], 2) : ($rule['amount'] ?? 0.0);

                // the fee (in the part's currency) off the part's account, or off any other account: converted at
                // CBAR of the day, or at the bank's rate typed for it ("Bank kursu ilə hesabla")
                $feeAccount = ! empty($p['fee_account_id']) ? BankAccount::findOrFail($p['fee_account_id']) : $account;
                $feeAccAmount = $fee;
                $feeBankRate = null;
                $feeDiffAzn = null;
                $feeAzn = round($fee * $cbar, 2);
                if ($feeAccount->id !== $account->id && $feeAccount->currency !== $cur) {
                    $feeAccRate = $this->rate($feeAccount->currency, $partDate, "parts.$i.fee_account_id");
                    $feeAccCbar = round($fee * $cbar / $feeAccRate, 2);
                    if (isset($p['fee_account_amount'])) {   // typed as the bank took it, in the fee account's currency
                        $feeAccAmount = round((float) $p['fee_account_amount'], 2);
                        $fee = BankFee::fromAccount($feeAccAmount, $cbar / $feeAccRate, isset($p['fee_amount']) ? (float) $p['fee_amount'] : null);
                    } elseif (! empty($p['fee_bank_rate'])) {
                        $feeBankRate = (float) $p['fee_bank_rate'];
                        $feeAccAmount = round($fee * $feeBankRate, 2);
                        $feeDiffAzn = round(($feeAccAmount - $feeAccCbar) * $feeAccRate, 2);
                    } else {
                        $feeAccAmount = $feeAccCbar;
                    }
                    $feeAzn = round($feeAccAmount * $feeAccRate, 2);   // what the fee really cost, in AZN
                }

                $tx = $this->ledger->record($account, [
                    'direction' => 'out', 'transaction_date' => $partDate, 'amount' => $amount,
                    'counterparty_id' => $act->counterparty_id, 'project_id' => $act->deal->project_id, 'deal_id' => $act->deal_id,
                    'purpose' => 'Logistika ('.($act->logistics_invoice_number ? 'invoys '.$act->logistics_invoice_number : 'akt '.$act->act_number).', '.$act->deal->code.'): '.number_format($share, 2, '.', ' ').' '.$act->currency,
                    'reference' => $reference,
                ]);
                $feeExpense = null;
                if ($feeAccAmount > 0) {
                    $category = Category::firstOrCreate(['scope' => 'expense', 'name' => SupplierPaymentService::FEE_CATEGORY], ['color' => '#64748b']);
                    $feeExpense = $this->expenses->save(new Expense, [
                        'expense_date' => $partDate, 'category_id' => $category->id,
                        'description' => 'Bank komissiyası: logistika '.($act->logistics_invoice_number ? 'invoysu '.$act->logistics_invoice_number : 'aktı '.$act->act_number).', köçürmə '.number_format($amount, 2, '.', ' ').' '.$cur,
                        'amount' => $feeAccAmount, 'currency' => $feeAccount->currency, 'counterparty_id' => null, 'project_id' => $act->deal->project_id, 'deal_id' => $act->deal_id,
                        'status' => 'paid', 'payment_method' => 'bank', 'paid_at' => $partDate, 'bank_account_id' => $feeAccount->id, 'reference' => $reference,
                    ]);
                }
                $out[] = LogisticsPayment::create([
                    'logistics_act_id' => $act->id, 'deal_id' => $act->deal_id, 'payment_date' => $partDate,
                    'act_amount' => $share, 'currency' => $cur, 'cbar_act_rate' => $cbarAct, 'cbar_rate' => $cbar, 'cbar_cross' => $cross, 'bank_rate' => $bankRate,
                    'amount_cbar' => $amountCbar, 'amount' => $amount, 'difference' => round($amount - $amountCbar, 2), 'difference_azn' => round(($amount - $amountCbar) * $cbar, 2),
                    'fee_percent' => $rule['percent'] ?? null, 'fee_minimum' => $rule['minimum'] ?? null, 'fee_maximum' => $rule['maximum'] ?? null,
                    'fee_amount' => $fee, 'fee_included' => ! empty($p['fee_included']), 'fee_azn' => $feeAzn, 'fee_eur' => round($fee * $cbar / $eur, 2),
                    'fee_account_id' => $feeAccount->id, 'fee_account_currency' => $feeAccount->currency, 'fee_account_amount' => $feeAccAmount,
                    'fee_bank_rate' => $feeBankRate, 'fee_difference_azn' => $feeDiffAzn,
                    'bank_account_id' => $account->id, 'transaction_id' => $tx->id, 'fee_expense_id' => $feeExpense?->id,
                    'reference' => $reference, 'created_by' => auth()->id(),
                ]);
            }
            if ($act->reminder_id && $act->fresh()->remaining() <= 0) {
                Reminder::whereKey($act->reminder_id)->whereNull('read_at')->update(['read_at' => now()]);
            }

            return $out;
        });
    }

    public function remind(LogisticsAct $act): Reminder
    {
        $act->loadMissing('deal');
        $r = Reminder::firstOrCreate(['dedupe_key' => 'logistics-act:'.$act->id.':'.$act->planned_date->toDateString()], [
            'user_id' => auth()->id(), 'source' => 'logistics_payment',
            'title' => 'Logistika ödənişi: '.($act->logistics_invoice_number ? 'invoys '.$act->logistics_invoice_number : 'akt '.$act->act_number), 'body' => money($act->amount, $act->currency).' · Sifariş '.$act->deal->code,
            'url' => route('deals.show', [$act->deal_id, 'tab' => 'logistics'], false), 'remindable_type' => 'logistics_act', 'remindable_id' => $act->id,
            'remind_at' => $act->planned_date->copy()->setTime(9, 0),
        ]);
        $act->update(['reminder_id' => $r->id]);

        return $r;
    }

    /**
     * Edits the invoice itself: valued again at CBAR of its date. Payments keep their figures; the carrier and the number
     * follow on their bank movements. With payments the currency stays and the amount cannot go below what is paid.
     */
    public function updateAct(LogisticsAct $act, array $d): LogisticsAct
    {
        $act->load('payments', 'reminder');
        $amount = round((float) $d['amount'], 2);
        if ($act->payments->isNotEmpty() && $d['currency'] !== $act->currency) {
            throw ValidationException::withMessages(['currency' => __('Ödənişi olan invoysun valyutası dəyişmir — əvvəlcə ödənişi ləğv edin.')]);
        }
        if ($amount < $act->paid() - 0.05) {
            throw ValidationException::withMessages(['amount' => __('Məbləğ ödənilmiş məbləğdən (:v1) az ola bilməz — əvvəlcə ödənişi dəyişin.', ['v1' => money($act->paid(), $act->currency)])]);
        }
        $date = $d['logistics_invoice_date'];
        $cbar = $this->rate($d['currency'], $date, 'logistics_invoice_date');
        $rub = $this->rate('RUB', $date, 'logistics_invoice_date');
        $eur = $this->rate('EUR', $date, 'logistics_invoice_date');

        return DB::transaction(function () use ($act, $d, $amount, $date, $cbar, $rub, $eur) {
            $name = fn (LogisticsAct $a) => $a->logistics_invoice_number ? ['invoys '.$a->logistics_invoice_number, 'invoysu '.$a->logistics_invoice_number] : ['akt '.$a->act_number, 'aktı '.$a->act_number];
            $old = $name($act);
            $act->update([
                'counterparty_id' => $d['counterparty_id'] ?? null, 'invoice_id' => $d['invoice_id'] ?? null,
                'logistics_invoice_number' => $d['logistics_invoice_number'] ?? null, 'logistics_invoice_date' => $date,
                'act_number' => $d['act_number'] ?? null, 'act_date' => $d['act_date'] ?? null, 'currency' => $d['currency'], 'amount' => $amount,
                'cbar_rate' => $cbar, 'cbar_rub' => $rub, 'cbar_eur' => $eur,
                'amount_azn' => round($amount * $cbar, 2), 'amount_rub' => round($amount * $cbar / $rub, 2), 'amount_eur' => round($amount * $cbar / $eur, 2),
            ]);
            $new = $name($act);
            $text = fn (?string $s) => str_replace(['('.$old[0].',', 'logistika '.$old[1].','], ['('.$new[0].',', 'logistika '.$new[1].','], (string) $s);
            foreach ($act->payments as $p) {
                $p->transaction?->update(['counterparty_id' => $act->counterparty_id, 'purpose' => $text($p->transaction->purpose)]);
                if ($e = $p->feeExpense) {
                    $e->update(['description' => $text($e->description)]);
                    $e->transaction?->update(['purpose' => $text($e->transaction->purpose)]);
                }
            }
            if ($act->reminder) {
                $act->reminder->update(['title' => 'Logistika ödənişi: '.$new[0], 'body' => money($act->amount, $act->currency).' · Sifariş '.$act->deal->code]);
            }

            return $act->fresh();
        });
    }

    /** Edits a payment: the old one is reversed and the new figures booked together, so a failed check leaves it untouched. */
    public function updatePayment(LogisticsPayment $p, array $parts, string $date, ?string $reference = null): array
    {
        if (Deal::linked($p->reference)) {
            throw ValidationException::withMessages(['parts' => __('Bu ödəniş bank çıxarışındakı əməliyyata bağlıdır, dəyişdirilə bilməz.')]);
        }

        return DB::transaction(function () use ($p, $parts, $date, $reference) {
            $this->deletePayment($p);

            return $this->pay($p->act->fresh(), $parts, $date, $reference);
        });
    }

    public function deletePayment(LogisticsPayment $p): void
    {
        DB::transaction(function () use ($p) {
            if (! Deal::linked($p->reference)) {   // a bank operation of the statement stays: only the link goes
                $p->transaction?->delete();
            }
            if ($p->feeExpense) {
                $this->expenses->delete($p->feeExpense);
            }
            $p->delete();
        });
    }

    public function deleteAct(LogisticsAct $act): void
    {
        DB::transaction(function () use ($act) {
            $act->payments->each(fn ($p) => $this->deletePayment($p));
            $act->reminder?->delete();
            $act->delete();
        });
    }

    private function rate(string $cur, string $date, string $field): float
    {
        try {
            return $this->rates->rate($cur, $date);
        } catch (RateUnavailable $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
