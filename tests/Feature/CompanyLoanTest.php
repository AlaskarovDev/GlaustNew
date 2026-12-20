<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CompanyLoan;
use App\Models\CompanyUser;
use App\Models\Role;
use App\Support\Reports\BalanceReport;
use App\Support\Reports\CashflowReport;
use App\Support\Reports\ProfitLossReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Loans between the companies and from the founders: both accounts, both cash flows, «Öhdəliklərim», the balance's 76. */
class CompanyLoanTest extends TestCase
{
    use RefreshDatabase;

    private function account($user, string $name, string $cur = 'AZN'): BankAccount
    {
        return $this->inTenant($user, fn () => BankAccount::create(['name' => $name, 'bank_name' => 'Bank', 'currency' => $cur, 'opening_balance' => 1000, 'is_active' => true]));
    }

    private function join($user, Company $c): void
    {
        CompanyUser::create(['company_id' => $c->id, 'user_id' => $user->id, 'role_id' => Role::withoutGlobalScopes()->where('company_id', $c->id)->where('is_admin', true)->value('id')]);
    }

    public function test_a_loan_stands_in_both_companies(): void
    {
        $this->fakeCbar();
        $a = $this->makeCompany('Alfa MMC', 'a@test.az');
        $b = $this->makeCompany('Beta MMC', 'b@test.az');
        $x = $this->makeCompany('Yad MMC', 'x@test.az');
        [$accA, $accB, $accX, $usd] = [$this->account($a, 'A'), $this->account($b, 'B'), $this->account($x, 'X'), $this->account($b, 'B USD', 'USD')];
        $this->join($a, $b->company);
        $day = today()->subDays(3)->toDateString();
        $post = ['kind' => 'loan', 'loan_date' => $day, 'from_company_id' => $a->company_id, 'to_company_id' => $b->company_id, 'from_account_id' => $accA->id, 'to_account_id' => $accB->id, 'amount' => '500', 'contract_no' => '1/26'];

        $this->actingAs($a)->get(route('company-loans.index'))->assertOk()->assertSee('Beta MMC')->assertDontSee('Yad MMC');
        // another owner's company, the same company, another currency, a foreign account
        $this->post(route('company-loans.store'), ['to_company_id' => $x->company_id, 'to_account_id' => $accX->id] + $post)->assertSessionHasErrors('to_company_id');
        $this->post(route('company-loans.store'), ['to_company_id' => $a->company_id] + $post)->assertSessionHasErrors('to_company_id');
        $this->post(route('company-loans.store'), ['to_account_id' => $usd->id] + $post)->assertSessionHasErrors('to_account_id');
        $this->post(route('company-loans.store'), ['to_account_id' => $accX->id] + $post)->assertSessionHasErrors('to_account_id');
        $this->assertSame(0, CompanyLoan::withoutGlobalScopes()->count());

        $this->post(route('company-loans.store'), $post)->assertSessionHasNoErrors()->assertRedirect(route('company-loans.index'));
        $this->post(route('company-loans.store'), ['kind' => 'repayment', 'from_company_id' => $b->company_id, 'to_company_id' => $a->company_id, 'from_account_id' => $accB->id, 'to_account_id' => $accA->id, 'amount' => '120,50'] + $post)->assertSessionHasNoErrors();
        $this->get(route('company-loans.index'))->assertOk()->assertSee(money(379.5, 'AZN'));

        $month = substr($day, 0, 7);
        foreach ([[$a, $accA, 620.5, -379.5, 'Verilmiş borc (Beta MMC)', 'Verilmiş borcun geri alınması (Beta MMC)'], [$b, $accB, 1379.5, 379.5, 'Alınmış borcun qaytarılması (Alfa MMC)', 'Alınmış borc (Alfa MMC)']] as [$u, $acc, $balance, $owes, $out, $in]) {
            $this->inTenant($u, function () use ($acc, $balance, $owes, $out, $in, $month) {
                $this->assertSame($balance, BankAccount::find($acc->id)->balance());
                $cf = (new CashflowReport)->build($month, $month);
                $this->assertContains($out, array_column($cf['payments'], 'label'));
                $this->assertContains($in, array_column($cf['income'], 'label'));
                $this->assertSame($owes, round(app(BalanceReport::class)->build(today()->toDateString())['liabilities']['76']['value'], 2));
                $this->assertSame(0.0, round(array_sum((new ProfitLossReport)->build($month, $month)['result']), 2), 'a loan is no income and no expense');
            });
        }
        $this->get(route('obligations.index'))->assertOk()->assertSee('Şirkətə verilən borc')->assertSee('Beta MMC');
        $this->actingAs($b)->get(route('obligations.index'))->assertOk()->assertSee('Şirkətdən alınan borc')->assertSee('Alfa MMC')->assertSee(money(379.5, 'AZN'));
        $this->actingAs($x)->get(route('obligations.index'))->assertOk()->assertDontSee('Alfa MMC');
        $this->get(route('company-loans.index'))->assertOk()->assertDontSee('Alfa MMC');

        // b works in its own company only: sees the loan, cannot change it
        [$loan] = CompanyLoan::withoutGlobalScopes()->orderBy('id')->get()->all();
        $this->actingAs($b)->get(route('company-loans.index'))->assertOk()->assertSee('Alfa MMC');
        $this->delete(route('company-loans.destroy', $loan->id))->assertNotFound();
        $this->actingAs($x)->delete(route('company-loans.destroy', $loan->id))->assertNotFound();

        // its movement is not changed on its own
        $tx = $this->inTenant($a, fn () => BankTransaction::find($loan->from_transaction_id));
        $this->actingAs($a)->delete(route('bank.transactions.destroy', $tx))->assertRedirect(route('company-loans.index'));
        $this->get(route('company-loans.edit', $loan->id))->assertOk()->assertSee('Yazını redaktə et');
        $this->put(route('company-loans.update', $loan->id), ['amount' => '600'] + $post)->assertSessionHasNoErrors();
        $this->assertSame([520.5, 1479.5], [$this->inTenant($a, fn () => BankAccount::find($accA->id)->balance()), $this->inTenant($b, fn () => BankAccount::find($accB->id)->balance())]);

        $this->delete(route('company-loans.destroy', $loan->id))->assertSessionHas('success');
        $this->assertSame([1120.5, 879.5], [$this->inTenant($a, fn () => BankAccount::find($accA->id)->balance()), $this->inTenant($b, fn () => BankAccount::find($accB->id)->balance())]);

        // one made from movements booked before leaves them
        $left = CompanyLoan::withoutGlobalScopes()->first();
        $left->forceFill(['linked' => true])->save();
        $this->get(route('company-loans.edit', $left->id))->assertRedirect(route('company-loans.index'));
        $this->delete(route('company-loans.destroy', $left->id))->assertSessionHas('success');
        $this->assertSame(1, $this->inTenant($a, fn () => BankTransaction::count()));
    }

