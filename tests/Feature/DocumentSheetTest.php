<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Models\SalesDocumentRevision;
use App\Support\Invoices\DocumentSheet;
use App\Support\Invoices\RevisionDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** The calculation table on the proforma / commercial invoice, and what a change of their total consists of. */
class DocumentSheetTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    private function doc($admin, string $kind): SalesDocument
    {
        return $this->inTenant($admin, fn () => SalesDocument::where('kind', $kind)->firstOrFail());
    }

    private function save(SalesDocument $doc, array $lines, array $sheet, array $more = [])
    {
        return $this->put(route('sales-documents.update', $doc), ['number' => $doc->number, 'doc_date' => $doc->doc_date->toDateString(), 'lines' => $lines, 'sheet' => json_encode($sheet)] + $more);
    }

    public function test_the_whole_calculation_is_on_the_commercial_invoice_and_is_saved_on_it(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $ci = $this->doc($admin, 'commercial');
        foreach (['proforma', 'commercial'] as $kind) {
            $this->get(route('sales-documents.show', $this->doc($admin, $kind)))->assertOk()->assertSee('docSheet(', false)->assertSee('Avtomatik hesablamanı dayandır')->assertSee('Unit Price CCL EUR');
        }
        $this->get(route('sales-documents.show', $this->doc($admin, 'specification')))->assertOk()->assertDontSee('docSheet(', false);

        $cfg = $this->inTenant($admin, fn () => DocumentSheet::config(SalesDocument::find($ci->id)));
        $this->assertSame([true, 10200.0, 3.5], [$cfg['auto'], $cfg['logistics'], $cfg['commission']]);
        $this->assertSame([3200.0, 504.49, 1614368.0], [$cfg['rows'][0]['E'], $cfg['rows'][0]['P'], $cfg['rows'][0]['Q']]);

        $lines = array_map(fn ($l) => ['calc' => json_encode(['n' => ['G' => 4.89, 'I' => 800], 't' => ['I', 'X'], 'b' => ['I' => 831.63]])] + $l, $ci->lines);
        $lines[0]['quantity'] = '3000';
        $lines[0]['total'] = '1';   // the formula's, not typed: quantity × price
        $lines[1]['total'] = '3657000';
        $lines[1]['calc'] = json_encode(['n' => ['G' => 11.08], 't' => ['Q']]);
        $this->save($ci, $lines, ['auto' => true, 'logistics' => 9600, 'commission' => 3.5, 'rate' => 94.8])->assertSessionHasNoErrors();
        $ci = $this->doc($admin, 'commercial');
        $this->assertEquals([1513470, 3657000], [$ci->lines[0]['total'], $ci->lines[1]['total']]);
        $this->assertEquals(['I'], $ci->lines[0]['calc']['t']);
        $this->assertEquals([9600, 10200], [$ci->sheet['logistics'], $ci->sheet['base']['logistics']]);
        $this->assertSame('10200.00', $this->inTenant($admin, fn () => Invoice::find($inv->id))->logistics_amount, 'the seller\'s invoice is not touched');
        $this->get(route('sales-documents.show', $ci))->assertOk();
        $this->assertStringStartsWith('%PDF', $this->get(route('sales-documents.pdf', $ci))->getContent());

        // stopped: the totals stand as they are in the table
        $lines = array_map(fn ($l) => ['calc' => json_encode($l['calc'])] + $l, $ci->lines);
        $lines[2]['total'] = '5';
        $this->save($ci, $lines, ['auto' => false, 'logistics' => 9600, 'commission' => 3.5, 'rate' => 94.8])->assertSessionHasNoErrors();
        $ci = $this->doc($admin, 'commercial');
        $this->assertEquals(5, $ci->lines[2]['total']);
        $this->assertFalse($ci->sheet['auto']);

        // the lines taken again from the specification: the document's own calculation is gone with them
        $this->post(route('sales-documents.refresh', $ci))->assertSessionHas('success');
        $this->assertNull($this->doc($admin, 'commercial')->sheet);
    }

    /** The planned logistics of the Trade is the one of the Commercial Invoice, not only the seller's invoice's. */
    public function test_the_planned_logistics_follows_the_commercial_invoice(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $deal = fn () => \App\Models\Deal::find($inv->deal_id);
        $due = fn () => $this->inTenant($admin, fn () => \App\Support\DealObligations::for($deal())['logistics']['due']['EUR'] ?? null);
        $plan = fn () => $this->inTenant($admin, fn () => \App\Support\Invoices\PlannedLogistics::for(Invoice::find($inv->id), $deal()->salesDocuments)['amount']);
        $sheet = ['auto' => true, 'logistics' => 10200, 'commission' => 3.5, 'rate' => 94.8];
        $this->assertSame(10200.0, $plan());
        $before = $due();

        $pf = $this->doc($admin, 'proforma');
        $this->save($pf, $pf->lines, ['logistics' => 10900] + $sheet)->assertSessionHasNoErrors();
        $this->assertSame(10900.0, $plan());
        $ci = $this->doc($admin, 'commercial');
        $this->save($ci, $ci->lines, ['logistics' => 11000] + $sheet)->assertSessionHasNoErrors();
        $this->assertSame(11000.0, $plan(), 'the Commercial Invoice comes first');
        if ($before !== null) {
            $this->assertEqualsWithDelta($before + 800, $due(), 0.011);
        }
        $this->get(route('deals.show', ['deal' => $inv->deal_id, 'tab' => 'logistics']))->assertOk()->assertSee(num(11000))->assertSee('fakturada '.num(10200));
        $this->assertSame('10200.00', $this->inTenant($admin, fn () => Invoice::find($inv->id))->logistics_amount);

        // typed by hand on the lines: their sum
        $lines = array_map(fn ($l) => ['calc' => json_encode(['n' => ['I' => 1000], 't' => ['I']])] + $l, $ci->lines);
        $this->save($ci, $lines, ['logistics' => 11000] + $sheet)->assertSessionHasNoErrors();
        $this->assertSame(1000.0 * count($lines), $plan());

        // the cost entered on the invoice afterwards is the newer word
        $this->post(route('invoices.logistics', $inv), ['logistics_mode' => 'actual', 'logistics_method' => 'total', 'logistics_amount' => '12000', 'logistics_currency' => 'EUR']);
        $this->assertSame(12000.0, $plan());
    }

    /** Our debt to the seller follows the quantity and the purchase price corrected on the proforma or the commercial invoice — once. */
    public function test_the_debt_to_the_seller_follows_the_purchase_side(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $due = fn () => $this->inTenant($admin, fn () => \App\Support\DealObligations::for(\App\Models\Deal::find($inv->deal_id))['seller']['due']['EUR']);
        $this->assertSame(191922.0, $due());
        $sheet = ['auto' => true, 'logistics' => 10200, 'commission' => 3.5, 'rate' => 94.8];
        $post = fn (SalesDocument $doc) => array_map(function ($l, $r) {
            $n = (array) $r['n'];

            return ['calc' => json_encode(['n' => ['G' => $n['G'], 'H' => $n['H'] ?? round($n['G'] * $r['E'], 2)], 't' => array_values(array_intersect($r['t'], ['H']))])] + $l;
        }, $doc->lines, $this->inTenant($admin, fn () => DocumentSheet::config(SalesDocument::find($doc->id)))['rows']);
        $first = $post($pf = $this->doc($admin, 'proforma'));
        $g = json_decode($first[0]['calc'], true)['n']['G'];

        // our own price alone is not the seller's
        $lines = $first;
        $lines[0]['unit_price'] = $lines[0]['unit_price'] + 1;
        $this->save($pf, $lines, $sheet)->assertSessionHasNoErrors();
        $this->assertSame(191922.0, $due());

        // 200 fewer on the proforma, then the same on the commercial invoice: once
        $lines[0]['quantity'] = $lines[0]['quantity'] - 200;
        $less = round(200 * $g, 2);
        $this->save($pf, $lines, $sheet)->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, 'Satıcıya borc da dəyişdi'));
        $this->assertEqualsWithDelta(191922 - $less, $due(), 0.011);
        $lines = $post($ci = $this->doc($admin, 'commercial'));
        $lines[0]['quantity'] = $lines[0]['quantity'] - 200;
        $this->save($ci, $lines, $sheet, ['adjust_seller' => '1'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(191922 - $less, $due(), 0.011, 'not twice, and not by the share either');

        // the purchase price corrected on the commercial invoice
        $lines = $post($this->doc($admin, 'commercial'));
        $c = json_decode($lines[0]['calc'], true);
        $c['n']['G'] += 0.5;
        $lines[0]['calc'] = json_encode($c);
        $this->save($ci, $lines, $sheet)->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(191922 - $less + 0.5 * $lines[0]['quantity'], $due(), 0.011);
        $this->get(route('sales-documents.show', $ci))->assertOk()->assertSee('satıcıya olan borc da buna uyğun dəyişəcək');

        // taken again from the specification: as the seller's invoice has it
        $this->post(route('sales-documents.refresh', $ci))->assertSessionHas('success');
        $this->assertEqualsWithDelta(191922, $due(), 0.011);
    }

    public function test_the_three_steps_are_on_the_document_and_belong_to_it(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $ci = $this->doc($admin, 'commercial');
        $this->get(route('sales-documents.show', $ci))->assertOk()->assertSee('Hesablama addımları')->assertSee('EUR → RUB konvertasiya')->assertSee('CB EUR')->assertSee('Proq RUB')->assertSee("askRound('N'", false);
        $config = fn () => $this->inTenant($admin, fn () => DocumentSheet::config(SalesDocument::find($ci->id)));
        $this->assertSame(['source' => 'forecast', 'date' => today()->addDays(5)->toDateString(), 'base' => '2,0005', 'target' => '0,0211'], $config()['fx']);

        $sheet = ['auto' => true, 'logistics' => 10200, 'commission' => 3.5, 'rate' => 95, 'round' => ['N' => 1, 'Q' => 0, 'X' => 3],
            'fx' => ['source' => 'forecast', 'date' => today()->toDateString(), 'base' => 1.9, 'target' => 0.02]];
        $this->save($ci, $ci->lines, $sheet)->assertSessionHasNoErrors();
        $this->assertEquals(['N' => 1, 'Q' => 0], (array) $config()['round']);
        $this->assertSame(['source' => 'forecast', 'date' => today()->toDateString(), 'base' => '1,9000', 'target' => '0,0200'], $config()['fx']);
        $line = $this->doc($admin, 'commercial')->lines[0];
        $this->assertEquals(round($line['quantity'] * $line['unit_price']), $line['total']);
        $this->assertEqualsWithDelta(2.0005, (float) $this->inTenant($admin, fn () => Invoice::find($inv->id))->fx_base_azn, 1e-9, 'the seller\'s invoice is not touched');
        $this->get(route('sales-documents.show', $ci))->assertOk();
    }

    /** An advance paid at the proforma's rate stays at it on the commercial invoice; the page is given both. */
    public function test_the_advance_of_the_buyer_is_on_the_commercial_invoice(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $pf = $this->doc($admin, 'proforma');
        $ci = $this->doc($admin, 'commercial');
        $this->get(route('sales-documents.show', $ci))->assertOk()->assertSee('Alıcının avansı')->assertSee('Proformanın məzənnəsi');
        $this->get(route('sales-documents.show', $pf))->assertOk()->assertDontSee('Alıcının avansı');

        $advance = fn (?array $pay) => $this->inTenant($admin, fn () => DocumentSheet::advance(SalesDocument::find($ci->id), $pay));
        $start = $advance(['paid' => ['RUB' => 5000000.0]]);
        $this->assertSame([true, 5000000.0, 5000000.0], [$start['withAdvance'], $start['paid'], $start['advance']]);
        $this->assertEqualsWithDelta(2.0005 / 0.0211, $start['proforma_rate'], 1e-6);
        $this->assertSame(0.0, $advance(null)['advance']);
        $this->assertSame(['withAdvance' => false], $this->inTenant($admin, fn () => DocumentSheet::advance(SalesDocument::find($pf->id), null)));

        $sheet = ['auto' => true, 'logistics' => 10200, 'commission' => 3.5, 'rate' => 93.1, 'advance' => 4000000, 'proforma_rate' => 94.81];
        $this->save($ci, array_map(fn ($l) => ['unit_price' => $l['unit_price'] - 1] + $l, $ci->lines), $sheet)->assertSessionHasNoErrors();
        $ci = $this->doc($admin, 'commercial');
        $this->assertEquals([4000000, 94.81], [$ci->sheet['advance'], $ci->sheet['proforma_rate']]);
        // a saved one keeps its figure and only shows what came
        $this->assertSame([5000000.0, 4000000.0, 94.81], [($a = $advance(['paid' => ['RUB' => 5000000.0]]))['paid'], $a['advance'], $a['proforma_rate']]);
        $details = $this->inTenant($admin, fn () => RevisionDetails::for(SalesDocumentRevision::with('document')->where('sales_document_id', $ci->id)->get()));
        $this->assertContains('Avans (RUB)', array_column(array_values($details)[0]['inputs'], 'label'));

        // the proforma keeps no advance
        $this->save($pf, $pf->lines, $sheet)->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('advance', $this->doc($admin, 'proforma')->sheet);
    }

    public function test_own_rows_can_be_added_to_the_totals(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $pf = $this->doc($admin, 'proforma');
        $lines = $pf->linesTotal();
        $this->get(route('sales-documents.show', $pf))->assertOk()->assertSee('Sətir əlavə et');
        $sheet = ['auto' => true, 'logistics' => 10200, 'commission' => 3.5, 'rate' => 94.8];
        $this->save($pf, $pf->lines, $sheet, ['freight' => '100', 'extra_rows' => [['label' => 'Discount', 'amount' => '-1 000,50'], ['label' => '', 'amount' => ''], ['label' => 'Packing', 'amount' => '200']]])->assertSessionHasNoErrors();
        $pf = $this->doc($admin, 'proforma');
        $this->assertEquals([['label' => 'Discount', 'amount' => -1000.5], ['label' => 'Packing', 'amount' => 200]], $pf->extra_rows);
        $this->assertEqualsWithDelta($lines + 100 - 1000.5 + 200, (float) $pf->total, 0.001);
        $this->assertSame((float) $pf->total, $pf->grandTotal());
        foreach (['pdf.red.proforma', 'pdf.proforma'] as $view) {
            $html = view($view, ['doc' => $pf, 'marks' => [], 'logo' => null])->render();
            $this->assertStringContainsString('Discount:', $html);
        }
        $this->assertStringStartsWith('%PDF', $this->get(route('sales-documents.pdf', $pf))->getContent());
        $details = $this->inTenant($admin, fn () => RevisionDetails::for(SalesDocumentRevision::with('document')->where('sales_document_id', $pf->id)->get()));
        $this->assertStringContainsString('Discount', json_encode($details));

        // the commercial invoice taken again follows the proforma's rows; a row without a name is refused
        $ci = $this->doc($admin, 'commercial');
        $this->post(route('sales-documents.refresh', $ci))->assertSessionHas('success');
        $this->assertCount(2, $this->doc($admin, 'commercial')->extra_rows);
        $posted = array_map(fn ($l) => ['calc' => json_encode($l['calc'])] + $l, $pf->lines);
        $this->save($pf, $posted, $sheet, ['extra_rows' => [['label' => '', 'amount' => '5']]])->assertSessionHasErrors('extra_rows.0.label');
        // removed
        $this->save($pf, $posted, $sheet)->assertSessionHasNoErrors();
        $this->assertNull($this->doc($admin, 'proforma')->extra_rows);
    }

    public function test_another_line_number_alone_does_not_ask_for_an_update(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $pf = $this->doc($admin, 'proforma');
        $stale = fn (array $lines) => $this->inTenant($admin, function () use ($pf, $lines) {
            $doc = SalesDocument::find($pf->id);
            $doc->lines = $lines;

            return app(\App\Support\Invoices\SalesDocumentBuilder::class)->isStale($doc);
        });
        $this->assertFalse($stale($pf->lines));
        $this->assertFalse($stale(array_map(fn ($l) => ['n' => $l['n'] * 10] + $l, $pf->lines)));
        $this->assertTrue($stale(array_map(fn ($l) => ['unit_price' => $l['unit_price'] + 1] + $l, $pf->lines)));
        $this->assertTrue($stale(array_slice($pf->lines, 1)));
        $this->assertFalse($stale(array_reverse($pf->lines)), 'only dragged into another order');
    }

    public function test_the_goods_are_dragged_into_another_order(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $config = fn () => $this->inTenant($admin, fn () => DocumentSheet::config(SalesDocument::find($this->doc($admin, 'proforma')->id)));
        $before = $config();
        $items = $this->inTenant($admin, fn () => $inv->items()->get());
        $order = $items->pluck('id')->reverse()->values()->all();
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('x-sort-rows.save', false);

        // the seller's invoice: saved at once, numbered 1…n, the figures as they were
        $this->patchJson(route('invoices.items.order', $inv), ['order' => $order])->assertOk()->assertJson(['ok' => true]);
        $now = $this->inTenant($admin, fn () => $inv->items()->get());
        $this->assertSame($order, $now->pluck('id')->all());
        $this->assertSame(range(1, count($order)), $now->map(fn ($it) => (int) $it->line_no)->all());
        $this->assertSame((float) $items->sum('total'), (float) $now->sum('total'));
        // the proforma made before keeps its order, and every line its own purchase price
        $this->assertEquals($before['rows'], $config()['rows']);

        // a line missing, someone else's or twice: nothing moves
        foreach ([array_slice($order, 1), array_merge(array_slice($order, 1), [999999]), array_merge(array_slice($order, 1), [$order[1]])] as $bad) {
            $this->patchJson(route('invoices.items.order', $inv), ['order' => $bad])->assertOk()->assertJson(['ok' => false]);
        }
        $this->assertSame($order, $this->inTenant($admin, fn () => $inv->items()->get())->pluck('id')->all());

        // the document: its lines are saved as they stand on the page
        $pf = $this->doc($admin, 'proforma');
        $this->get(route('sales-documents.show', $pf))->assertOk()->assertSee('x-sort-rows="place(from, to)"', false);
        $this->get(route('sales-documents.show', $this->doc($admin, 'specification')))->assertOk()->assertSee('x-sort-rows=', false);
        $lines = array_map(fn ($l) => ['calc' => json_encode(['n' => ['G' => 1], 't' => []])] + $l, array_reverse($pf->lines));
        $this->save($pf, $lines, ['auto' => true, 'logistics' => 10200, 'commission' => 3.5, 'rate' => 94.8])->assertSessionHasNoErrors();
        $saved = $this->doc($admin, 'proforma');
        $this->assertSame(array_reverse(array_column($pf->lines, 'description')), array_column($saved->lines, 'description'));
        $this->assertSame(range(1, count($lines)), array_column($saved->lines, 'n'));
        $this->assertSame((float) $pf->total, (float) $saved->total);
    }

    public function test_the_other_documents_follow_the_order_only_when_asked(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $names = fn (string $kind) => array_column($this->doc($admin, $kind)->lines, 'description');
        $packed = fn () => array_map(fn ($r) => [$r['cells'][0], $r['cells'][1]], $this->doc($admin, 'packing')->packing_table['rows']);
        $seller = fn () => $this->inTenant($admin, fn () => $inv->items()->get())->pluck('description')->all();
        $first = $seller();
        $n = count($first);
        $pf = $this->doc($admin, 'proforma');
        $this->get(route('sales-documents.show', $pf))->assertOk()->assertSee('x-ask-order="moved()"', false)->assertSee('Digər sənədlərdə də bu sıralama olsun?');
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('data-ask', false)->assertSee('Digər sənədlərdə də bu sıralama olsun?');

        // the last line first on the proforma: «Xeyr» — only there
        $post = fn (SalesDocument $doc, string $others) => $this->save($doc, array_map(fn ($i) => ['was' => (string) $i, 'calc' => json_encode(['n' => ['G' => 1], 't' => []])] + $doc->lines[$i],
            [$n - 1, ...range(0, $n - 2)]), ['auto' => true, 'logistics' => 10200, 'commission' => 3.5, 'rate' => 94.8], ['reorder_others' => $others])->assertSessionHasNoErrors();
        $post($pf, '0');
        $moved = [$first[$n - 1], ...array_slice($first, 0, $n - 1)];
        $this->assertSame($moved, $names('proforma'));
        $this->assertSame([$first, $first, $first], [$names('commercial'), $names('specification'), $seller()]);

        // on the Commercial Invoice with «Bəli»: everywhere, no figure changes
        $total = [(float) $this->doc($admin, 'specification')->total, (float) $this->inTenant($admin, fn () => Invoice::find($inv->id))->total];
        $post($this->doc($admin, 'commercial'), '1');
        foreach (['commercial', 'specification', 'proforma'] as $kind) {
            $this->assertSame($moved, $names($kind), $kind);
            $this->assertSame(range(1, $n), array_column($this->doc($admin, $kind)->lines, 'n'));
        }
        $this->assertSame($moved, $seller());
        $this->assertSame(array_map(fn ($d, $i) => [(string) ($i + 1), $d], $moved, array_keys($moved)), $packed());
        $this->assertSame($total, [(float) $this->doc($admin, 'specification')->total, (float) $this->inTenant($admin, fn () => Invoice::find($inv->id))->total]);

        // from the seller's invoice
        $ids = $this->inTenant($admin, fn () => $inv->items()->get())->pluck('id')->all();
        $this->patchJson(route('invoices.items.order', $inv), ['order' => [...array_slice($ids, 1), $ids[0]], 'others' => true])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame([$first, $first, $first, $first], [$seller(), $names('proforma'), $names('specification'), $names('commercial')]);
    }

    public function test_a_new_number_or_date_of_the_commercial_invoice_goes_to_the_ticked_documents(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $ci = $this->doc($admin, 'commercial');
        $id = fn (string $kind) => $this->doc($admin, $kind)->id;
        $is = fn (string $kind) => [$this->doc($admin, $kind)->number, $this->doc($admin, $kind)->doc_date->toDateString()];
        $old = ['packing' => $is('packing'), 'specification' => $is('specification'), 'proforma' => $is('proforma')];
        $this->get(route('sales-documents.show', $ci))->assertOk()->assertSee('data-fields=', false)->assertSee('Bu dəyişiklik digər sənədlərdə də olsun?');
        $this->get(route('sales-documents.show', $id('proforma')))->assertOk()->assertDontSee('data-fields=', false);
        $save = fn (array $more) => $this->put(route('sales-documents.update', $ci), $more + ['number' => $ci->number, 'doc_date' => $ci->doc_date->toDateString(), 'lines' => $ci->lines])->assertSessionHasNoErrors();

        $save(['number' => 'CI-77']);   // «Xeyr»
        $this->assertSame('CI-77', $this->doc($admin, 'commercial')->number);
        $this->assertSame($old, ['packing' => $is('packing'), 'specification' => $is('specification'), 'proforma' => $is('proforma')]);

        // «Bəli»: the number on two of them, the date on one; an id of nothing here is ignored
        $save(['number' => 'CI-78', 'doc_date' => '2026-03-09', 'apply_others' => ['number' => [$id('packing'), $id('specification'), 999999], 'doc_date' => [$id('proforma')]]]);
        $this->assertSame(['CI-78', '2026-03-09'], $is('commercial'));
        $this->assertSame(['CI-78', $old['packing'][1]], $is('packing'));
        $this->assertSame(['CI-78', $old['specification'][1]], $is('specification'));
        $this->assertSame([$old['proforma'][0], '2026-03-09'], $is('proforma'));
    }

    public function test_the_same_goods_are_found_by_quantity_and_an_unknown_line_stays_last(): void
    {
        $l = fn ($d, $q) => ['description' => $d, 'quantity' => $q];
        $before = [$l('A', 1), $l('A', 2), $l('B', 3)];
        $this->assertSame([1, 2, 0], \App\Support\Invoices\LineOrder::arrange([$l('A', 1), $l('A', 2), $l('B', 3)], $before, [1, 2, 0]));
        $this->assertSame([3, 2, 0, 1], \App\Support\Invoices\LineOrder::arrange([$l('A', 1), $l('NEW', 5), $l('A', 2), $l('b ', 3)], $before, [2, 1, 0]));
        $this->assertSame([2, 0, 1], \App\Support\Invoices\LineOrder::arrange([$l('Товар 1', 1), $l('Товар 2', 2), $l('Товар 3', 3)], $before, [2, 0, 1]), 'other names: by their place');
        $this->assertNull(\App\Support\Invoices\LineOrder::arrange($before, $before, [0, 1, 2]));
    }

    public function test_a_change_shows_what_was_changed(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $this->travel(5)->minutes();
        $this->post(route('invoices.logistics', $inv), ['logistics_mode' => 'actual', 'logistics_method' => 'total', 'logistics_amount' => '9600', 'logistics_currency' => 'EUR']);
        $pf = $this->doc($admin, 'proforma');
        $this->post(route('sales-documents.refresh', $pf));
        $this->travel(5)->minutes();
        $ci = $this->doc($admin, 'commercial');
        $lines = array_map(fn ($l) => ['calc' => json_encode(['n' => ['I' => 700], 't' => ['I'], 'b' => ['I' => 831.63]])] + $l, $ci->lines);
        $lines[0]['quantity'] = 3000;
        unset($lines[8]);
        $this->save($ci, $lines, ['auto' => true, 'logistics' => 10200, 'commission' => 4, 'rate' => 94.8], ['freight' => '100'])->assertSessionHasNoErrors();

        [$a, $b] = $this->inTenant($admin, function () {
            $all = SalesDocumentRevision::with('document')->orderBy('id')->get();
            $d = RevisionDetails::for($all);

            return [$d[$all[0]->id], $d[$all[1]->id]];
        });
        $this->assertSame(['10'."\u{00A0}".'200,00', '9'."\u{00A0}".'600,00'], [$a['source'][0]['before'], $a['source'][0]['after']], 'the logistics cost changed in the calculation');
        $this->assertContains('Unit Price RUB', array_column($a['lines'][0]['changes'], 'label'));
        $this->assertSame(['3,50', '4,00'], [collect($b['inputs'])->firstWhere('label', 'Komissiya faizi (%)')['before'], collect($b['inputs'])->firstWhere('label', 'Komissiya faizi (%)')['after']]);
        $this->assertSame(['Quantity', 'Logistics', 'Total Price RUB'], array_column($b['lines'][0]['changes'], 'label'));
        $this->assertSame('removed', collect($b['lines'])->last()['state']);

        $this->get(route('deals.show', [$inv->deal_id, 'tab' => 'invoices']))->assertOk()->assertSee('Ətraflı bax')->assertSee('Hesablamada dəyişən rəqəmlər')->assertSee('Dəyişən sətirlər');
    }

    public function test_the_commission_total_is_the_total_times_the_percent(): void
    {
        [$admin, $inv] = $this->calculated();
        foreach (['2,5', '3,3333', '1,0007', '0,0071'] as $rate) {
            $this->post(route('invoices.commission', $inv), ['commission_rate' => $rate])->assertSessionHasNoErrors();
            $this->assertEqualsWithDelta(round(191922 * (float) str_replace(',', '.', $rate) / 100, 2), (float) $this->inTenant($admin, fn () => Invoice::find($inv->id)->commission_total), 0.001, $rate);
        }
    }
}
