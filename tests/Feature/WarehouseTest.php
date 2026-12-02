<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\StockDocument;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Cbar\CurrencyRates;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** Anbar: warehouses, a receipt from a seller invoice, issue, transfer (on the road), count, cancelling — never below zero. */
class WarehouseTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    public function test_the_stock_from_receipt_to_count(): void
    {
        [$admin, $inv] = $this->calculated();   // 9 lines, EUR, logistics + commission
        [$d1, $d2, $d3, $d4] = [today()->subDays(10)->toDateString(), today()->subDays(8)->toDateString(), today()->subDays(5)->toDateString(), today()->subDays(2)->toDateString()];
        $eur = app(CurrencyRates::class)->rate('EUR', $d1);

        $this->get(route('warehouse.stock'))->assertOk()->assertSee('Anbarda mal yoxdur');
        $this->get(route('warehouse.documents.create', ['type' => 'receipt']))->assertRedirect(route('warehouse.warehouses.index'));
        $this->post(route('warehouse.warehouses.store'), ['code' => 'A1', 'name' => 'Bakı anbarı', 'type' => 'main', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post(route('warehouse.warehouses.store'), ['code' => 'G1', 'name' => 'Gömrük', 'type' => 'customs', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post(route('warehouse.warehouses.store'), ['code' => 'A1', 'name' => 'Təkrar', 'type' => 'main'])->assertSessionHasErrors('code');
        [$a, $g] = $this->inTenant($admin, fn () => [Warehouse::where('code', 'A1')->first(), Warehouse::where('code', 'G1')->first()]);

        // receipt from the seller invoice: its lines offered, the goods new to the catalogue, the price with the logistics share
        $this->get(route('warehouse.documents.create', ['type' => 'receipt', 'invoice' => $inv->id]))->assertOk()
            ->assertSee('TD-Weiss Migrastar')->assertSee('saxlananda əlavə olunacaq');
        $items = $this->inTenant($admin, fn () => Invoice::with('items')->find($inv->id)->items->sortBy('line_no')->values());
        $lines = $items->take(2)->map(fn ($it) => ['new' => ['code' => 'P-'.$it->line_no, 'name' => $it->description, 'uom' => 'kg'], 'qty' => '100', 'price' => '5', 'currency' => 'EUR'])->all();
        $this->post(route('warehouse.documents.store'), ['type' => 'receipt', 'date' => $d1, 'warehouse_id' => $a->id, 'invoice_id' => $inv->id, 'deal_id' => $inv->deal_id, 'lines' => $lines])
            ->assertSessionHasNoErrors()->assertRedirect();
        [$p1, $p2] = $this->inTenant($admin, fn () => [Product::where('code', 'P-1')->firstOrFail(), Product::where('code', 'P-2')->firstOrFail()]);
        $this->inTenant($admin, function () use ($a, $p1, $eur, $d1) {
            $s = app(StockService::class);
            $this->assertSame(100.0, $s->onHand($a->id, $p1->id, $d1));
            $this->assertSame(round(5 * $eur, 4), $s->averageCosts($d1)[$p1->id], 'the EUR price at CBAR of the day');
            $this->assertSame(1, StockDocument::where('type', 'receipt')->count());
        });
        $this->get(route('invoices.show', $inv))->assertSee('MD-'.substr($d1, 0, 4).'-0001');

        // a second receipt at another cost moves the average
        $this->post(route('warehouse.documents.store'), ['type' => 'receipt', 'date' => $d2, 'warehouse_id' => $a->id,
            'lines' => [['product_id' => $p1->id, 'qty' => '100', 'price' => '20', 'currency' => 'AZN']]])->assertSessionHasNoErrors();
        $avg = round((100 * round(5 * $eur, 4) + 100 * 20) / 200, 4);
        $this->inTenant($admin, fn () => $this->assertSame($avg, app(StockService::class)->averageCosts($d2)[$p1->id]));

        // more out than there is: refused; dated before the goods came: refused
        $this->post(route('warehouse.documents.store'), ['type' => 'issue', 'date' => $d3, 'warehouse_id' => $a->id, 'lines' => [['product_id' => $p1->id, 'qty' => '250']]])
            ->assertSessionHasErrors('lines');
        $this->post(route('warehouse.documents.store'), ['type' => 'issue', 'date' => today()->subDays(12)->toDateString(), 'warehouse_id' => $a->id, 'lines' => [['product_id' => $p1->id, 'qty' => '1']]])
            ->assertSessionHasErrors('lines');
        $this->post(route('warehouse.documents.store'), ['type' => 'issue', 'date' => $d3, 'warehouse_id' => $a->id, 'deal_id' => $inv->deal_id, 'lines' => [['product_id' => $p1->id, 'qty' => '50']]])
            ->assertSessionHasNoErrors();
        $issue = $this->inTenant($admin, fn () => StockDocument::where('type', 'issue')->firstOrFail());
        $this->assertSame(round(50 * $avg, 2), (float) $issue->total_cost, 'out at the average');

        // transfer to customs, received two days later: on the road in between
        $this->post(route('warehouse.documents.store'), ['type' => 'transfer', 'date' => $d3, 'received_date' => $d4, 'warehouse_id' => $a->id, 'to_warehouse_id' => $g->id,
            'lines' => [['product_id' => $p2->id, 'qty' => '40']]])->assertSessionHasNoErrors();
        $this->inTenant($admin, function () use ($a, $g, $p2, $d3, $d4) {
            $s = app(StockService::class);
            $this->assertSame([60.0, 0.0], [$s->onHand($a->id, $p2->id, $d3), $s->onHand($g->id, $p2->id, $d3)]);
            $this->assertSame(40.0, $s->onHand($g->id, $p2->id, $d4));
        });
        $this->get(route('warehouse.stock', ['date' => $d3]))->assertOk()->assertSee('Yolda (transfer)')->assertSee('AT-');

        // a count: 145 counted of 150 — 5 short
        $this->get(route('warehouse.documents.create', ['type' => 'count', 'warehouse_id' => $a->id, 'date' => $d4]))->assertOk()->assertSee('Sistemdə');
        $this->post(route('warehouse.documents.store'), ['type' => 'count', 'date' => $d4, 'warehouse_id' => $a->id,
            'lines' => [['product_id' => $p1->id, 'counted_qty' => '145'], ['product_id' => $p2->id, 'counted_qty' => '']]])->assertSessionHasNoErrors();
        $this->inTenant($admin, function () use ($a, $p1, $p2, $d4) {
            $s = app(StockService::class);
            $this->assertSame(145.0, $s->onHand($a->id, $p1->id, $d4));
            $this->assertSame(60.0, $s->onHand($a->id, $p2->id, $d4), 'not counted: untouched');
            $line = StockDocument::where('type', 'count')->firstOrFail()->lines->first();
            $this->assertSame([150.0, 145.0, -5.0], [(float) $line->system_qty, (float) $line->counted_qty, (float) $line->qty]);
        });

        // the first receipt cannot go (what came after needs it); the issue can
        $first = $this->inTenant($admin, fn () => StockDocument::where('type', 'receipt')->orderBy('id')->first());
        $this->post(route('warehouse.documents.cancel', $first))->assertSessionHasErrors('lines');
        $this->post(route('warehouse.documents.cancel', $issue), ['reason' => 'səhv'])->assertSessionHasNoErrors();
        $this->inTenant($admin, function () use ($a, $p1, $issue) {
            $this->assertNotNull($issue->fresh()->cancelled_at);
            $this->assertSame(0, StockMovement::where('stock_document_id', $issue->id)->count());
            $this->assertSame(195.0, app(StockService::class)->onHand($a->id, $p1->id, today()->toDateString()));
        });

        // every page
        foreach (['receipt', 'issue', 'transfer', 'opening', 'write_off', 'consumption', 'count'] as $t) {
            $this->get(route('warehouse.documents.create', ['type' => $t]))->assertOk();
        }
        $this->get(route('warehouse.stock'))->assertOk()->assertSee($p1->name);
        $this->get(route('warehouse.stock', ['format' => 'xlsx']))->assertOk();
        $this->get(route('warehouse.documents.index'))->assertOk()->assertSee('ləğv edilib');
        $this->get(route('warehouse.documents.show', $issue))->assertOk()->assertSee('Ləğv edilib');
        $this->get(route('warehouse.products.index'))->assertOk()->assertSee('P-1');
        $this->get(route('warehouse.products.show', $p1))->assertOk()->assertSee('Mal kartı');
        $this->get(route('warehouse.warehouses.index'))->assertOk()->assertSee('Gömrük');
        $this->get(route('deals.show', $inv->deal_id))->assertOk()->assertSee('Anbardan məxaric');
        $this->delete(route('warehouse.warehouses.destroy', $a))->assertSessionHas('error');
    }
}
