<?php

namespace Tests\Feature;

use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** Computed columns typed over per line, and «Round» on the conversion rate. */
class InvoiceOverridesTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    public function test_round_uses_the_computed_rate_rounded_to_the_digits_asked(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv)->assertSessionHasNoErrors();

        // 2,0005 / 0,0211 = 94,8104…
        $this->patch(route('invoices.rub.rate', $inv), ['round_digits' => '1'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(94.8, (float) $this->inTenant($admin, fn () => Invoice::findOrFail($inv->id))->fx_rate, 1e-9);

        $this->patch(route('invoices.rub.rate', $inv), ['round_digits' => '2'])->assertSessionHasNoErrors();
        $inv = $this->inTenant($admin, fn () => Invoice::with('items')->findOrFail($inv->id));
        $this->assertEqualsWithDelta(94.81, (float) $inv->fx_rate, 1e-9);
        $item = $inv->items->first()->setRelation('invoice', $inv);
        $this->assertEqualsWithDelta($item->unitPriceCcl() * 94.81, $item->unitPriceRub(), 1e-6);

        $this->patch(route('invoices.rub.rate', $inv), ['round_digits' => '12'])->assertSessionHasErrors('round_digits');
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('Round');
    }

    public function test_a_typed_computed_figure_replaces_the_formula_and_the_later_columns_follow(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv)->assertSessionHasNoErrors();
        $inv = $this->inTenant($admin, fn () => Invoice::with('items')->findOrFail($inv->id));
        $item = $inv->items->first();

        $this->patch(route('invoices.items.overrides', $inv), ['ovr' => [$item->id => ['unit_price_ccl_eur' => '100,50', 'total_rur_rounded' => '']]])
            ->assertSessionHasNoErrors();
        $inv = $this->inTenant($admin, fn () => Invoice::with('items')->findOrFail($inv->id));
        $it = $inv->items->firstWhere('id', $item->id)->setRelation('invoice', $inv);
        $this->assertSame(['unit_price_ccl_eur' => 100.5], $it->overrides);
        $this->assertEqualsWithDelta(100.5, $it->unitPriceCcl(), 1e-9);
        $this->assertEqualsWithDelta(100.5 * (float) $it->quantity, $it->totalCcl(), 1e-6);
        $this->assertEqualsWithDelta(round(100.5 * (float) $inv->fx_rate, 2), $it->unitPriceRubRounded(), 1e-9);
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee(__('Hesablanan sütunları redaktə et'));

        // a typed commission moves the invoice's commission total
        $before = (float) $inv->commission_total;
        $this->patch(route('invoices.items.overrides', $inv), ['ovr' => [$item->id => ['fee' => '0']]])->assertSessionHasNoErrors();
        $inv = $this->inTenant($admin, fn () => Invoice::findOrFail($inv->id));
        $this->assertEqualsWithDelta($before - (float) $it->commission, (float) $inv->commission_total, 0.01);

        // empty fields: the formulas again
        $this->patch(route('invoices.items.overrides', $inv), ['ovr' => [$item->id => ['unit_price_ccl_eur' => '', 'fee' => '']]])->assertSessionHasNoErrors();
        $this->assertNull($this->inTenant($admin, fn () => Invoice::with('items')->findOrFail($inv->id))->items->firstWhere('id', $item->id)->overrides);

        $this->patch(route('invoices.items.overrides', $inv), ['ovr' => [$item->id => ['fee' => 'abc']]])->assertSessionHasErrors();
        $this->patch(route('invoices.items.overrides', $inv), ['ovr' => [999999 => ['fee' => '1']]])->assertNotFound();
    }

    /** The Trade page names the stage and leads into it; the calculation itself is on the invoice page. */
    public function test_the_trade_page_leads_into_the_price_stage(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv)->assertSessionHasNoErrors();
        $inv = $this->inTenant($admin, fn () => Invoice::with('items', 'deal')->findOrFail($inv->id));

        $this->get(route('deals.show', $inv->deal))->assertOk()
            ->assertSee('Məhsul qiyməti formalaşdırma mərhələsi')->assertSee('Mərhələyə daxil ol')->assertSee(route('invoices.show', $inv))
            ->assertDontSee('UNIT PRICE RUR')->assertDontSee('Satıcının fakturaları')->assertDontSee(route('profit.deal', $inv->deal));
    }

    /** Every figure explains itself: the formula with the line's numbers; the edit fields hold the current figures. */
    public function test_figures_explain_their_formula_and_edit_fields_hold_the_numbers(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv)->assertSessionHasNoErrors();
        $this->inTenant($admin, function () use ($inv) {
            $inv = Invoice::with('items')->findOrFail($inv->id);
            $it = $inv->items->first();
            $it->setRelation('invoice', $inv);
            $n = \App\Support\Invoices\CellExplainer::explain($it, 'unit_price_rur');
            $this->assertStringStartsWith('N = L × ', $n['lines'][0]);
            $this->assertNull($n['typed']);
            $this->assertSame(rtrim(rtrim(number_format($it->unitPriceRub(), 4, ',', ' '), '0'), ','), $n['result']);
            $this->assertStringContainsString('3,5%', \App\Support\Invoices\CellExplainer::explain($it, 'fee')['lines'][0]);
            $this->assertStringStartsWith('I = H × ', \App\Support\Invoices\CellExplainer::explain($it, 'logistics')['lines'][0]);
        });

        $page = $this->get(route('invoices.show', $inv))->assertOk()->assertSee('data-orig', false)->assertSee('Hər hansı rəqəmin üstünə klikləyin');
        $item = $this->inTenant($admin, fn () => Invoice::with('items')->findOrFail($inv->id)->items->first());
        $page->assertSee('name="ovr['.$item->id.'][unit_price_rur]" value="', false);
        $this->assertDoesNotMatchRegularExpression('/name="ovr\['.$item->id.'\]\[unit_price_rur\]" value=""/', $page->getContent(), 'the current figure is written in, not a placeholder');
    }
}
