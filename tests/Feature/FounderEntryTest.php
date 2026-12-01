<?php

namespace Tests\Feature;

use App\Models\BalanceEntry;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\FounderEntry;
use App\Support\Reports\BalanceReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Təsisçi qoyuluşu: a founder's money in and out of an account — the account's movement, the balance's 75. */
class FounderEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_money_in_and_out_by_account_and_the_balance(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        [$azn, $kb] = $this->inTenant($admin, fn () => [
            BankAccount::create(['name' => 'AZN', 'bank_name' => 'Bank A', 'currency' => 'AZN', 'opening_balance' => 0, 'is_active' => true]),
            BankAccount::create(['name' => 'AZN 2', 'bank_name' => 'Bank B', 'currency' => 'AZN', 'opening_balance' => 0, 'is_active' => true]),
        ]);
        [$d1, $d2] = [today()->subDays(10)->toDateString(), today()->subDays(5)->toDateString()];
        $this->actingAs($admin)->get(route('founders.index'))->assertOk()->assertSee('Təsisçi qoyuluşu')->assertSee('Bank A · AZN');

        $this->post(route('founders.store'), ['direction' => 'in', 'entry_date' => $d1, 'founder' => 'Əli Əliyev', 'bank_account_id' => $azn->id, 'amount' => '10 000', 'description' => 'Dövriyyə üçün'])
            ->assertSessionHasNoErrors()->assertRedirect(route('founders.index'));
        $this->post(route('founders.store'), ['direction' => 'out', 'entry_date' => $d2, 'founder' => 'Əli Əliyev', 'bank_account_id' => $azn->id, 'amount' => '2500,50'])
            ->assertSessionHasNoErrors();
        $this->inTenant($admin, function () use ($azn, $d2) {
            $this->assertSame(7499.5, BankAccount::find($azn->id)->balance());
            $this->assertSame(2, BankTransaction::where('reference', 'founder')->count());
            $bal = app(BalanceReport::class)->build($d2);
            $this->assertSame(7499.5, round($bal['liabilities']['75']['value'], 2), 'owed to the founder');
            $item = $bal['liabilities']['75']['items'][0];
            $this->assertSame([10000.0, -2500.5], array_column($item['d'], 'a'));
            $this->assertSame(0.0, round($bal['gap'], 2), 'the money on the account and what is owed for it balance');
        });
        $this->get(route('founders.index'))->assertSee('Əli Əliyev')->assertSee(money(7499.5, 'AZN'));

        // moved to another account
        $in = $this->inTenant($admin, fn () => FounderEntry::where('direction', 'in')->first());
        $this->get(route('founders.edit', $in))->assertOk()->assertSee('Yazını redaktə et');
        $this->put(route('founders.update', $in), ['direction' => 'in', 'entry_date' => $d1, 'founder' => 'Əli Əliyev', 'bank_account_id' => $kb->id, 'amount' => '10000'])->assertSessionHasNoErrors();
        $this->inTenant($admin, function () use ($azn, $kb) {
            $this->assertSame([-2500.5, 10000.0], [BankAccount::find($azn->id)->balance(), BankAccount::find($kb->id)->balance()]);
            $this->assertSame(2, BankTransaction::count());
        });

        // a 1C figure of 75 stands for what came before it
        $this->inTenant($admin, fn () => BalanceEntry::create(['entry_date' => $d1, 'line' => '75', 'amount' => 9000, 'description' => '1C']));
        $this->inTenant($admin, fn () => $this->assertSame(9000.0 - 2500.5, round(app(BalanceReport::class)->build($d2)['liabilities']['75']['value'], 2)));

        $this->delete(route('founders.destroy', $in))->assertSessionHasNoErrors();
        $this->inTenant($admin, fn () => $this->assertSame([1, 0.0], [FounderEntry::count(), BankAccount::find($kb->id)->balance()]));

        $this->post(route('founders.store'), ['direction' => 'in', 'entry_date' => $d1, 'founder' => '', 'bank_account_id' => $azn->id, 'amount' => '0'])->assertSessionHasErrors(['founder', 'amount']);
    }
}
