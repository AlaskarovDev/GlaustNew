<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SalesDocument;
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

        // taken off again
        $this->put(route('settings.company'), ['name' => $company->name, 'remove_stamp' => '1'])->assertSessionHasNoErrors();
        $company->refresh();
        $this->assertNull($company->setting('documents.stamp'));
        $this->assertNotNull($company->setting('documents.signature'));
    }
}
