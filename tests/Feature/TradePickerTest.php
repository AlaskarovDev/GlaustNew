<?php

namespace Tests\Feature;

use App\Support\Reports\ProfitLossReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** The reports' Trade filter takes several Trades (deal_id[]); one Trade as before (deal_id=…). */
class TradePickerTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    public function test_reports_take_several_trades(): void
    {
        [$admin, $inv] = $this->calculated();
        $id = $inv->deal_id;
        foreach (['profit', 'cashflow', 'founders', 'summary'] as $report) {
            $this->get(route('analytics.show', ['report' => $report, 'deal_id' => [$id, $id + 999]]))->assertOk()->assertSee('Sifariş seçilib', false);
            $this->get(route('analytics.show', ['report' => $report, 'deal_id' => $id]))->assertOk();
        }
        $this->inTenant($admin, function () use ($id) {
            $m = today()->format('Y-m');
            $this->assertEquals((new ProfitLossReport)->build($m, $m, null, $id)['lines'], (new ProfitLossReport)->build($m, $m, null, [$id])['lines']);
        });
    }
}
