<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Deal;
use App\Models\Expense;
use App\Services\BankLedger;
use App\Services\Cbar\CurrencyRates;
use App\Services\ExpenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** TuranBank is offered first in every form and pays the bank fee in manats; a movement can be moved to another account. */
class AccountDefaultsTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    private function account(string $bank, string $name, string $cur): BankAccount
    {
        return BankAccount::create(['name' => $name, 'bank_name' => $bank, 'currency' => $cur, 'opening_balance' => 100000, 'is_active' => true]);
    }

    public function test_turanbank_comes_first_and_pays_the_fee(): void
    {
        [$admin, $inv] = $this->calculated();
        $turan = $this->inTenant($admin, function () {
            $this->account('Kapital Bank', 'Kapital AZN', 'AZN');
            $this->account('Kapital Bank', 'Kapital EUR', 'EUR');
            $this->account('Turan Bank', 'Turan AZN kart', 'AZN');
            $eur = $this->account('Turan Bank', 'Turan EUR', 'EUR');
            $azn = $this->account('TuranBank', 'Turan AZN', 'AZN');
            $list = BankAccount::orderBy('id')->get()->pipe(BankAccount::turanFirst(...));
            $this->assertSame([$azn->id, $eur->id], $list->take(2)->pluck('id')->all(), 'the manat account, then the currencies');
            $this->assertSame('Turan AZN kart', $list[2]->name, 'the card after them');
            $this->assertSame($azn->id, BankAccount::feeDefaultId($list));
            $this->assertNull(BankAccount::feeDefaultId($list->reject(fn ($a) => $a->isTuran())), 'no TuranBank — the payment account, as before');

            return $azn;
        });
        $deal = $this->inTenant($admin, fn () => Deal::find($inv->deal_id));
        $this->actingAs($admin)->get(route('deals.show', [$deal, 'tab' => 'income']))->assertOk()->assertSee("feeDefault: '{$turan->id}'", false);
        $this->get(route('deals.show', [$deal, 'tab' => 'logistics']))->assertOk()->assertSee("feeAccount: '{$turan->id}'", false);
    }

    public function test_a_movement_goes_to_another_account(): void
    {
        [$admin] = $this->calculated();
        $day = today()->subDays(2)->toDateString();
        [$rub, $eur, $tx, $paid] = $this->inTenant($admin, function () use ($day) {
            $rub = $this->account('TuranBank', 'Turan RUB', 'RUB');
            $eur = $this->account('Kapital Bank', 'Kapital EUR', 'EUR');
            $tx = app(BankLedger::class)->record($rub, ['direction' => 'in', 'transaction_date' => $day, 'amount' => 500]);
            $e = app(ExpenseService::class)->save(new Expense, ['expense_date' => $day, 'description' => 'Test', 'amount' => 10, 'currency' => 'RUB', 'status' => 'paid',
                'payment_method' => 'bank', 'paid_at' => $day, 'bank_account_id' => $rub->id]);

            return [$rub, $eur, $tx, BankTransaction::findOrFail($e->bank_transaction_id)];
        });
        $this->actingAs($admin)->get(route('bank.transactions.edit', $tx))->assertOk()->assertSee('name="bank_account_id"', false);
        $this->put(route('bank.transactions.update', $tx), ['direction' => 'in', 'transaction_date' => $day, 'amount' => '500', 'bank_account_id' => $eur->id])->assertSessionHasNoErrors();
        $this->inTenant($admin, function () use ($tx, $rub, $eur, $day) {
            $tx->refresh();
            $rate = app(CurrencyRates::class)->rate('EUR', $day);
            $this->assertSame([$eur->id, 'EUR', round(500 * $rate, 2)], [(int) $tx->bank_account_id, $tx->currency, (float) $tx->cbar_amount_azn]);
            $this->assertSame(100500.0, $eur->fresh()->balance());
            $this->assertSame(99990.0, $rub->fresh()->balance(), 'only the expense is left on the old one');
        });

        // a movement of an expense keeps its account: it is changed in the expense
        $this->get(route('bank.transactions.edit', $paid))->assertOk()->assertSee('hesabı xərcin özündə dəyişin')->assertDontSee('<select name="bank_account_id"', false);
        $this->put(route('bank.transactions.update', $paid), ['direction' => 'out', 'transaction_date' => $day, 'amount' => '10', 'bank_account_id' => $eur->id])->assertSessionHasErrors('bank_account_id');
        $this->assertSame($rub->id, (int) $this->inTenant($admin, fn () => $paid->fresh()->bank_account_id));
    }
}
