<?php

namespace Tests\Feature;

use App\Models\Counterparty;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every counterparty picker can add a new one to the CRM in a pop-up, without leaving the form; it is picked there. */
class QuickCounterpartyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_buyer_or_seller_is_added_to_the_crm_from_the_picker(): void
    {
        $admin = $this->makeCompany();
        $p = $this->inTenant($admin, fn () => Project::create(['code' => 'P', 'name' => 'P', 'status' => 'active', 'priority' => 'medium', 'currency' => 'EUR']));
        $this->actingAs($admin);

        // the Trade form: the buyer's picker adds a customer, the seller's a supplier; the modal is on the page once
        $this->get(route('deals.create', $p))->assertOk()->assertSee(__('CRM-ə sürətli əlavə et'))
            ->assertSee("target: 'counterparty_id', role: 'customer'", false)->assertSee("target: 'supplier_id', role: 'supplier'", false)
            ->assertSee('qc-title', false);
        $this->get(route('contracts.create'))->assertOk()->assertSee("target: 'counterparty_id', role: ''", false);

        $r = $this->postJson(route('ajax.counterparties.store'), ['type' => 'supplier', 'entity_type' => 'legal', 'name' => '  Fedrigoni SpA ', 'country' => 'İtaliya', 'city' => 'Verona', 'email' => 'sales@fedrigoni.com'])
            ->assertOk()->assertJson(['ok' => true, 'item' => ['label' => 'Fedrigoni SpA', 'type' => 'supplier']]);
        $c = $this->inTenant($admin, fn () => Counterparty::findOrFail($r->json('item.id')));
        $this->assertSame(['İtaliya', 'Verona'], [$c->country, $c->city]);
        // it is in the seller's list at once
        $this->get(route('ajax.lookup', ['counterparties', 'role' => 'supplier', 'q' => 'Fedri']))->assertJsonPath('results.0.id', $c->id);

        $this->postJson(route('ajax.counterparties.store'), ['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Printagency OOO'])
            ->assertJson(['ok' => true]);
        $this->assertSame('Azərbaycan', $this->inTenant($admin, fn () => Counterparty::where('name', 'Printagency OOO')->value('country')), 'no country: the default');
        $this->postJson(route('ajax.counterparties.store'), ['type' => 'customer', 'entity_type' => 'legal', 'name' => ''])->assertJson(['ok' => false])->assertJsonStructure(['errors' => ['name']]);

        // without the right to add to the CRM: no button, no modal
        $employee = $this->makeUser($admin->company, 'employee', 'e@test.az');
        $this->actingAs($employee)->get(route('dashboard'))->assertOk()->assertDontSee('qc-title', false);
        $this->postJson(route('ajax.counterparties.store'), ['type' => 'customer', 'entity_type' => 'legal', 'name' => 'X'])->assertJson(['ok' => false]);
    }
}
