<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Reminder;
use App\Models\SalesDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** Təsdiq axını: submit -> approvers in order -> confirmed. Nothing is locked; the commercial invoice comes with the proforma. */
class InvoiceApprovalTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    private function ready(bool $chain = true): array
    {
        config(['glaust.invoice_approval_flow' => $chain]);
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);
        $first = $this->makeUser($admin->company, 'accountant', 'muhasib@test.az');
        $second = $this->makeUser($admin->company, 'manager', 'direktor@test.az');

        return [$admin, $inv, $first, $second];
    }

    private function flow($admin, array $users): void
    {
        $this->actingAs($admin)->put(route('settings.approvals.update'), ['steps' => array_map(fn ($u, $i) => ['user_id' => $u->id, 'title' => 'Addım '.($i + 1)], $users, array_keys($users))])
            ->assertSessionHasNoErrors();
    }

    private function fresh($admin, $inv): Invoice
    {
        return $this->inTenant($admin, fn () => Invoice::with('salesDocuments')->find($inv->id));
    }

    /** No locks: the commercial invoice comes with the proforma, stays editable, and every change of its total keeps the difference. */
    public function test_commercial_invoice_comes_with_the_proforma_and_keeps_its_differences(): void
    {
        [$admin, $inv] = $this->ready(false);
        $inv = $this->fresh($admin, $inv);
        $ci = $inv->salesDocuments->firstWhere('kind', 'commercial');
        $pf = $inv->salesDocuments->firstWhere('kind', 'proforma');
        $this->assertNotNull($ci, 'created together with the proforma');
        $this->assertStringStartsWith('I1/', $ci->number);
        $this->assertEqualsWithDelta($pf->grandTotal(), $ci->grandTotal(), 0.001);
        $this->actingAs($admin)->get(route('invoices.show', $inv))->assertOk()->assertSee('Commercial Invoice')
            ->assertDontSee('kilidlə')->assertDontSee('Fakturanı təsdiqə göndər');
        $this->get(route('sales-documents.show', $ci))->assertOk()->assertSee('Redaktə edilə bilən sənəd')->assertSee('Inv. Number');

        // the calculation stays editable after the documents exist
        $this->post(route('invoices.commission', $inv), ['commission_rate' => '5'])->assertSessionHasNoErrors();

        // a hand correction of the commercial invoice: difference and reason kept, the seller's invoice untouched unless asked
        $payload = fn ($price, array $extra = []) => $extra + ['number' => $ci->number, 'doc_date' => today()->toDateString(),
            'lines' => [['description' => 'Corrected goods', 'hs_code' => '3215', 'uom' => 'kg', 'quantity' => '100', 'unit_price' => $price]]];
        $this->put(route('sales-documents.update', $ci), $payload('10', ['revision_reason' => 'Alıcı miqdarı dəyişdi']))->assertSessionHasNoErrors();
        $rev = $this->inTenant($admin, fn () => \App\Models\SalesDocumentRevision::where('sales_document_id', $ci->id)->latest('id')->firstOrFail());
        $this->assertSame(['Alıcı miqdarı dəyişdi', 1000.0], [$rev->reason, (float) $rev->total_after]);
        $this->assertEqualsWithDelta(1000 - (float) $ci->total, (float) $rev->difference, 0.001);
        $this->assertSame(0, $this->inTenant($admin, fn () => \App\Models\InvoiceAdjustment::count()));

        $this->put(route('sales-documents.update', $ci), $payload('12,5', ['adjust_seller' => '1']))->assertSessionHasNoErrors();
        $adj = $this->inTenant($admin, fn () => \App\Models\InvoiceAdjustment::firstOrFail());
        $this->assertSame(round(250 * (float) $inv->total / 1000, 2), (float) $adj->amount, 'the seller invoice corrected by the same share');

        // the commercial invoice differs from the specification now: it can follow it again
        $this->get(route('sales-documents.show', $ci))->assertOk()->assertSee('Spesifikasiyadan yenilə');
        $this->post(route('sales-documents.refresh', $ci))->assertSessionHasNoErrors();
        $ci2 = $this->inTenant($admin, fn () => SalesDocument::find($ci->id));
        $this->assertSame($ci->number, $ci2->number, 'the commercial invoice keeps its number');
        $this->assertEqualsWithDelta((float) $ci->total, (float) $ci2->total, 0.001);
        $this->assertSame(1, $this->inTenant($admin, fn () => \App\Models\InvoiceAdjustment::count()), 'following the specification does not correct the seller');
        $this->delete(route('invoices.destroy', $inv))->assertRedirect();
    }

    public function test_full_flow_confirms_the_invoice_without_locking(): void
    {
        [$admin, $inv, $first, $second] = $this->ready();

        // No flow yet: cannot submit.
        $this->actingAs($admin)->get(route('invoices.show', $inv))->assertOk()->assertSee('Təsdiq axını qurulmayıb');
        $this->post(route('invoices.approval.submit', $inv))->assertSessionHasErrors('approval');

        $this->get(route('settings.approvals'))->assertOk()->assertSee('Fakturanın təsdiq axını');
        $this->flow($admin, [$first, $second]);
        $this->post(route('invoices.approval.submit', $inv))->assertSessionHasNoErrors();
        $inv = $this->fresh($admin, $inv);
        $this->assertSame('pending', $inv->approval_status);
        $this->assertSame($first->id, $inv->currentApproverId());
        $this->assertTrue($this->inTenant($admin, fn () => Reminder::where('user_id', $first->id)->where('source', 'approval')->exists()), 'approver is notified');

        $sp = $inv->salesDocuments->firstWhere('kind', 'specification');
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('Təsdiqdədir');

        // Only the current approver decides.
        $this->actingAs($second)->post(route('invoices.approval.decide', $inv), ['decision' => 'approve'])->assertSessionHasErrors('approval');
        $this->actingAs($first)->get(route('invoices.show', $inv))->assertOk()->assertSee('Sizin qərarınız gözlənilir');
        $this->post(route('invoices.approval.decide', $inv), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame($second->id, $this->fresh($admin, $inv)->currentApproverId());

        // Rejection needs a reason; it tells the submitter.
        $this->actingAs($second)->post(route('invoices.approval.decide', $inv), ['decision' => 'reject'])->assertSessionHasErrors('comment');
        $this->post(route('invoices.approval.decide', $inv), ['decision' => 'reject', 'comment' => 'Kursu yoxlayın'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $this->fresh($admin, $inv)->approval_status);
        $this->assertTrue($this->inTenant($admin, fn () => Reminder::where('user_id', $admin->id)->where('title', 'like', '%geri qaytarıldı%')->exists()));
        $this->actingAs($admin)->get(route('invoices.show', $inv))->assertSee('Kursu yoxlayın');

        // Edit the specification like the SP sheet, let the commercial invoice follow it, then resubmit and approve twice.
        $lines = $sp->lines;
        $lines[8] = ['description' => $lines[8]['description'], 'hs_code' => $lines[8]['hs_code'], 'uom' => 'м2', 'quantity' => '7960', 'unit_price' => '69,15'];
        $lines[7]['unit_price'] = '1614,92';
        $this->put(route('sales-documents.update', $sp), ['number' => $sp->number, 'doc_date' => $sp->doc_date->toDateString(), 'lines' => $lines])->assertSessionHasNoErrors();
        $this->post(route('sales-documents.refresh', $inv->salesDocuments->firstWhere('kind', 'commercial')))->assertSessionHasNoErrors();
        $this->post(route('invoices.approval.submit', $inv))->assertSessionHasNoErrors();
        $this->actingAs($first)->post(route('invoices.approval.decide', $inv), ['decision' => 'approve']);
        $this->actingAs($second)->post(route('invoices.approval.decide', $inv), ['decision' => 'approve', 'comment' => 'OK'])->assertSessionHasNoErrors();

        $inv = $this->fresh($admin, $inv);
        $this->assertSame('approved', $inv->approval_status);
        $this->assertSame('confirmed', $inv->status);
        $ci = $inv->salesDocuments->firstWhere('kind', 'commercial');
        $this->assertNotNull($ci, 'commercial invoice issued');
        $this->assertStringStartsWith('I1/', $ci->number);
        $this->assertSame('kg', $ci->lines[0]['uom'], 'English units on the invoice');
        $this->assertSame('qm', $ci->lines[8]['uom']);
        $this->assertSame(550434.0, (float) $ci->lines[8]['total'], 'lines of the edited specification');
        $this->assertSame(19800178.0, $ci->grandTotal(), 'INVOICE sheet total');

        // the commercial invoice downloads; everything stays editable
        $this->actingAs($admin);
        $pdf = $this->get(route('sales-documents.pdf', $ci));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('Commercial', (string) $pdf->headers->get('content-disposition'));
        $this->put(route('sales-documents.update', $ci), ['number' => $ci->number, 'doc_date' => today()->toDateString(), 'lines' => $ci->lines])->assertSessionHasNoErrors();
        $this->get(route('deals.show', $inv->deal_id))->assertOk()->assertSee('Commercial Invoice');
    }

    public function test_submitter_can_withdraw_and_settings_reject_duplicates(): void
    {
        [$admin, $inv, $first] = $this->ready();
        $this->flow($admin, [$first]);
        $this->put(route('settings.approvals.update'), ['steps' => [['user_id' => $first->id], ['user_id' => $first->id]]])->assertSessionHasErrors();

        $this->post(route('invoices.approval.submit', $inv))->assertSessionHasNoErrors();
        $this->post(route('invoices.approval.submit', $inv))->assertSessionHasErrors('approval');
        $this->actingAs($first)->post(route('invoices.approval.withdraw', $inv))->assertSessionHasErrors('approval');
        $this->actingAs($admin)->post(route('invoices.approval.withdraw', $inv))->assertSessionHasNoErrors();
        $this->post(route('invoices.commission', $inv), ['commission_rate' => '4'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->inTenant($admin, fn () => SalesDocument::where('kind', 'commercial')->count()), 'it came with the proforma');
    }
}
