<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\CurrencyExchange;
use App\Services\Cbar\CurrencyRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Valyuta alış-satışı: a conversion corrected — booked again on the same record, its old movements gone. */
class CurrencyExchangeEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_conversion_can_be_edited(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        $day = today()->subDays(3)->toDateString();
        [$azn, $eur] = $this->inTenant($admin, fn () => [
            BankAccount::create(['name' => 'AZN', 'bank_name' => 'Bank', 'currency' => 'AZN', 'opening_balance' => 100000, 'is_active' => true]),
            BankAccount::create(['name' => 'EUR', 'bank_name' => 'Bank', 'currency' => 'EUR', 'opening_balance' => 0, 'is_active' => true]),
        ]);
        $this->actingAs($admin);
        $base = ['exchange_date' => $day, 'direction' => 'buy', 'currency' => 'EUR', 'counter_currency' => 'AZN', 'from_account_id' => $azn->id, 'to_account_id' => $eur->id];
        $this->post(route('bank.exchanges.store'), $base + ['amount' => '1000', 'bank_rate' => '1,95'])->assertSessionHasNoErrors();
        $x = $this->inTenant($admin, fn () => CurrencyExchange::firstOrFail());

        $this->get(route('bank.exchanges.edit', $x))->assertOk()->assertSee('Əməliyyatı redaktə edirsiniz')->assertSee('Dəyişikliyi saxla');
        $this->put(route('bank.exchanges.update', $x), $base + ['amount' => '2000', 'bank_rate' => '1,90', 'reference' => 'BS-7'])->assertSessionHasNoErrors()->assertRedirect(route('bank.exchanges.index'));

        $this->inTenant($admin, function () use ($x, $azn, $eur, $day) {
            $y = CurrencyExchange::findOrFail($x->id);
            $cbar = app(CurrencyRates::class)->rate('EUR', $day);
            $this->assertSame([1, 2000.0, 3800.0, 'BS-7'], [CurrencyExchange::count(), (float) $y->amount, (float) $y->counter_amount, $y->reference]);
            $this->assertSame(round(3800 - round(2000 * $cbar, 2), 2), (float) $y->difference);
            $this->assertSame(2, BankTransaction::count(), 'the old legs are gone');
            $this->assertSame([96200.0, 2000.0], [BankAccount::find($azn->id)->balance(), BankAccount::find($eur->id)->balance()]);
        });
    }
}
