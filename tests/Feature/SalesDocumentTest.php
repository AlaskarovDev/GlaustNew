<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\SalesDocument;
use App\Support\RuMoney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** Proforma (EN) + specification (RU) for the buyer: generated from the calculation, then editable. */
class SalesDocumentTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    public function test_documents_are_created_when_the_calculation_completes(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->assertSame(0, $this->inTenant($admin, fn () => SalesDocument::count()), 'nothing before the RUB step');
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('avtomatik yaranacaq');

        $this->applyRub($inv)->assertSessionHasNoErrors()->assertSessionHas('documents_created');
        [$pf, $sp] = $this->inTenant($admin, fn () => [SalesDocument::where('kind', 'proforma')->firstOrFail(), SalesDocument::where('kind', 'specification')->firstOrFail()]);

        // Proforma = the PROFORMA sheet: P as unit price, P × E as total, 19 800 178.00 in all.
        $this->assertSame([504.49, 1143.1, 1143.1, 1143.1, 1143.1, 1508.31, 2310.96, 1614.57, 688.13], array_map(fn ($l) => (float) $l['unit_price'], $pf->lines));
        $this->assertSame(1614368.0, (float) $pf->lines[0]['total']);
        $this->assertSame(19800178.0, $pf->grandTotal());
        $this->assertSame('03CCLRU/010223', $pf->contract_number);
        $this->assertSame('09.02.2023', $pf->contract_date);
        $this->assertStringContainsString('CCL Kontur LLC', $pf->customer_block);
        $this->assertStringStartsWith('P1/', $pf->number);

        // Specification: same number, Russian units.
        $this->assertSame($pf->number, $sp->number);
        $this->assertSame('кг', $sp->lines[0]['uom']);
        $this->assertSame('100% предоплата', $sp->payment_terms);

        // Re-applying a step never overwrites existing (possibly edited) documents.
        $this->applyRub($inv)->assertSessionMissing('documents_created');
        $this->assertSame(4, $this->inTenant($admin, fn () => SalesDocument::count()), 'proforma, specification, commercial invoice, packing list');

        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('Alıcı üçün sənədlər')->assertSee($pf->number)
            ->assertSee('Satıcının fakturası')->assertSee(money(191922, 'EUR'))->assertSee('Alıcıya fakturamız')->assertSee(money(19800178, 'RUB'))->assertSee('AZN ilə göstər');
        $this->get(route('deals.show', $inv->deal_id))->assertOk()->assertSee('Proforma Invoice');
    }

    public function test_pdfs_render_from_the_current_state(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        foreach ($this->inTenant($admin, fn () => SalesDocument::all()) as $doc) {
            $this->get(route('sales-documents.show', $doc))->assertOk()->assertSee('Redaktə edilə bilən sənəd');
            $res = $this->get(route('sales-documents.pdf', $doc));
            $res->assertOk();
            $this->assertStringStartsWith('%PDF', $res->getContent());
            $this->assertStringContainsString('attachment', (string) $res->headers->get('content-disposition'));
            $this->assertStringContainsString('inline', (string) $this->get(route('sales-documents.pdf', [$doc, 'inline' => 1]))->headers->get('content-disposition'));
        }
        $this->assertSame('девятнадцать миллионов восемьсот тысяч сто семьдесят восемь рублей ноль копеек', RuMoney::words(19800178));
    }

    /** The SP sheet's hand edits: line 8 → 1614.92, line 9 → 7960 м2 × 69.15 — total kept at 19 800 178. */
    public function test_specification_lines_are_editable_and_history_is_kept(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $sp = $this->inTenant($admin, fn () => SalesDocument::where('kind', 'specification')->firstOrFail());

        $lines = $sp->lines;
        $lines[7]['unit_price'] = '1614,92';
        $lines[8] = ['description' => $lines[8]['description'], 'hs_code' => $lines[8]['hs_code'], 'uom' => 'м2', 'quantity' => '7 960', 'unit_price' => '69,15'];
        $this->put(route('sales-documents.update', $sp), [
            'number' => $sp->number, 'doc_date' => $sp->doc_date->toDateString(), 'contract_number' => $sp->contract_number, 'contract_date' => $sp->contract_date,
            'payment_terms' => '100% предоплата', 'delivery_terms' => 'DAP 21 недель (150 календарных дней)',
            'seller_signatory' => 'Генеральный директор Gadirov Ayaz', 'buyer_signatory' => 'Генеральный директор Батыркаев М.Х.',
            'lines' => $lines,
        ])->assertSessionHasNoErrors();

        $sp = $this->inTenant($admin, fn () => SalesDocument::find($sp->id));
        $this->assertSame(322984.0, (float) $sp->lines[7]['total']);
        $this->assertSame(550434.0, (float) $sp->lines[8]['total']);
        $this->assertSame(19800178.0, (float) $sp->total, 'same as the proforma, as on the SP sheet');
        $this->assertSame('Генеральный директор Gadirov Ayaz', $sp->seller_signatory);

        $this->assertTrue($this->inTenant($admin, fn () => AuditLog::where('auditable_type', 'sales_document')->where('auditable_id', $sp->id)->where('action', 'updated')->exists()));
        $this->get(route('sales-documents.show', $sp))->assertOk()->assertSee('Hesablamadan yenilə')->assertSee('Gadirov Ayaz');
        $this->assertStringStartsWith('%PDF', $this->get(route('sales-documents.pdf', $sp))->getContent());

        // A line can be removed; an empty document is refused.
        $this->put(route('sales-documents.update', $sp), ['number' => $sp->number, 'doc_date' => $sp->doc_date->toDateString(), 'lines' => []])
            ->assertSessionHasErrors('lines');

        // Refresh puts the calculation back; header fields stay.
        $this->post(route('sales-documents.refresh', $sp))->assertSessionHasNoErrors();
        $sp = $this->inTenant($admin, fn () => SalesDocument::find($sp->id));
        $this->assertSame(1614.57, (float) $sp->lines[7]['unit_price']);
        $this->assertSame('Генеральный директор Gadirov Ayaz', $sp->seller_signatory);
    }

    /** «Sətir təsvirləri»: the AI guesses the line under each good's name; it is saved with the line, printed as a second row and kept by a refresh. */
    public function test_specification_line_notes(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $sp = $this->inTenant($admin, fn () => SalesDocument::where('kind', 'specification')->firstOrFail());
        $this->get(route('sales-documents.show', $sp))->assertOk()->assertSee('data-testid="line-notes"', false);

        $lines = $sp->lines;
        $lines[0]['note'] = 'самоклеящаяся плёнка в рулонах';
        $this->put(route('sales-documents.update', $sp), ['number' => $sp->number, 'doc_date' => $sp->doc_date->toDateString(), 'lines' => $lines])->assertSessionHasNoErrors();
        $sp = $this->inTenant($admin, fn () => SalesDocument::find($sp->id));
        $this->assertSame('самоклеящаяся плёнка в рулонах', $sp->lines[0]['note']);
        $this->assertArrayNotHasKey('note', $sp->lines[1], 'an empty description is not kept');
        $this->inTenant($admin, function () use ($sp) {
            foreach (['pdf.specification' => ['logo' => null], 'pdf.red.specification' => ['marks' => []]] as $view => $more) {
                $html = view($view, ['doc' => $sp] + $more)->render();
                $this->assertStringContainsString('самоклеящаяся плёнка в рулонах', $html);
                $this->assertStringContainsString('rowspan="2"', $html, $view);
            }
        });
        $this->assertStringStartsWith('%PDF', $this->get(route('sales-documents.pdf', $sp))->getContent());

        // the calculation put back: the good keeps its description
        $this->post(route('sales-documents.refresh', $sp))->assertSessionHasNoErrors();
        $this->assertSame('самоклеящаяся плёнка в рулонах', $this->inTenant($admin, fn () => SalesDocument::find($sp->id))->lines[0]['note']);

        // the AI's guess for every line, in the order sent
        config(['services.anthropic.key' => 'sk-ant-test']);
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory);
        \Illuminate\Support\Facades\Http::fake(['api.anthropic.com/*' => \Illuminate\Support\Facades\Http::response(['id' => 'm', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode(['notes' => ['самоклеящаяся плёнка в рулонах.', 'самоклеящаяся бумага в рулонах']])]],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5]])]);
        $items = [['name' => 'PP NG TOP WHITE S445N-BG45WH FSC', 'uom' => 'м2'], ['name' => 'THERMAL 200RDX/L NP FSC', 'uom' => 'м2']];
        $this->postJson(route('ajax.line-notes'), ['items' => $items])->assertOk()
            ->assertExactJson(['ok' => true, 'notes' => ['самоклеящаяся плёнка в рулонах', 'самоклеящаяся бумага в рулонах']]);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_contains($r->data()['system'] ?? '', 'Спецификация') && str_contains($r->data()['messages'][0]['content'] ?? '', 'THERMAL'));
        // an answer of another length is refused (200 {ok:false})
        $this->postJson(route('ajax.line-notes'), ['items' => [$items[0]]])->assertOk()->assertJson(['ok' => false]);
    }

    /** Every buyer's document downloads as Excel too: the goods as numbers, TOTAL a formula that comes to the PDF's figure. */
    public function test_documents_download_as_excel(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $docs = $this->inTenant($admin, fn () => SalesDocument::all()->keyBy('kind'));
        $sp = $docs['specification'];
        $lines = $sp->lines;
        $lines[0]['note'] = 'самоклеящаяся плёнка в рулонах';
        $this->put(route('sales-documents.update', $sp), ['number' => $sp->number, 'doc_date' => $sp->doc_date->toDateString(), 'lines' => $lines])->assertSessionHasNoErrors();

        foreach (['proforma' => 'Proforma', 'commercial' => 'Commercial Invoice', 'specification' => 'Specification', 'packing' => 'Packing List'] as $kind => $file) {
            $res = $this->get(route('sales-documents.xlsx', $docs[$kind]))->assertOk();
            $this->assertStringContainsString('spreadsheetml', $res->headers->get('Content-Type'));
            $this->assertStringContainsString($file.' ', $res->headers->get('Content-Disposition'));
            $path = tempnam(sys_get_temp_dir(), 'doc').'.xlsx';
            file_put_contents($path, $res->streamedContent());
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
            @unlink($path);
            $cells = [];
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->getCellIterator() as $c) {
                    $cells[] = [$c->getCoordinate(), $c->getValue(), $c->getCalculatedValue()];
                }
            }
            $text = implode("\n", array_map(fn ($c) => (string) $c[1], $cells));
            $doc = $this->inTenant($admin, fn () => SalesDocument::find($docs[$kind]->id));
            if ($kind === 'packing') {
                $this->assertStringContainsString('TOTAL', $text);
                $this->assertStringContainsString($doc->number, $text);

                continue;
            }
            $this->assertStringContainsString($doc->lines[0]['description'], $text, $kind);
            $label = $kind === 'specification' ? 'ИТОГО:' : 'TOTAL ('.$doc->currency.')';
            $at = array_search($label, array_column($cells, 1), true);
            $this->assertNotFalse($at, $kind.': '.$label);
            $row = (int) preg_replace('/\D/', '', $cells[$at][0]);
            $total = collect($cells)->first(fn ($c) => (int) preg_replace('/\D/', '', $c[0]) === $row && is_string($c[1]) && str_starts_with($c[1], '='));
            $this->assertNotNull($total, $kind.': the total is a formula');
            $this->assertEqualsWithDelta($doc->grandTotal(), (float) $total[2], 0.005, $kind);
            if ($kind === 'specification') {
                $this->assertStringContainsString('самоклеящаяся плёнка в рулонах', $text);
            }
        }
    }

    /** «Proformaya çevir»: the Commercial Invoice as it stands becomes proforma v2; it stays itself; the system follows v2. */
    public function test_commercial_invoice_turns_into_the_next_proforma(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        [$pf, $ci] = $this->inTenant($admin, fn () => [SalesDocument::where('kind', 'proforma')->firstOrFail(), SalesDocument::where('kind', 'commercial')->firstOrFail()]);
        $billed = $this->inTenant($admin, fn () => \App\Support\DealObligations::for(\App\Models\Deal::find($ci->deal_id))['buyer']['billed']);
        $this->get(route('sales-documents.show', $ci))->assertOk()->assertSee('data-testid="to-proforma"', false);
        $this->get(route('sales-documents.show', $pf))->assertOk()->assertDontSee('data-testid="to-proforma"', false);

        $this->post(route('sales-documents.to-proforma', $ci))->assertRedirect(route('sales-documents.show', $ci))->assertSessionHas('success');
        $this->post(route('sales-documents.to-proforma', $pf))->assertSessionHas('error');

        $this->inTenant($admin, function () use ($pf, $ci, $billed) {
            $v2 = SalesDocument::where('kind', 'proforma')->where('version', 2)->firstOrFail();
            $this->assertSame($pf->number.' v2', $v2->number);
            $this->assertSame($ci->lines, $v2->lines);
            $this->assertSame($ci->grandTotal(), $v2->grandTotal());
            $this->assertNotNull(SalesDocument::find($ci->id), 'the Commercial Invoice stays');
            $this->assertNotNull(SalesDocument::find($pf->id), 'the first proforma is kept');
            $this->assertSame(4, SalesDocument::current()->count(), 'v1 is left out of what the system follows');
            $this->assertTrue($pf->fresh()->isSuperseded());
            $deal = \App\Models\Deal::find($ci->deal_id);
            $this->assertSame($v2->id, SalesDocument::proformaOf($deal->salesDocuments, $ci->source_invoice_id)->id);
            $this->assertSame($billed, \App\Support\DealObligations::for($deal)['buyer']['billed'], 'not billed twice');
        });
        $this->get(route('deals.show', [$ci->deal_id, 'tab' => 'invoices']))->assertOk()->assertSee($pf->number.' v2');

        // again: v3, from the same number
        $this->post(route('sales-documents.to-proforma', $ci))->assertSessionHas('success');
        $this->assertSame($pf->number.' v3', $this->inTenant($admin, fn () => SalesDocument::where('kind', 'proforma')->where('version', 3)->value('number')));
    }

    public function test_deleted_documents_can_be_recreated_and_other_tenants_cannot_see_them(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $pf = $this->inTenant($admin, fn () => SalesDocument::where('kind', 'proforma')->firstOrFail());

        $other = $this->makeCompany('Digər MMC', 'other@test.az');
        $this->actingAs($other)->get(route('sales-documents.show', $pf))->assertNotFound();
        $this->actingAs($other)->get(route('sales-documents.pdf', $pf))->assertNotFound();

        $this->actingAs($admin)->delete(route('sales-documents.destroy', $pf))->assertRedirect();
        $this->assertSame(3, $this->inTenant($admin, fn () => SalesDocument::count()));
        $this->post(route('invoices.documents', $inv))->assertSessionHas('success');
        $this->assertSame(4, $this->inTenant($admin, fn () => SalesDocument::count()));
        $this->assertSame(1, $this->inTenant($admin, fn () => Invoice::count()));
    }

    /** Packing List (PL sheet): created with the proforma and the commercial invoice (its number), products in pallet 1, pallets edited by hand. */
    public function test_packing_list_in_our_pl_form(): void
    {
        config(['glaust.invoice_approval_flow' => false]);
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        [$pf, $ci, $pl] = $this->inTenant($admin, fn () => [SalesDocument::where('kind', 'proforma')->firstOrFail(), SalesDocument::where('kind', 'commercial')->firstOrFail(), SalesDocument::where('kind', 'packing')->firstOrFail()]);
        $this->assertSame($ci->number, $pl->number);

        // the PL sheet: No | Description | HS Code | QTY | UOM | Netto (kg) | Brutto (kg) | N of Pallets, a row per product of the proforma
        $t = $pl->packing_table;
        $this->assertSame(['No', 'Description', 'HS Code', 'QTY', 'UOM', 'Netto (kg)', 'Brutto (kg)', 'N of Pallets'], array_column($t['columns'], 'label'));
        $this->assertCount(count($pf->lines), $t['rows']);
        $this->assertSame(['1', $pf->lines[0]['description'], (string) $pf->lines[0]['hs_code']], array_slice($t['rows'][0]['cells'], 0, 3));
        $this->assertSame((float) $pf->lines[0]['quantity'], (float) $t['rows'][0]['cells'][3]);

        $this->actingAs($admin)->get(route('sales-documents.show', $pl))->assertOk()->assertSee('Packing List')->assertSee('Proforma ilə yoxlama')->assertSee('N of Pallets');
        $t['rows'][0]['cells'][5] = '20010';
        $t['rows'][0]['cells'][6] = '20 530,5';
        $t['rows'][0]['cells'][7] = '26';
        $this->put(route('sales-documents.update', $pl), ['number' => $pl->number, 'doc_date' => today()->toDateString(), 'table_json' => json_encode($t)])->assertSessionHasNoErrors();
        $pl = $this->inTenant($admin, fn () => SalesDocument::find($pl->id));
        $this->assertSame(['pallets' => 26, 'weight' => 20530.5, 'packed' => 20010.0], $pl->packingTotals(), 'TOTAL left empty: the sums of the rows');
        $this->assertSame('26 palet · '.num(20530.5).' kg', $pl->summary());
        $this->put(route('sales-documents.update', $pl), ['number' => 'X', 'doc_date' => today()->toDateString()])->assertSessionHasErrors('table_json');

        $pdf = $this->get(route('sales-documents.pdf', $pl));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
        $html = view('pdf.packing', ['doc' => $pl, 'logo' => null, 'company' => $admin->company])->render();
        $this->assertStringContainsString('BUYER:', $html);
        $this->assertStringContainsString('20530.5', $html);
        $this->assertStringContainsString('>TOTAL<', $html);

        // a list kept the old way (pallets) opens in our form
        $this->inTenant($admin, fn () => SalesDocument::whereKey($pl->id)->update(['packing_table' => null,
            'lines' => json_encode([['title' => 'Pallet №1', 'packing' => '', 'weight' => 905, 'items' => [['description' => $pf->lines[0]['description'], 'total' => 800, 'total_unit' => 'kg', 'weight' => 880]]]])]));
        $this->get(route('sales-documents.show', $pl))->assertOk();
        $pl = $this->inTenant($admin, fn () => SalesDocument::find($pl->id));
        $this->assertSame(['1', $pf->lines[0]['description'], (string) $pf->lines[0]['hs_code'], '800', 'kg', '880', '', ''], $pl->packing_table['rows'][0]['cells']);
        $this->assertSame(['pallets' => 1, 'weight' => 905.0, 'packed' => 880.0], $pl->packingTotals());

        // back to the start: the proforma's products again
        $this->post(route('packing-ai.clear', $pl))->assertRedirect();
        $this->assertCount(count($pf->lines), $this->inTenant($admin, fn () => SalesDocument::find($pl->id))->packing_table['rows']);
        $this->get(route('deals.show', $inv->deal_id))->assertOk()->assertSee('Packing List')->assertSee(__('Yalnız baxış'));
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee(__('Bax'))->assertSee(str_replace('/', '\\/', route('sales-documents.pdf', [$pl, 'inline' => 1])), false);
        $this->get(route('sales-documents.pdf', [$pl, 'inline' => 1]))->assertOk()->assertHeader('Content-Disposition', 'inline; filename="Packing List '.\Illuminate\Support\Str::slug($pl->number).'.pdf"');
    }

    /** Directors from company settings and the buyer's card sign the documents; a later change follows into documents not locked. */
    public function test_director_names_sign_the_documents(): void
    {
        [$admin, $inv] = $this->calculated();
        $buyer = $this->inTenant($admin, fn () => \App\Models\Deal::find($inv->deal_id)->counterparty);
        $this->actingAs($admin)->put(route('settings.company.update'), ['name' => 'Glaust Handel', 'director_name' => 'Ələsgərov İ.'])->assertSessionHasNoErrors();
        $this->inTenant($admin, fn () => $buyer->update(['director_name' => 'Dulinov E. V.']));
        $this->applyRub($inv);

        $docs = $this->inTenant($admin, fn () => SalesDocument::all()->keyBy('kind'));
        $this->assertSame('Генеральный директор Ələsgərov İ.', $docs['specification']->seller_signatory);
        $this->assertSame('Генеральный директор Dulinov E. V.', $docs['specification']->buyer_signatory);
        $this->assertSame('General Director Ələsgərov İ.', $docs['proforma']->seller_signatory);
        $this->assertSame('General Director Ələsgərov İ.', $docs['packing']->seller_signatory);

        // the buyer's director changes on its card: the specification follows
        $this->put(route('counterparties.update', $buyer), [
            'type' => $buyer->type, 'entity_type' => $buyer->entity_type, 'name' => $buyer->name, 'country' => $buyer->country ?: 'Russia', 'director_name' => 'Petrov A.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Генеральный директор Petrov A.', $this->inTenant($admin, fn () => SalesDocument::find($docs['specification']->id))->buyer_signatory);

        // a hand-typed signatory is kept
        $this->inTenant($admin, fn () => SalesDocument::find($docs['proforma']->id)->update(['seller_signatory' => 'CFO John Smith']));
        $this->put(route('settings.company.update'), ['name' => 'Glaust Handel', 'director_name' => 'Yeni Direktor'])->assertSessionHasNoErrors();
        $this->assertSame('CFO John Smith', $this->inTenant($admin, fn () => SalesDocument::find($docs['proforma']->id))->seller_signatory);
        $this->assertSame('Генеральный директор Yeni Direktor', $this->inTenant($admin, fn () => SalesDocument::find($docs['specification']->id))->seller_signatory);

        $this->get(route('sales-documents.pdf', $docs['proforma']))->assertOk();
        $this->get(route('counterparties.edit', $buyer))->assertOk()->assertSee('Direktorun adı, soyadı');
    }

    /** The Trade's sale currency drives the conversion step and the buyer documents; a new Trade is filled from an earlier one when asked. */
    public function test_sale_currency_and_prefill_from_the_last_trade(): void
    {
        [$admin, $inv] = $this->calculated();
        $deal = $this->inTenant($admin, fn () => \App\Models\Deal::find($inv->deal_id));
        $this->inTenant($admin, fn () => $deal->update(['sale_currency' => 'USD']));
        $this->actingAs($admin)->get(route('invoices.show', $inv))->assertOk()->assertSee('EUR → USD');
        $this->applyRub($inv);   // forecast: 2,0005 per EUR, 0,0211 per unit of the sale currency
        $pf = $this->inTenant($admin, fn () => SalesDocument::where('kind', 'proforma')->firstOrFail());
        $this->assertSame('USD', $pf->currency);
        $this->get(route('deals.show', $deal))->assertOk()->assertSee('Satış valyutası');

        // the project names no sides here: the next Trade's form asks whether to fill it from this Trade, and does so only on «Bəli»
        $project = $this->inTenant($admin, function () use ($deal) {
            $p = \App\Models\Project::find($deal->project_id);
            $p->update(['counterparty_id' => null, 'supplier_id' => null, 'sale_contract_id' => null, 'purchase_contract_id' => null]);

            return $p;
        });
        $this->get(route('deals.create', $project))->assertOk()->assertSee('Köhnə sifarişdən doldurulsun?')
            ->assertSee(route('deals.create', [$project, 'from' => $deal->id]), false)
            ->assertSee('value="RUB" selected', false)->assertDontSee('value="USD" selected', false);
        $page = $this->get(route('deals.create', [$project, 'from' => $deal->id]))->assertOk()->assertDontSee('Köhnə sifarişdən doldurulsun?')
            ->assertSee($deal->code.' sifarişindən dolduruldu')
            ->assertSee($deal->counterparty->name)->assertSee($deal->supplier->name)->assertSee('value="USD" selected', false);
        $this->assertStringNotContainsString('name="code" type="text" value="'.$deal->code.'"', $page->getContent(), 'the code is a new one');

        // another project with the same buyer and seller is asked too; one with other sides is not
        [$same, $new] = $this->inTenant($admin, fn () => [
            \App\Models\Project::create(['code' => 'EYNI', 'name' => 'Eyni tərəflər', 'status' => 'active', 'priority' => 'medium', 'currency' => 'AZN', 'counterparty_id' => $deal->counterparty_id, 'supplier_id' => $deal->supplier_id]),
            \App\Models\Project::create(['code' => 'YENI', 'name' => 'Yeni layihə', 'status' => 'active', 'priority' => 'medium', 'currency' => 'AZN']),
        ]);
        $this->get(route('deals.create', $same))->assertOk()->assertSee('Köhnə sifarişdən doldurulsun?');
        $this->get(route('deals.create', [$new, 'from' => $deal->id]))->assertOk()->assertDontSee('Köhnə sifarişdən doldurulsun?')->assertDontSee('sifarişindən dolduruldu');

        // a company deleted since does not come back
        $this->inTenant($admin, fn () => $deal->counterparty->delete());
        $this->get(route('deals.create', [$project, 'from' => $deal->id]))->assertOk()->assertSee('value="USD" selected', false)->assertDontSee($deal->counterparty->name);
    }
}