    public function test_a_founders_loan_is_an_obligation_and_the_capital_is_not(): void
    {
        $this->fakeCbar();
        $a = $this->makeCompany();
        $acc = $this->account($a, 'A');
        $post = ['entry_date' => today()->subDay()->toDateString(), 'bank_account_id' => $acc->id, 'direction' => 'in'];
        $this->actingAs($a);
        $this->post(route('founders.store'), $post + ['founder' => 'Əli Əliyev', 'amount' => '700', 'nature' => 'loan'])->assertSessionHasNoErrors();
        $this->post(route('founders.store'), $post + ['founder' => 'Vəli Vəliyev', 'amount' => '10', 'nature' => 'capital'])->assertSessionHasNoErrors();
        $this->post(route('founders.store'), ['direction' => 'out'] + $post + ['founder' => 'Vəli Vəliyev', 'amount' => '50', 'nature' => 'dividend'])->assertSessionHasNoErrors();
        $this->post(route('founders.store'), $post + ['founder' => 'Vəli Vəliyev', 'amount' => '50', 'nature' => 'dividend'])->assertSessionHasErrors('nature');
        $this->get(route('obligations.index'))->assertOk()->assertSee('Təsisçidən alınan borc')->assertSee('Əli Əliyev')->assertSee(money(700, 'AZN'))->assertDontSee('Vəli Vəliyev');
    }
}
