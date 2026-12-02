<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Deal;
use App\Models\Project;
use App\Models\SaleAmountChange;
use App\Services\BankLedger;
use App\Support\Invoices\ManualInvoice;
use App\Support\ReconciliationAct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Üzləşmə aktı: the buyer's invoices as first billed and changed (with why), its payments, what each settled, who owes whom. */
class ReconciliationActTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoices_changes_payments_and_the_balance(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        [$d1, $d2, $d3, $d4] = [today()->subDays(20)->toDateString(), today()->subDays(15)->toDateString(), today()->subDays(10)->toDateString(), today()->subDays(5)->toDateString()];
        [$buyer, $deal1, $deal2, $acc] = $this->inTenant($admin, function () use ($d1) {
            $buyer = Counterparty::create(['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Alıcı OOO', 'country' => 'Rusiya']);
            $seller = Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'Satıcı GmbH', 'country' => 'Almaniya']);
            $pc = Contract::create(['number' => 'P-1', 'contract_date' => $d1, 'counterparty_id' => $seller->id, 'kind' => 'purchase', 'subject' => 'X', 'amount' => 1, 'currency' => 'EUR', 'status' => 'active']);
            $p = Project::create(['code' => 'PR-1', 'name' => 'Layihə 1', 'status' => 'active', 'priority' => 'medium', 'currency' => 'EUR']);
            $mk = fn ($code) => Deal::create(['project_id' => $p->id, 'code' => $code, 'title' => $code, 'deal_date' => $d1, 'currency' => 'EUR', 'sale_currency' => 'RUB', 'status' => 'active',
                'supplier_id' => $seller->id, 'purchase_contract_id' => $pc->id, 'counterparty_id' => $buyer->id]);
            $acc = BankAccount::create(['name' => 'RUB', 'bank_name' => 'Bank', 'currency' => 'RUB', 'opening_balance' => 0, 'is_active' => true]);

            return [$buyer, $mk('TD-1'), $mk('TD-2'), $acc];
        });
        [$inv1, $inv2] = $this->inTenant($admin, fn () => [
            app(ManualInvoice::class)->create($deal1, ['number' => 'S-1', 'invoice_date' => $d1, 'currency' => 'EUR', 'amount' => 1000], $admin->id),
            app(ManualInvoice::class)->create($deal2, ['number' => 'S-2', 'invoice_date' => $d2, 'currency' => 'EUR', 'amount' => 500], $admin->id),
        ]);
        $this->actingAs($admin);
        $this->post(route('invoices.final', $inv1), ['final_amount' => '100 000'])->assertSessionHasNoErrors();
        $this->post(route('invoices.final', $inv2), ['final_amount' => '50000'])->assertSessionHasNoErrors();
        // changed later: the reason is required
        $this->post(route('invoices.final', $inv1), ['final_amount' => '90000'])->assertSessionHasErrors('change_reason');
        $this->post(route('invoices.final', $inv1), ['final_amount' => '90000', 'change_reason' => '10 % endirim', 'change_date' => $d3])->assertSessionHasNoErrors();
        $this->inTenant($admin, fn () => $this->assertSame([100000.0, 90000.0, -10000.0], [(float) SaleAmountChange::first()->total_before, (float) SaleAmountChange::first()->total_after, (float) SaleAmountChange::first()->difference]));

        // 60 000 for TD-1, then 70 000 without a Trade: closes TD-1 (30 000) and 40 000 of TD-2
        $this->inTenant($admin, function () use ($acc, $buyer, $deal1, $d3, $d4) {
            $l = app(BankLedger::class);
            $l->record($acc, ['direction' => 'in', 'transaction_date' => $d3, 'amount' => 60000, 'counterparty_id' => $buyer->id, 'deal_id' => $deal1->id, 'project_id' => $deal1->project_id, 'purpose' => 'TD-1']);
            $l->record($acc, ['direction' => 'in', 'transaction_date' => $d4, 'amount' => 70000, 'counterparty_id' => $buyer->id, 'purpose' => 'ödəniş']);
        });

        $act = $this->inTenant($admin, fn () => ReconciliationAct::build($buyer));
        $byNo = collect($act['invoices'])->keyBy('number');
        $this->assertSame([100000.0, 90000.0, 90000.0, 'paid'], [$byNo['S-1']['initial'], $byNo['S-1']['final'], $byNo['S-1']['paid'], $byNo['S-1']['status']]);
        $this->assertSame([50000.0, 40000.0, 10000.0, 'partial'], [$byNo['S-2']['final'], $byNo['S-2']['paid'], $byNo['S-2']['left'], $byNo['S-2']['status']]);
        $this->assertSame('10 % endirim', $byNo['S-1']['changes'][0]['reason']);
        $this->assertSame(['invoiced' => 140000.0, 'paid' => 130000.0, 'balance' => 10000.0],
            array_intersect_key($act['totals']['RUB'], array_flip(['invoiced', 'paid', 'balance'])), 'the buyer owes us 10 000');
        $this->assertSame(10000.0, end($act['entries'])['balance']);

        // the project's act: the payment without a Trade is not the project's
        $proj = $this->inTenant($admin, fn () => ReconciliationAct::build($buyer, $deal1->project_id));
        $this->assertSame(80000.0, $proj['totals']['RUB']['balance']);

        $this->get(route('reconciliation.index'))->assertOk()->assertSee('Alıcı OOO')->assertSee('müştəri borcludur');
        $this->get(route('reconciliation.show', $buyer))->assertOk()->assertSee('Müştəri bizə borcludur')->assertSee('10 % endirim')->assertSee('Natamam ödənilib')->assertSee('Tam ödənilib');
        $this->get(route('reconciliation.show', [$buyer, 'print' => 1]))->assertOk()->assertSee('İmza, möhür');
        $this->get(route('reconciliation.show', [$buyer, 'format' => 'xlsx']))->assertOk();
        $this->get(route('reconciliation.show', [$buyer, 'from' => $d3]))->assertOk()->assertSee('Dövrün əvvəlinə qalıq');
        $this->get(route('invoices.show', $inv1))->assertOk()->assertSee('10 % endirim');
    }
}
