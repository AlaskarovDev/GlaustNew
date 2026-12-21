<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SalesDocument;
use App\Support\Invoices\InvoicePayments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** A company's own look of the proforma, the specification and the commercial invoice, with its stamp and signature. */
class DocumentDesignTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    public function test_the_company_design_is_used_for_its_documents(): void
    {
        Storage::fake('local');
        [$admin, $inv] = $this->calculated();
        $company = Company::findOrFail($inv->company_id);
        $company->putSetting('documents.design', 'red');
        $company->putSetting('documents.heading', 'TEST LLC');
        $company->putSetting('documents.seller_block', "Test LLC\ninfo@example.com");
        $company->putSetting('documents.delivery_terms_en', 'DAP Test, 2 weeks');
        $company->putSetting('documents.payment_terms_ru', '50% предоплата');
        $company->save();

        $this->get(route('settings.company'))->assertOk()->assertSee('name="stamp"', false);
        $this->put(route('settings.company'), ['name' => $company->name, 'stamp' => UploadedFile::fake()->image('s.png', 40, 40), 'signature' => UploadedFile::fake()->image('i.png', 40, 30)])
            ->assertSessionHasNoErrors();
        $company->refresh();
        Storage::disk('local')->assertExists([$company->setting('documents.stamp'), $company->setting('documents.signature')]);

        $this->applyRub($inv)->assertSessionHasNoErrors();
        foreach (['proforma', 'specification', 'commercial'] as $kind) {
            $doc = $this->inTenant($admin, fn () => SalesDocument::where('kind', $kind)->firstOrFail());
            $this->assertSame(['TEST LLC', "Test LLC\ninfo@example.com"], [$doc->heading, $doc->seller_block]);
            $this->assertSame($kind === 'specification' ? ['50% предоплата', null] : ['100% advance payment', 'DAP Test, 2 weeks'], [$doc->payment_terms, $doc->delivery_terms], $kind);
            $pdf = $this->get(route('sales-documents.pdf', $doc))->assertOk()->getContent();
            $this->assertStringStartsWith('%PDF', $pdf);
            $this->assertSame($kind === 'specification', str_contains($pdf, 'MediaBox [0.000 0.000 612.000 792.000]'), $kind);
        }
        $doc = $this->inTenant($admin, fn () => SalesDocument::where('kind', 'proforma')->firstOrFail());
        $html = view('pdf.red.proforma', ['doc' => $doc, 'marks' => \App\Support\Invoices\DocumentDesign::marks($company)])->render();
        $this->assertStringContainsString('1.614.368,00', $html);
        $this->assertSame(2, substr_count($html, 'src="data:image/png;base64,'));

        $html = view('pdf.red.commercial', ['doc' => $doc, 'marks' => []])->render();
        $this->assertStringContainsString('COMMERCIAL INVOICE', $html);
        $this->assertStringNotContainsString('PROFORMA INVOICE', $html);

        // freight and insurance only when they have an amount; the added rows always
        $this->assertStringNotContainsString('Freight:', $html);
        $doc->forceFill(['freight' => 100, 'extra_rows' => [['label' => 'Discount', 'amount' => -50]]]);
        $html = view('pdf.red.proforma', ['doc' => $doc, 'marks' => []])->render();
        $this->assertStringContainsString('Freight:', $html);
        $this->assertStringContainsString('Discount:', $html);
        $this->assertStringNotContainsString('Insurance:', $html);

        // the packing list: the red sheet on Letter, the sums under the table, a roll per row of a reel list
        $pl = $this->inTenant($admin, fn () => SalesDocument::where('kind', 'packing')->firstOrFail());
        $pl->forceFill(['packing_table' => ['columns' => [['label' => 'reel number', 'role' => 'other'], ['label' => 'filmtype', 'role' => 'other'], ['label' => 'weight net (kg)', 'role' => 'net'], ['label' => 'weight gross (kg)', 'role' => 'gross']],
            'rows' => [['kind' => 'item', 'cells' => ['R1', 'TF-1', '1230.59', '1300']], ['kind' => 'item', 'cells' => ['R2', 'TF-1', '229,50', '0']]], 'totals' => []]])->save();
        $this->assertStringContainsString('MediaBox [0.000 0.000 612.000 792.000]', $this->get(route('sales-documents.pdf', $pl))->assertOk()->getContent());
        $html = view('pdf.red.packing', ['doc' => $pl, 'marks' => []])->render();
        foreach (['TEST LLC', 'BUYER:', '>1230,59<', '>1.460,09<', '>1.300,00<', 'Total Nr of Rolls:</td><td>2<', '>1460,09<'] as $part) {
            $this->assertStringContainsString($part, $html);
        }

        // taken off again
        $this->put(route('settings.company'), ['name' => $company->name, 'remove_stamp' => '1'])->assertSessionHasNoErrors();
        $company->refresh();
        $this->assertNull($company->setting('documents.stamp'));
        $this->assertNotNull($company->setting('documents.signature'));
    }

    public function test_the_commercial_invoice_shows_what_was_paid_and_what_is_left(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv)->assertSessionHasNoErrors();
        $this->inTenant($admin, function () use ($inv) {
            $doc = SalesDocument::where('kind', 'commercial')->firstOrFail();
            $total = $doc->grandTotal();
            $views = ['pdf.red.commercial', 'pdf.commercial'];
            $html = fn ($v) => view($v, ['doc' => $doc->fresh(), 'marks' => [], 'logo' => null])->render();
            foreach ($views as $v) {
                $this->assertStringContainsString('TOTAL (RUB):', $html($v));
                $this->assertStringNotContainsString('To be paid', $html($v));
            }

            $account = \App\Models\BankAccount::firstOrCreate(['currency' => 'RUB'], ['name' => 'Test RUB', 'bank_name' => 'Test', 'opening_balance' => 0]);
            $pay = fn ($cur, $amount) => \App\Models\BankTransaction::create(['bank_account_id' => $account->id, 'deal_id' => $inv->deal_id, 'direction' => 'in', 'kind' => 'regular',
                'transaction_date' => $doc->doc_date, 'currency' => $cur, 'amount' => $amount, 'cbar_rate' => 1, 'applied_rate' => 1, 'amount_azn' => 1, 'cbar_amount_azn' => 1]);
            $first = $pay('RUB', 400000);
            $this->assertSame(['paid' => ['RUB' => 400000.0], 'value' => 400000.0, 'due' => round($total - 400000, 2)], InvoicePayments::for($doc->fresh()));
            foreach ($views as $v) {
                $this->assertStringContainsString('Paid (RUB):', $html($v));
                $this->assertStringContainsString('To be paid (RUB):', $html($v));
            }
            $this->assertStringContainsString('400.000,00', $html('pdf.red.commercial'));
            $this->assertStringNotContainsString('TOTAL (RUB):', $html('pdf.red.commercial'));

            $this->assertNull(InvoicePayments::for(SalesDocument::where('kind', 'proforma')->firstOrFail()));
            $more = $pay('RUB', $total);   // paid too much: nothing is left
            $this->assertSame(0.0, InvoicePayments::for($doc->fresh())['due']);
            $more->delete();
            $first->delete();              // the payment is gone, and so is the row
            $this->assertNull(InvoicePayments::for($doc->fresh()));

            $pay('XYZ', 10);               // a currency without a rate: it is named, what is left is not made up
            $this->assertSame(['paid' => ['XYZ' => 10.0], 'value' => null, 'due' => null], InvoicePayments::for($doc->fresh()));
        });
        $doc = $this->inTenant($admin, fn () => SalesDocument::where('kind', 'commercial')->firstOrFail());
        $this->get(route('sales-documents.show', $doc))->assertOk()->assertSee('Ödənilib');
    }
}
