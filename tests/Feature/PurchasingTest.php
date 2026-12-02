<?php

namespace Tests\Feature;

use App\Models\CostAllocation;
use App\Models\Counterparty;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Cbar\CurrencyRates;
use App\Services\StockService;
use App\Support\CounterpartyLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Satınalma: order → receipts (partial, never more than ordered) → costs allocated into the goods' cost → cancelling back. */
class PurchasingTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_receipt_and_cost_allocation(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        [$d1, $d2] = [today()->subDays(6)->toDateString(), today()->subDays(3)->toDateString()];
        $eur = app(CurrencyRates::class)->rate('EUR', $d1);
        [$wh, $p1, $p2, $seller, $carrier] = $this->inTenant($admin, fn () => [
            Warehouse::create(['code' => 'A1', 'name' => 'Anbar', 'type' => 'main', 'is_active' => true]),
            Product::create(['code' => 'V-1', 'name' => 'Klapan', 'uom' => 'pcs']), Product::create(['code' => 'V-2', 'name' => 'Nasos', 'uom' => 'pcs']),
            Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'APB Mühəndislik', 'country' => 'Türkiyə']),
            Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'Daşıyıcı MMC', 'country' => 'Azərbaycan']),
        ]);
        $this->actingAs($admin);

        // the order
        $this->get(route('purchasing.orders.create'))->assertOk();
        $this->post(route('purchasing.orders.store'), ['counterparty_id' => $seller->id, 'date' => $d1, 'currency' => 'EUR', 'warehouse_id' => $wh->id,
            'lines' => [['product_id' => $p1->id, 'qty' => '100', 'price' => '10'], ['product_id' => $p2->id, 'qty' => '50', 'price' => '20']]])->assertSessionHasNoErrors();
        $order = $this->inTenant($admin, fn () => PurchaseOrder::with('lines')->firstOrFail());
        $this->assertSame([1000.0 + 1000.0, 'open'], [(float) $order->total_amount, $order->status()]);

        // received: 60 of 100 and all 50 — partial; more than is open is refused
        $this->get(route('purchasing.receipts.create', ['order' => $order->id]))->assertOk()->assertSee('Klapan');
        $line = fn ($i) => $order->lines[$i]->id;
        $this->post(route('purchasing.receipts.store'), ['counterparty_id' => $seller->id, 'date' => $d1, 'warehouse_id' => $wh->id, 'currency' => 'EUR', 'purchase_order_id' => $order->id,
            'supplier_invoice_no' => 'AB-99', 'lines' => [['product_id' => $p1->id, 'qty' => '60', 'price' => '10', 'weight_kg' => '120', 'purchase_order_line_id' => $line(0)],
                ['product_id' => $p2->id, 'qty' => '50', 'price' => '20', 'weight_kg' => '', 'purchase_order_line_id' => $line(1)]]])->assertSessionHasNoErrors();
        $this->post(route('purchasing.receipts.store'), ['counterparty_id' => $seller->id, 'date' => $d1, 'warehouse_id' => $wh->id, 'currency' => 'EUR', 'purchase_order_id' => $order->id,
            'lines' => [['product_id' => $p1->id, 'qty' => '50', 'price' => '10', 'purchase_order_line_id' => $line(0)]]])->assertSessionHasErrors('lines.0.qty');
        $this->inTenant($admin, fn () => $this->assertSame('partial', PurchaseOrder::find($order->id)->status()));
        $r = $this->inTenant($admin, fn () => PurchaseReceipt::with('lines')->firstOrFail());
        [$v1, $v2] = [round(600 * $eur, 2), round(1000 * $eur, 2)];
        $this->assertSame([round($v1 + $v2, 2), 0.0], [(float) $r->goods_azn, (float) $r->extra_azn]);
        $this->inTenant($admin, fn () => $this->assertSame(60.0, app(StockService::class)->onHand($wh->id, $p1->id, $d1)));

        // the carrier's freight: an expense document (unpaid yet)
        $this->post(route('expenses.store'), ['doc_type' => 'transport', 'doc_number' => 'CMR 12', 'expense_date' => $d2, 'description' => 'Navlun İstanbul–Bakı',
            'amount' => '400', 'currency' => 'AZN', 'counterparty_id' => $carrier->id, 'status' => 'unpaid'])->assertSessionHasNoErrors();
        $doc = $this->inTenant($admin, fn () => \App\Models\Expense::where('doc_number', 'CMR 12')->firstOrFail());
        $this->get(route('expenses.index'))->assertSee('Daşınma sənədi');
        // weight needs every line's weight
        $this->post(route('purchasing.allocations.store'), ['date' => $d2, 'method' => 'weight', 'receipts' => [$r->id], 'expenses' => [$doc->id]])->assertSessionHasErrors('method');
        // the document's 400 AZN by value
        $this->get(route('purchasing.allocations.create', ['receipt' => $r->id]))->assertOk()->assertSee('Ön baxış')->assertSee('CMR 12');
        $this->post(route('purchasing.allocations.store'), ['date' => $d2, 'method' => 'value', 'receipts' => [$r->id], 'expenses' => [$doc->id]])->assertSessionHasNoErrors();
        $this->inTenant($admin, function () use ($doc, $d2) {
            $this->assertNotNull($doc->fresh()->cost_allocation_id, 'the document is in the goods now');
            $m = substr($d2, 0, 7);
            $pl = (new \App\Support\Reports\ProfitLossReport)->build($m, $m);
            $this->assertSame(0.0, round(array_sum($pl['out']), 2), 'not an expense of the MZ');
        });
        $this->put(route('expenses.update', $doc), ['doc_type' => 'transport', 'expense_date' => $d2, 'description' => 'x', 'amount' => '1', 'currency' => 'AZN', 'status' => 'unpaid'])
            ->assertSessionHas('error');
        $s1 = round(400 * $v1 / ($v1 + $v2), 2);
        $this->inTenant($admin, function () use ($r, $s1, $v1, $p1, $d2) {
            $l1 = PurchaseReceipt::with('lines')->find($r->id)->lines->firstWhere('row_no', 1);
            $this->assertSame([$s1, round(($v1 + $s1) / 60, 4)], [(float) $l1->extra_azn, (float) $l1->unit_cost_azn]);
            $this->assertSame(400.0, (float) PurchaseReceipt::find($r->id)->extra_azn);
            $this->assertSame((float) $l1->unit_cost_azn, (float) StockMovement::where('stock_document_line_id', $l1->stock_document_line_id)->value('unit_cost'), 'the stock carries it');
            $this->assertSame((float) $l1->unit_cost_azn, app(StockService::class)->averageCosts($d2)[$p1->id], 'the warehouse average follows');
        });

        // the debts: the seller's goods, the carrier's freight
        $this->inTenant($admin, function () use ($seller, $carrier) {
            $this->assertSame(['EUR' => -1600.0], CounterpartyLedger::for($seller)['balances']);
            $this->assertSame(['AZN' => -400.0], CounterpartyLedger::for($carrier)['balances']);
        });

        // cancelling: the receipt waits for its allocation
        $a = $this->inTenant($admin, fn () => CostAllocation::firstOrFail());
        $this->post(route('purchasing.receipts.cancel', $r))->assertSessionHasErrors('cancel');
        $this->post(route('purchasing.allocations.cancel', $a))->assertSessionHasNoErrors();
        $this->inTenant($admin, fn () => $this->assertSame([0.0, null], [(float) PurchaseReceipt::find($r->id)->extra_azn, $doc->fresh()->cost_allocation_id]));
        $this->post(route('purchasing.receipts.cancel', $r), ['reason' => 'səhv'])->assertSessionHasNoErrors();
        $this->inTenant($admin, function () use ($wh, $p1, $order) {
            $this->assertSame(0.0, app(StockService::class)->onHand($wh->id, $p1->id, today()->toDateString()));
            $this->assertSame('open', PurchaseOrder::find($order->id)->status());
        });

        foreach ([route('purchasing.orders.index'), route('purchasing.orders.show', $order), route('purchasing.receipts.index'), route('purchasing.receipts.show', $r),
            route('purchasing.receipts.create'), route('purchasing.allocations.index'), route('purchasing.allocations.show', $a), route('purchasing.allocations.create')] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('purchasing.allocations.show', $a))->assertSee('CMR 12')->assertSee('Ləğv edilib');
    }
}
