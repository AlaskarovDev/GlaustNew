<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Reminder;
use App\Support\Invoices\PartyCheck;
use App\Support\Invoices\PaymentPlan;
use App\Support\Invoices\SupplierInvoiceSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Trade: project lot with buyer + seller contracts and the seller's proforma imported from Excel. */
class DealInvoiceTest extends TestCase
{
    use RefreshDatabase;

    /** Rows from the company's own working sheet (header on row 1, computed columns, totals row). */
    private const ROWS = [
        ['221619', 1, 'TD-Weiss Migrastar Gr.1/S/IPA', '32151900', 3200, 'kg', 4.89, 15648, 832, 5.15],
        ['221619', 2, 'Supra EB Cyan Folie FCM', '32151900', 3200, 'kg', 11.08, 35456, 1884, 11.67],
        ['221619', 9, 'HERMA PE weiss tc (852) 62Gpt / 517', '39199080', 800, 'kg', 6.67, 5336, 284, 7.02],
    ];

    private function world(): array
    {
        $admin = $this->makeCompany();
        $d = $this->inTenant($admin, function () {
            $buyer = Counterparty::create(['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Alıcı OOO', 'country' => 'Rusiya']);
            $seller = Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'Satıcı GmbH', 'country' => 'Almaniya']);
            $mk = fn ($cp, $kind, $n) => Contract::create(['number' => $n, 'contract_date' => today(), 'counterparty_id' => $cp->id, 'kind' => $kind,
                'subject' => 'Boya', 'amount' => 100000, 'currency' => 'EUR', 'cbar_rate' => 1.9, 'amount_azn' => 190000, 'status' => 'active']);
            $sale = $mk($buyer, 'sale', 'S-1');
            $purchase = $mk($seller, 'purchase', 'P-1');
            $project = Project::create(['code' => 'PRJ-1', 'name' => 'Boya sifarişi', 'status' => 'active', 'priority' => 'medium', 'currency' => 'EUR',
                'counterparty_id' => $buyer->id, 'sale_contract_id' => $sale->id, 'supplier_id' => $seller->id, 'purchase_contract_id' => $purchase->id]);

            return compact('buyer', 'seller', 'sale', 'purchase', 'project');
        });

        return [$admin, $d];
    }

    private function companySheet(array $rows, bool $withTotals = true): UploadedFile
    {
        $book = new Spreadsheet;
        $s = $book->getActiveSheet();
        $s->fromArray(['Proforma N', 'N', 'Description', 'HS Code', 'Quantity', 'UOM', 'Unit Price', 'Total/EUR', 'Logistics', 'UNIT PRICE+LOG'], null, 'A1');
        $s->fromArray($rows, null, 'A2', true);
        if ($withTotals) {
            $s->setCellValue('H'.(count($rows) + 2), array_sum(array_column($rows, 7)));
        }
        $path = tempnam(sys_get_temp_dir(), 'inv').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'proforma.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** Upload, look at the review screen, confirm what was found. */
    private function importAndConfirm(Deal $deal, UploadedFile $file, string $date)
    {
        $res = $this->post(route('invoices.import', $deal), ['file' => $file, 'invoice_date' => $date])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $url = $res->headers->get('Location');
        $this->assertStringContainsString('/invoices/import/', $url);
        $this->get($url)->assertOk()->assertSee('bu sütunları götürdüm');

        return $this->post($url, ['needs_proforma' => 1]);
    }

    private function deal($admin, array $d): Deal
    {
        return $this->inTenant($admin, fn () => Deal::create(['project_id' => $d['project']->id, 'code' => 'TD-1', 'title' => 'Partiya 1', 'deal_date' => today(),
            'currency' => 'EUR', 'status' => 'draft', 'counterparty_id' => $d['buyer']->id, 'sale_contract_id' => $d['sale']->id,
            'supplier_id' => $d['seller']->id, 'purchase_contract_id' => $d['purchase']->id]));
    }

    public function test_deal_form_prefills_from_project_and_stores_contract_pdf(): void
    {
        Storage::fake('local');
        [$admin, $d] = $this->world();
        $this->actingAs($admin);

        $this->get(route('deals.create', $d['project']))->assertOk()
            ->assertSee('Alıcı tərəf')->assertSee('Satıcı tərəf')->assertSee('S-1 · Boya')->assertSee('P-1 · Boya');

        $this->post(route('deals.store', $d['project']), [
            'title' => 'Oktyabr partiyası', 'deal_date' => today()->toDateString(), 'currency' => 'EUR', 'status' => 'active',
            'counterparty_id' => $d['buyer']->id, 'sale_contract_id' => $d['sale']->id,
            'purchase_contract_id' => $d['purchase']->id, // seller comes from the contract
            'purchase_contract_file' => UploadedFile::fake()->createWithContent('alis-imzali.pdf', "%PDF-1.4\n%%EOF\n"),
        ])->assertSessionHasNoErrors();

        $deal = $this->inTenant($admin, fn () => Deal::firstOrFail());
        $this->assertSame('STA/01', $deal->code, 'initials of the seller (Satıcı GmbH), us (Test MMC) and the buyer (Alıcı OOO)');
        $this->assertSame($d['seller']->id, $deal->supplier_id);
        $this->assertSame($admin->id, $deal->created_by, 'the creator is recorded');
        $this->assertSame(1, $this->inTenant($admin, fn () => $d['purchase']->attachments()->count()), 'signed PDF kept on the contract');
        // Opens on the invoices tab; the contracts (and their signed PDFs) are one tab away.
        $this->get(route('deals.show', $deal))->assertOk()->assertSee('Məhsul qiyməti formalaşdırma mərhələsi')->assertDontSee('alis-imzali.pdf');
        $this->get(route('deals.show', [$deal, 'tab' => 'contracts']))->assertOk()->assertSee('alis-imzali.pdf')->assertSee('Alqı-satqı müqaviləsi')->assertDontSee('Satış müqaviləsi')->assertDontSee('Məhsul qiyməti formalaşdırma mərhələsi');
        // «Bax»: the contract is read in the browser; without it the same file is downloaded
        $file = $this->inTenant($admin, fn () => $d['purchase']->attachments()->firstOrFail());
        $this->assertTrue($file->isViewable());
        $this->get(route('deals.show', [$deal, 'tab' => 'contracts']))->assertSee('open-doc')->assertSee('Yalnız baxış');
        $shown = $this->get(route('attachments.download', ['attachment' => $file, 'view' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline', $shown->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get(route('attachments.download', $file))->assertOk()->headers->get('Content-Disposition'));
        // a page with scripts in it is never shown, and a slash in the name breaks nothing
        $this->inTenant($admin, fn () => $file->update(['mime' => 'text/html', 'original_name' => 'P/1.pdf']));
        $this->assertStringStartsWith('attachment', $this->get(route('attachments.download', ['attachment' => $file, 'view' => 1]))->assertOk()->headers->get('Content-Disposition'));
        $this->get(route('projects.show', [$d['project'], 'tab' => 'deals']))->assertOk()->assertSee('Oktyabr partiyası')
            ->assertSee('Yaradan:')->assertSee($admin->name)->assertDontSee('Tamamlanan sifarişlər');
        // a completed Trade is hidden until the button shows it
        $this->inTenant($admin, fn () => $deal->update(['status' => 'completed']));
        $this->get(route('projects.show', [$d['project'], 'tab' => 'deals']))->assertOk()
            ->assertDontSee('Oktyabr partiyası')->assertSee('Tamamlanan sifarişlər (1)')->assertSee('Açıq sifariş yoxdur');
        $this->get(route('projects.show', [$d['project'], 'tab' => 'deals', 'done' => 1]))->assertOk()
            ->assertSee('Oktyabr partiyası')->assertSee('aria-pressed="true"', false);

        // the next order of the same sides: STA/02, its name too while the suggestion is untouched
        $this->get(route('deals.create', $d['project']))->assertOk()->assertSee('value="STA/02"', false)->assertSee('Satıcı-Test-Alıcı 02');
        $this->post(route('deals.store', $d['project']), [
            'code' => 'STA/02', 'suggested_code' => 'STA/02', 'title' => 'Satıcı-Test-Alıcı 02', 'suggested_title' => 'Satıcı-Test-Alıcı 02',
            'deal_date' => today()->toDateString(), 'currency' => 'EUR', 'status' => 'draft',
            'counterparty_id' => $d['buyer']->id, 'sale_contract_id' => $d['sale']->id, 'purchase_contract_id' => $d['purchase']->id,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->inTenant($admin, fn () => Deal::where('code', 'STA/02')->where('title', 'Satıcı-Test-Alıcı 02')->exists()));
        // a code in use names the order that has it, its project and the next free code
        $this->post(route('deals.store', $d['project']), ['code' => 'STA/02', 'title' => 'Təkrar', 'deal_date' => today()->toDateString(), 'currency' => 'EUR', 'status' => 'draft'])
            ->assertSessionHasErrors(['code' => 'Bu kodla sifariş artıq var: «Satıcı-Test-Alıcı 02», layihə '.$d['project']->code.' · '.$d['project']->name.'. Boş kod: STA/03.']);
        $holder = $this->inTenant($admin, fn () => Deal::where('code', 'STA/02')->firstOrFail());
        $this->from(route('deals.create', $d['project']))->followingRedirects()
            ->post(route('deals.store', $d['project']), ['code' => 'STA/02', 'title' => 'Təkrar', 'deal_date' => today()->toDateString(), 'currency' => 'EUR', 'status' => 'draft'])
            ->assertOk()->assertSee('Sifarişə keç')->assertSee(route('deals.show', $holder), false)->assertSee('Layihəyə keç');
        // a deleted order gives its number back: the gap is offered first, and the number can be used again
        $again = fn (string $code) => $this->inTenant($admin, fn () => Deal::create(['project_id' => $d['project']->id, 'code' => $code, 'title' => $code, 'deal_date' => today(),
            'currency' => 'EUR', 'status' => 'draft', 'counterparty_id' => $d['buyer']->id, 'supplier_id' => $d['seller']->id]));
        $third = $again('STA/03');
        $this->inTenant($admin, fn () => Deal::where('code', 'STA/02')->firstOrFail()->delete());
        $this->get(route('deals.create', $d['project']))->assertSee('value="STA/02"', false);
        $again('STA/02');
        $this->get(route('deals.create', $d['project']))->assertSee('value="STA/04"', false);
        $this->inTenant($admin, fn () => $third->delete());
        $this->get(route('deals.create', $d['project']))->assertSee('value="STA/03"', false);
        // a code typed by hand is kept
        $this->post(route('deals.store', $d['project']), [
            'code' => 'XYZ-9', 'suggested_code' => 'STA/03', 'title' => 'Əl ilə', 'suggested_title' => 'Satıcı-Test-Alıcı 03',
            'deal_date' => today()->toDateString(), 'currency' => 'EUR', 'status' => 'draft',
            'counterparty_id' => $d['buyer']->id, 'sale_contract_id' => $d['sale']->id, 'purchase_contract_id' => $d['purchase']->id,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($this->inTenant($admin, fn () => Deal::where('code', 'XYZ-9')->where('title', 'Əl ilə')->exists()));
    }

    public function test_deal_contract_slots_follow_the_side_rules(): void
    {
        [$admin, $d] = $this->world();
        $this->actingAs($admin)->post(route('deals.store', $d['project']), [
            'title' => 'X', 'deal_date' => today()->toDateString(), 'currency' => 'EUR', 'status' => 'draft',
            'sale_contract_id' => $d['purchase']->id,
        ])->assertSessionHasErrors('sale_contract_id');
    }

    public function test_template_marks_seller_columns_and_locks_the_rest(): void
    {
        [$admin] = $this->world();
        $res = $this->actingAs($admin)->get(route('invoices.template'));
        $res->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $res->streamedContent());

        $sheet = IOFactory::load($path)->getSheetByName('Faktura');
        $this->assertSame('Proforma N', $sheet->getCell('A5')->getValue());
        $this->assertSame('Product Code', $sheet->getCell('C5')->getValue(), 'the product code comes before the description');
        $this->assertSame('Description', $sheet->getCell('D5')->getValue());
        $this->assertSame('Total/EUR', $sheet->getCell('I5')->getValue());
        $this->assertSame('Logistics', $sheet->getCell('J5')->getValue());
        $this->assertTrue($sheet->getProtection()->getSheet());
        $this->assertSame('unprotected', $sheet->getStyle('C6')->getProtection()->getLocked(), 'Product Code is fillable');
        $this->assertSame('unprotected', $sheet->getStyle('I6')->getProtection()->getLocked(), 'Total/EUR is fillable');
        $this->assertNotSame('unprotected', $sheet->getStyle('J6')->getProtection()->getLocked(), 'Logistics is locked');
        $this->assertStringContainsString('YALNIZ', (string) $sheet->getCell('A2')->getValue());

        // The empty template itself parses as "no data", not as a crash.
        $this->assertNotEmpty(SupplierInvoiceSheet::parse($path)['errors']);
    }

    public function test_import_creates_invoice_bound_to_purchase_contract(): void
    {
        Storage::fake('local');
        $this->fakeCbar();
        [$admin, $d] = $this->world();
        $deal = $this->deal($admin, $d);
        $date = now()->subDays(2)->toDateString();

        $this->actingAs($admin);
        $this->importAndConfirm($deal, $this->companySheet(self::ROWS), $date)->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('error');

        $inv = $this->inTenant($admin, fn () => Invoice::with('items')->firstOrFail());
        $this->assertSame('supplier', $inv->type);
        $this->assertSame('221619', $inv->number);
        $this->assertSame($d['purchase']->id, $inv->contract_id);
        $this->assertSame($d['seller']->id, $inv->counterparty_id);
        $this->assertSame('EUR', $inv->currency);
        $this->assertSame(56440.0, (float) $inv->total);
        $this->assertEqualsWithDelta(round(56440 * (float) $inv->cbar_rate, 2), (float) $inv->total_azn, 0.001);
        $this->assertCount(3, $inv->items);
        $this->assertSame([1, 2, 9], $inv->items->pluck('line_no')->all());
        $this->assertSame('32151900', $inv->items[0]->hs_code);
        $this->assertSame('invoiced', $deal->fresh()->status);

        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('TD-Weiss Migrastar')->assertSee('UNIT PRICE CCL EUR');
        // The deal and project pages show the seller's invoice in its own currency, not in AZN.
        $this->get(route('deals.show', $deal))->assertOk()->assertSee(money(56440, 'EUR'))->assertDontSee('AZN (CBAR)')->assertDontSee(money($inv->total_azn))
            ->assertSee('Faktura import et')->assertSee('cursor-pointer', false);
        $this->get(route('projects.show', [$deal->project_id, 'tab' => 'deals']))->assertOk()->assertSee(money(56440, 'EUR'));
        $this->get(route('invoices.export', [$inv, 'format' => 'xlsx']))->assertOk();
        $this->get(route('invoices.export', [$inv, 'format' => 'pdf']))->assertOk();

        // The same proforma again is refused.
        $this->importAndConfirm($deal, $this->companySheet(self::ROWS), $date)->assertSessionHas('error');
        $this->assertSame(1, $this->inTenant($admin, fn () => Invoice::count()));
    }

    /**
     * The real flow: the template filled and saved in an office program (WPS here — the fixture
     * was produced that way). Such files contain folder entries in the zip and libmagic reports
     * them as application/octet-stream, so `mimes:xlsx` refused a correct file on live.
     */
    public function test_filled_template_resaved_by_another_program_is_accepted(): void
    {
        Storage::fake('local');
        $this->fakeCbar();
        [$admin, $d] = $this->world();
        $deal = $this->deal($admin, $d);
        $this->actingAs($admin);

        $resaved = tempnam(sys_get_temp_dir(), 'wps');
        copy(base_path('tests/Fixtures/supplier-invoice-office.xlsx'), $resaved);
        $file = new UploadedFile($resaved, 'Faktura 221619.xlsx', 'application/octet-stream', null, true);
        $this->assertNotSame('xlsx', $file->guessExtension(), 'reproduces the server: content sniffing does not say xlsx');

        $this->importAndConfirm($deal, $file, now()->subDays(2)->toDateString())->assertSessionHasNoErrors()->assertSessionMissing('error');
        $inv = $this->inTenant($admin, fn () => Invoice::with('items')->firstOrFail());
        $this->assertSame('221619', $inv->number);
        $this->assertSame(16448.0, (float) $inv->total);
        $this->assertCount(2, $inv->items);

        // A non-workbook renamed to .xlsx, and a wrong extension, are still refused.
        $fake = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($fake, "%PDF-1.4\n");
        $this->post(route('invoices.import', $deal), ['file' => new UploadedFile($fake, 'x.xlsx', null, null, true), 'invoice_date' => today()->toDateString()])
            ->assertSessionHasErrors('file');
        $this->post(route('invoices.import', $deal), ['file' => new UploadedFile($resaved, 'x.pdf', null, null, true), 'invoice_date' => today()->toDateString()])
            ->assertSessionHasErrors('file');
    }

    public function test_bad_rows_block_the_whole_import(): void
    {
        $this->fakeCbar();
        [$admin, $d] = $this->world();
        $deal = $this->deal($admin, $d);
        $rows = self::ROWS;
        $rows[1][7] = 99999;          // Total ≠ Quantity × Unit Price
        $rows[2][4] = '';             // missing quantity

        $this->actingAs($admin);
        $this->importAndConfirm($deal, $this->companySheet($rows, false), today()->toDateString())
            ->assertSessionHas('import_errors', fn ($e) => count($e) === 2 && str_contains($e[3], 'uyğun gəlmir') && str_contains($e[4], 'Quantity'));
        $this->assertSame(0, $this->inTenant($admin, fn () => Invoice::count()));
    }

    public function test_several_proformas_in_one_file_become_separate_invoices(): void
    {
        $this->fakeCbar();
        [$admin, $d] = $this->world();
        $deal = $this->deal($admin, $d);
        $rows = self::ROWS;
        $rows[2][0] = '221700';

        $this->actingAs($admin);
        $this->importAndConfirm($deal, $this->companySheet($rows), now()->subDay()->toDateString())->assertRedirect(route('deals.show', $deal));
        $this->assertSame(['221619', '221700'], $this->inTenant($admin, fn () => Invoice::orderBy('number')->pluck('number')->all()));
    }

    /** Not our template: Russian headers on the second sheet, the number above the table, no HS code, a totals row. */
    public function test_any_excel_layout_is_read_reviewed_and_confirmed(): void
    {
        Storage::fake('local');
        $this->fakeCbar();
        [$admin, $d] = $this->world();
        $deal = $this->deal($admin, $d);
        $book = new Spreadsheet;
        $book->getActiveSheet()->setTitle('Cover')->setCellValue('A1', 'Hello');
        $s = $book->createSheet()->setTitle('Счет');
        $s->setCellValue('B2', 'Invoice No:');
        $s->setCellValue('C2', 'INV-501');
        $s->fromArray(['№', 'Наименование', 'Кол-во', 'Ед.', 'Цена', 'Сумма, EUR'], null, 'A6');
        $s->fromArray([[1, 'Ink Cyan', 100, 'kg', 4.5, 450], [2, 'Ink Black', 50, 'kg', 3, 150]], null, 'A7');
        $s->fromArray(['Итого', null, null, null, null, 600], null, 'A9');
        $path = tempnam(sys_get_temp_dir(), 'any').'.xlsx';
        (new Xlsx($book))->save($path);

        $this->actingAs($admin);
        $url = $this->post(route('invoices.import', $deal), ['file' => new UploadedFile($path, 'seller.xlsx', null, null, true), 'invoice_date' => now()->subDay()->toDateString()])
            ->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('INV-501')->assertSee('Ink Cyan')->assertSee('Faylda tapılmayan data:')->assertSee('HS Code');
        $this->post($url, ['needs_proforma' => 1])->assertRedirect()->assertSessionMissing('error');

        $inv = $this->inTenant($admin, fn () => Invoice::with('items')->firstOrFail());
        $this->assertSame(['INV-501', 'EUR', 600.0, 2], [$inv->number, $inv->currency, (float) $inv->total, $inv->items->count()]);
        $this->assertSame('Ink Black', $inv->items[1]->description);

        // a row completed by hand on the review screen
        $url = $this->post(route('invoices.import', $deal), ['file' => new UploadedFile($path, 'seller.xlsx', null, null, true), 'invoice_date' => now()->subDay()->toDateString()])->headers->get('Location');
        $this->post($url, ['needs_proforma' => 1, 'number' => 'INV-502', 'currency' => 'EUR', 'rows' => [['row' => 7, 'description' => 'Ink Cyan', 'quantity' => '100', 'unit_price' => '4,5', 'hs_code' => '321519']]])
            ->assertSessionMissing('error');
        $this->assertSame('321519', $this->inTenant($admin, fn () => Invoice::where('number', 'INV-502')->firstOrFail()->items()->first()->hs_code), 'the total follows from quantity × price');
    }

    public function test_import_needs_the_seller_but_not_a_contract(): void
    {
        Storage::fake('local');
        [$admin, $d] = $this->world();
        $deal = $this->inTenant($admin, fn () => Deal::create(['project_id' => $d['project']->id, 'code' => 'TD-2', 'title' => 'Boş', 'deal_date' => today(), 'currency' => 'EUR', 'status' => 'draft']));
        $this->actingAs($admin)->post(route('invoices.import', $deal), ['file' => $this->companySheet(self::ROWS), 'invoice_date' => today()->toDateString()])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'satıcını'));
        $this->post(route('invoices.manual', $deal), ['amount' => '100', 'invoice_date' => today()->toDateString(), 'currency' => 'EUR'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'satıcını'));

        // a seller without a purchase contract: the invoice is taken, with no contract
        $this->inTenant($admin, fn () => $deal->update(['supplier_id' => $d['seller']->id]));
        $res = $this->post(route('invoices.import', $deal), ['file' => $this->companySheet(self::ROWS), 'invoice_date' => today()->toDateString()]);
        $res->assertSessionMissing('error')->assertRedirectContains('/import/');
    }

    /** The seller's invoice as a PDF: Claude reads it into our columns (sizes into the description, European numbers made plain), then the usual review. */
    public function test_a_pdf_invoice_is_read_by_ai_reviewed_and_confirmed(): void
    {
        Storage::fake('local');
        $this->fakeCbar();
        [$admin, $d] = $this->world();
        $deal = $this->deal($admin, $d);
        $this->actingAs($admin);
        $pdf = function () {
            $path = tempnam(sys_get_temp_dir(), 'pvf');
            file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

            return new UploadedFile($path, 'ArtLabel LLC PVF26077082.pdf', 'application/pdf', null, true);
        };

        // no Claude key: a clear message, nothing kept
        $this->post(route('invoices.import', $deal), ['file' => $pdf(), 'invoice_date' => today()->toDateString()])->assertSessionHas('error', fn ($m) => str_contains($m, 'Claude API'));

        $c = $admin->company;
        $c->putSetting('ai.anthropic_key', Crypt::encryptString('sk-ant-test'));
        $c->save();
        $date = now()->subDays(20)->toDateString();
        $answer = ['number' => 'PVF26077082', 'invoice_date' => $date, 'currency' => 'EUR', 'seller' => 'Arconvert S.A.U. (Fedrigoni)', 'notes' => '',
            'seller_vat' => '', 'buyer' => 'Başqa Alıcı LLC', 'buyer_vat' => '', 'payment_terms' => '30% istehsaldan əvvəl, 70% yükləmədən əvvəl',
            'payments' => [['percent' => '30', 'amount' => '', 'note' => 'istehsaldan əvvəl', 'due_date' => today()->addDays(2)->toDateString()],
                ['percent' => '70', 'amount' => '', 'note' => 'yükləmədən əvvəl', 'due_date' => '']],
            'document_total' => '139896.96', 'adjustments' => [['label' => 'Endirim', 'amount' => '-2855.04', 'percent' => '2']],
            'lines' => [['proforma' => '', 'line_no' => '', 'product_code' => 'C370229520 / WNE0463', 'description' => 'WATERPROOF WHITE FSC SH6020 PLUS / WG80 — 48 reels, width 1000 mm, length 2000 m',
                'hs_code' => '4811.41.90', 'quantity' => '96000', 'uom' => 'M2', 'unit_price' => '1.487', 'total' => '142752.00']]];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.anthropic.com/*' => Http::response(['id' => 'm', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => json_encode($answer)]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]])]);
        $this->fakeCbar();

        $url = $this->post(route('invoices.import', $deal), ['file' => $pdf(), 'invoice_date' => today()->toDateString()])
            ->assertSessionHasNoErrors()->assertSessionMissing('error')->headers->get('Location');
        $this->assertStringContainsString('/invoices/import/', $url);
        Http::assertSent(fn (HttpRequest $r) => ($r->data()['model'] ?? '') === 'claude-opus-5-5'
            && collect($r->data()['messages'][0]['content'] ?? [])->contains(fn ($b) => ($b['type'] ?? '') === 'document' && $b['source']['media_type'] === 'application/pdf')
            && str_contains($r->data()['system'] ?? '', 'European format'));

        // the review: our columns from the PDF, the date and number from the document
        $this->get($url)->assertOk()->assertSee(__('AI oxudu'))->assertSee('Arconvert')->assertSee('WATERPROOF WHITE FSC SH6020 PLUS', false)
            ->assertSee('value="'.$date.'"', false)->assertSee('PVF26077082')->assertSee('recalc(r)', false);
        // the final amount printed differs from the lines: shown with its reason, and a choice to spread it
        $this->get($url)->assertSee('data-testid="total-differs"', false)->assertSee('139896.96', false)->assertSee('Endirim 2% −'.num(2855.04));
        // the document's number is on every line without its own; a line's own number stays
        $two = \App\Support\Invoices\InvoicePdfReader::analysis(['lines' => [$answer['lines'][0], ['proforma' => 'PVF-OTHER'] + $answer['lines'][0]]] + $answer);
        $this->assertSame(['PVF26077082', 'PVF-OTHER'], array_column(\App\Support\Invoices\AnyInvoiceSheet::rows($two['raw'], $two['map']), 'proforma'));
        // no number in the document: the one in its file name, and the review says so
        $none = \App\Support\Invoices\InvoicePdfReader::analysis(['number' => ''] + $answer, 'Proforma PVF26077082.pdf');
        $this->assertSame(['PVF26077082', true, 'PVF26077082'], [$none['number'], $none['number_from_name'], \App\Support\Invoices\AnyInvoiceSheet::rows($none['raw'], $none['map'])[0]['proforma']]);
        $this->assertFalse(\App\Support\Invoices\InvoicePdfReader::analysis($answer, 'Proforma 999999.pdf')['number_from_name'], 'the number in the document wins');
        foreach (['PFI 70012345_Firma_.pdf' => '70012345', 'FIRMA SO1234500011 - 11F.pdf' => 'SO1234500011', 'Invoice XX01.xlsx' => 'XX01', 'Proforma-10040 (2).pdf' => '10040',
            'proforma_25.11.2026.pdf' => null, 'Proforma 20261125.pdf' => null, 'Proforma 2026.pdf' => null, 'Proforma 2.pdf' => null, 'IMG_20261125_174947.jpg' => null, 'WhatsApp Image 2026-11-25 at 17.49.47.jpeg' => null, 'faktura.pdf' => null] as $file => $want) {
            $this->assertSame($want, \App\Support\Invoices\DocumentNumber::fromFileName($file), $file);
        }
        // the seller and the billed company are not this Trade's: a warning, and nothing is saved until it is confirmed
        $this->get($url)->assertSee('data-testid="party-warning"', false)->assertSee('Başqa Alıcı LLC')->assertSee('istehsaldan əvvəl');
        $this->post($url, ['needs_proforma' => 1, 'invoice_date' => $date])->assertSessionHas('error');
        $this->assertSame(0, $this->inTenant($admin, fn () => Invoice::count()));
        $this->post($url, ['needs_proforma' => 1, 'invoice_date' => $date, 'party_ok' => 1])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $inv = $this->inTenant($admin, fn () => Invoice::with('items', 'attachments')->firstOrFail());
        $this->paymentTerms($admin, $deal, $inv);
        $this->assertSame(['PVF26077082', 142752.0, 'EUR', $date], [$inv->number, (float) $inv->total, $inv->currency, $inv->invoice_date->toDateString()]);
        $item = $inv->items->first();
        $this->assertSame([96000.0, 1.487, 'M2', '48114190', 'C370229520 / WNE0463'], [(float) $item->quantity, (float) $item->unit_price, $item->uom, $item->hs_code, $item->product_code]);
        $this->assertStringContainsString('width 1000 mm', $item->description);
        $this->assertSame('ArtLabel LLC PVF26077082.pdf', $inv->attachments->first()?->original_name, 'the PDF stays with the invoice');

        // Claude cannot read it: the page says why, nothing is made
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'bad key']], 401)]);
        $this->fakeCbar();
        $url = $this->post(route('invoices.import', $deal), ['file' => $pdf(), 'invoice_date' => today()->toDateString()])->headers->get('Location');
        $this->get($url)->assertOk()->assertSee(__('Faktura oxunmadı'))->assertSee(__('Claude API açarı qəbul edilmədi — Tənzimləmələr → AI-da yoxlayın.'));
        $this->post($url, [])->assertRedirect($url);
        $this->assertSame(1, $this->inTenant($admin, fn () => Invoice::count()));
    }

    /** «Proformaya ehtiyac varmı?» has no default and must be answered; «No» keeps the proforma out of the lists. */
    public function test_the_need_of_a_proforma_is_asked_before_the_invoice_is_made(): void
    {
        $this->fakeCbar();
        [$admin, $d] = $this->world();
        $deal = $this->deal($admin, $d);
        $this->actingAs($admin);
        $url = $this->post(route('invoices.import', $deal), ['file' => $this->companySheet(self::ROWS), 'invoice_date' => now()->subDay()->toDateString()])->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('data-testid="proforma-question"', false)->assertSee('proforma: null', false);
        $this->post($url, [])->assertSessionHasErrors('needs_proforma');
        $this->assertSame(0, $this->inTenant($admin, fn () => Invoice::count()));
        $this->post($url, ['needs_proforma' => '0'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $inv = $this->inTenant($admin, fn () => Invoice::sole());
        $this->assertFalse($inv->needs_proforma);

        $this->post(route('invoices.logistics', $inv), ['logistics_mode' => 'actual', 'logistics_method' => 'total', 'logistics_amount' => '1000', 'logistics_currency' => 'EUR']);
        $this->post(route('invoices.commission', $inv), ['commission_rate' => '3,5']);
        $this->post(route('invoices.rub', $inv), ['fx_source' => 'forecast', 'fx_date' => today()->addDays(5)->toDateString(), 'fx_base_azn' => '2,0005', 'fx_target_azn' => '0,0211']);
        $kinds = fn () => $this->inTenant($admin, fn () => [Deal::findOrFail($deal->id)->listedDocuments()->pluck('kind')->sort()->values()->all(), Invoice::findOrFail($inv->id)->listedDocuments()->contains('kind', 'proforma')]);
        $this->assertSame([['commercial', 'packing', 'specification'], false], $kinds());
        $this->get(route('deals.show', $deal))->assertOk()->assertSee('ehtiyac yoxdur');
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('data-testid="needs-proforma"', false);

        // needed after all
        $this->post(route('invoices.needs-proforma', $inv), ['needs_proforma' => 1])->assertSessionHasNoErrors();
        $this->assertSame([['commercial', 'packing', 'proforma', 'specification'], true], $kinds());
    }

    /** «Əlavə invoice yarat»: a further invoice of the Trade gets only our commission — logistics 0, the main invoice's rate — and its documents at once. */
    public function test_an_additional_invoice_carries_only_the_commission(): void
    {
        Storage::fake('local');
        $this->fakeCbar();
        [$admin, $d] = $this->world();
        $deal = $this->deal($admin, $d);
        $this->actingAs($admin);
        $this->get(route('deals.show', $deal))->assertOk()->assertDontSee('data-testid="additional-invoice"', false);
        $this->importAndConfirm($deal, $this->companySheet(self::ROWS), now()->subDay()->toDateString())->assertSessionMissing('error');
        $main = $this->inTenant($admin, fn () => Invoice::sole());
        $this->post(route('invoices.logistics', $main), ['logistics_mode' => 'actual', 'logistics_method' => 'total', 'logistics_amount' => '1000', 'logistics_currency' => 'EUR']);
        $this->post(route('invoices.commission', $main), ['commission_rate' => '3,5']);
        $this->post(route('invoices.rub', $main), ['fx_source' => 'forecast', 'fx_date' => today()->addDays(5)->toDateString(), 'fx_base_azn' => '2,0005', 'fx_target_azn' => '0,0211']);
        $this->get(route('deals.show', $deal))->assertOk()->assertSee('data-testid="additional-invoice"', false)->assertSee('Əlavə invoice yarat');

        $rows = [['221620', 1, 'Ink Magenta', '32151900', 100, 'kg', 5, 500], ['221620', 2, 'Ink Yellow', '32151900', 200, 'kg', 2.5, 500]];
        $url = $this->post(route('invoices.import', $deal), ['files' => [$this->companySheet($rows)], 'invoice_date' => now()->subDay()->toDateString(), 'additional' => 1])
            ->assertSessionHasNoErrors()->assertSessionMissing('error')->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('data-testid="additional-commission"', false)->assertSee('value="3,5"', false)->assertSee('Əlavə invoice — yoxlayın və təsdiq edin');
        $this->post($url, ['needs_proforma' => 1, 'commission_rate' => ''])->assertSessionHasErrors('commission_rate');
        $this->post($url, ['needs_proforma' => 1, 'commission_rate' => '2'])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $extra = $this->inTenant($admin, fn () => Invoice::where('number', '221620')->with('salesDocuments', 'items')->sole());
        $main->refresh();
        $this->assertTrue($extra->isAdditional());
        $this->assertFalse($main->isAdditional());
        $this->assertSame([0.0, 2.0, 20.0], [(float) $extra->logistics_total, (float) $extra->commission_rate, (float) $extra->commission_total], 'no logistics; 2% of 1 000');
        $this->assertEqualsWithDelta((float) $main->fx_rate, (float) $extra->fx_rate, 1e-9, 'the rate of the main invoice');
        $this->assertSame('forecast', $extra->fx_source);
        $this->assertSame(['commercial', 'packing', 'proforma', 'specification'], $extra->salesDocuments->pluck('kind')->sort()->values()->all(), 'documents at once');
        $this->assertSame(0.0, (float) $extra->items->sum('logistics'));

        $this->get(route('deals.show', $deal))->assertOk()->assertSee('Əlavə invoice');
        $this->get(route('invoices.show', $extra))->assertOk()->assertSee('data-testid="additional-step"', false);
        $this->post(route('invoices.logistics', $extra), ['logistics_mode' => 'actual', 'logistics_method' => 'total', 'logistics_amount' => '50', 'logistics_currency' => 'EUR'])
            ->assertSessionHas('error');
        $this->assertSame(0.0, (float) $extra->refresh()->logistics_total);
    }

    /** «E-poçtla göndər»: only from the user's own connected mailbox; the letter as written, the document's PDF attached. */
    public function test_a_buyer_document_is_sent_by_email_from_the_users_mailbox(): void
    {
        Storage::fake('local');
        $this->fakeCbar();
        [$admin, $d] = $this->world();
        $deal = $this->deal($admin, $d);
        $this->actingAs($admin);
        $this->inTenant($admin, fn () => $d['buyer']->update(['email' => 'Buyer@Example.com']));
        $this->importAndConfirm($deal, $this->companySheet(self::ROWS), now()->subDay()->toDateString())->assertSessionMissing('error');
        $inv = $this->inTenant($admin, fn () => Invoice::sole());
        $this->post(route('invoices.logistics', $inv), ['logistics_mode' => 'actual', 'logistics_method' => 'total', 'logistics_amount' => '1000', 'logistics_currency' => 'EUR']);
        $this->post(route('invoices.commission', $inv), ['commission_rate' => '3,5']);
        $this->post(route('invoices.rub', $inv), ['fx_source' => 'forecast', 'fx_date' => today()->addDays(5)->toDateString(), 'fx_base_azn' => '2,0005', 'fx_target_azn' => '0,0211']);
        $doc = $this->inTenant($admin, fn () => \App\Models\SalesDocument::where('kind', 'commercial')->sole());

        // no mailbox: the window asks for one, nothing is sent
        $this->get(route('deals.show', $deal))->assertOk()->assertSee('data-testid="doc-email"', false)->assertSee('data-testid="mail-doc-connect"', false);
        $this->post(route('sales-documents.email', $doc), ['to' => 'buyer@example.com', 'subject' => 'S', 'body' => 'B'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Poçt qutusu'));

        $account = $this->inTenant($admin, fn () => \App\Models\MailAccount::create(['user_id' => $admin->id, 'email' => 'me@example.com', 'host' => 'imap.gmail.com', 'username' => 'me@example.com', 'password' => 'app-pass']));
        $this->assertSame(['host' => 'smtp.gmail.com', 'port' => 465, 'encryption' => 'ssl'], $account->smtp());
        $this->assertSame(['host' => 'mail.example.org', 'port' => 587, 'encryption' => 'tls'], (new \App\Models\MailAccount(['host' => 'mail.example.org', 'smtp_encryption' => 'tls']))->smtp());
        $this->partialMock(\App\Support\Mail\DocumentMailer::class, fn ($m) => $m->shouldReceive('mailer')->andReturn(\Illuminate\Support\Facades\Mail::mailer('array')));

        $payload = $this->inTenant($admin, fn () => \App\Support\Mail\DocumentMailer::payload($doc->fresh(), $admin));
        $this->assertSame(['buyer@example.com', 'ru'], [$payload['to'], $payload['lang']], 'the buyer is in Russia');
        $this->assertStringContainsString('Добрый день', $payload['drafts']['ru']['body']);
        $this->assertStringContainsString($doc->number, $payload['drafts']['en']['subject']);
        $this->get(route('deals.show', $deal))->assertOk()->assertSee('data-testid="mail-doc-send"', false)->assertSee('me@example.com');

        $this->post(route('sales-documents.email', $doc), ['to' => 'buyer@example.com, not-an-address', 'subject' => 'S', 'body' => 'B'])->assertSessionHasErrors('to_list.1');
        $this->post(route('sales-documents.email', $doc), ['to' => 'buyer@example.com; boss@example.com', 'cc' => 'me@example.com', 'subject' => 'Commercial Invoice', 'body' => "Добрый день!\nВо вложении."])
            ->assertSessionHasNoErrors()->assertSessionMissing('error')->assertSessionHas('success');

        $sent = \Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $email = $sent[0]->getOriginalMessage();
        $this->assertSame(['buyer@example.com', 'boss@example.com'], array_map(fn ($a) => $a->getAddress(), $email->getTo()));
        $this->assertSame('me@example.com', $email->getFrom()[0]->getAddress());
        $this->assertSame('me@example.com', $email->getCc()[0]->getAddress());
        $this->assertSame('Commercial Invoice', $email->getSubject());
        $this->assertSame([\App\Support\Mail\DocumentMailer::fileName($doc)], array_map(fn ($p) => $p->getFilename(), $email->getAttachments()));
        $this->assertStringStartsWith('%PDF', $email->getAttachments()[0]->getBody());
        $this->assertNotNull($doc->fresh()->emailed_at);
        $this->assertSame('sent', \App\Models\MailLog::withoutGlobalScopes()->where('kind', 'document')->sole()->status);
        $this->get(route('deals.show', $deal))->assertOk()->assertSee('data-testid="doc-emailed"', false);
    }

    /** Several documents uploaded together (an Excel and a PDF): one review, one invoice with the goods of all of them. */
    public function test_several_documents_become_one_invoice(): void
    {
        Storage::fake('local');
        $this->fakeCbar();
        [$admin, $d] = $this->world();
        $deal = $this->deal($admin, $d);
        $this->actingAs($admin);
        $admin->company->putSetting('ai.anthropic_key', Crypt::encryptString('sk-ant-test'));
        $admin->company->save();
        $pdf = function (string $name, string $mark) {
            $path = tempnam(sys_get_temp_dir(), 'pvf');
            file_put_contents($path, "%PDF-1.4\n%$mark\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

            return new UploadedFile($path, $name, 'application/pdf', null, true);
        };
        $line = ['proforma' => '', 'line_no' => '1', 'product_code' => '', 'description' => 'White film', 'hs_code' => '', 'quantity' => '100', 'uom' => 'M2', 'unit_price' => '2', 'total' => '200.00'];
        $answer = ['number' => 'P-900', 'invoice_date' => '', 'currency' => 'EUR', 'seller' => '', 'notes' => '', 'seller_vat' => '', 'buyer' => '', 'buyer_vat' => '', 'payment_terms' => '100% avans',
            'payments' => [['percent' => '100', 'amount' => '', 'note' => 'avans', 'due_date' => '']], 'document_total' => '180.00', 'adjustments' => [], 'lines' => [$line]];
        $claude = function (int $status = 200) use ($answer) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(['api.anthropic.com/*' => $status === 200 ? Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($answer)]], 'usage' => []])
                : Http::response(['error' => ['message' => 'busy']], $status)]);
            $this->fakeCbar();
        };
        $send = fn (array $files) => $this->post(route('invoices.import', $deal), ['files' => $files, 'invoice_date' => now()->subDay()->toDateString()]);

        $send([$pdf('a.pdf', 'x'), $pdf('b.pdf', 'x')])->assertSessionHasErrors('file');   // the same document twice

        // Claude is busy: the page says which document, and reading again takes only that one
        $claude(529);
        $url = $send([$this->companySheet(self::ROWS), $pdf('film.pdf', 'x')])->assertSessionHasNoErrors()->assertSessionMissing('error')->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('film.pdf:')->assertSee('Yenidən oxu');
        $claude();
        $this->post($url.'/retry')->assertRedirect($url);

        $this->get($url)->assertOk()->assertSee('data-testid="documents"', false)->assertSee('2 sənəd oxundu')->assertSee('221619 + P-900')->assertSee('White film')->assertSee('data-testid="total-differs"', false);
        $this->post($url, ['needs_proforma' => 1])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $inv = $this->inTenant($admin, fn () => Invoice::with('items', 'attachments')->sole());
        $goods = array_sum(array_column(self::ROWS, 7));
        $this->assertSame(['221619 + P-900', count(self::ROWS) + 1, 'EUR'], [$inv->number, $inv->items->count(), $inv->currency]);
        $this->assertEqualsWithDelta($goods + 200, (float) $inv->total, 0.011);
        $this->assertSame(range(1, count(self::ROWS) + 1), $inv->items->pluck('line_no')->map(fn ($n) => (int) $n)->all(), 'numbered through');
        $this->assertSame(['film.pdf', 'proforma.xlsx'], $inv->attachments->pluck('original_name')->sort()->values()->all());
        $this->assertEqualsWithDelta(180 / ($goods + 180) * 100, (float) $inv->instalments()->sole()->percent, 0.001, 'the terms of one document cover its share');

        // one of them alone is already here
        $url = $send([$pdf('film.pdf', 'x')])->headers->get('Location');
        $this->post($url, ['needs_proforma' => 1])->assertSessionHas('error', fn ($m) => str_contains($m, 'P-900'));

        // many lines come as one field; different currencies need a confirmation
        $rows = array_map(fn ($i) => ['description' => 'Item '.$i, 'quantity' => 1, 'unit_price' => 1, 'total' => 1], range(1, 600));
        $this->post($url, ['needs_proforma' => 1, 'number' => 'P-901', 'rows_json' => json_encode($rows)])->assertSessionMissing('error');
        $this->assertSame(600, $this->inTenant($admin, fn () => Invoice::where('number', 'P-901')->sole()->items()->count()));
        $two = \App\Support\Invoices\InvoiceBundle::combine([['name' => 'a.pdf', 'analysis' => \App\Support\Invoices\InvoicePdfReader::analysis($answer)],
            ['name' => 'b.pdf', 'analysis' => \App\Support\Invoices\InvoicePdfReader::analysis(['number' => 'P-2', 'currency' => 'USD'] + $answer)]]);
        $this->assertSame('100', (string) $two['payments'][0]['percent'], 'the same terms stay as they are');
        $this->assertSame(['currency'], $this->inTenant($admin, fn () => array_column(\App\Support\Invoices\PartyCheck::warnings($two, $deal), 'side')));
    }

    /** The terms read with the invoice: parts, a reminder for the dated one, closed when it is paid; edited on the invoice. */
    private function paymentTerms($admin, Deal $deal, Invoice $inv): void
    {
        $plan = fn () => $this->inTenant($admin, fn () => array_map(fn ($p) => [$p['amount'], $p['left']], PaymentPlan::forDeal(Deal::findOrFail($deal->id))[$inv->id]));
        $remind = fn () => $this->inTenant($admin, fn () => app(\App\Services\ReminderService::class)->generate($admin->company));
        $unread = fn () => $this->inTenant($admin, fn () => Reminder::where('source', 'invoice_payment')->whereNull('read_at')->count());
        $this->assertSame('30% istehsaldan əvvəl, 70% yükləmədən əvvəl', $inv->payment_terms);
        $this->assertSame([[42825.6, 42825.6], [99926.4, 99926.4]], $plan());
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('data-testid="payment-plan"', false)->assertSee('yükləmədən əvvəl');
        $remind();
        $remind();
        $this->assertSame(1, $unread(), 'one reminder, for the part with a date');

        $this->inTenant($admin, function () use ($deal) {
            $account = \App\Models\BankAccount::create(['name' => 'EUR', 'bank_name' => 'Bank', 'currency' => 'EUR', 'opening_balance' => 0]);
            \App\Models\SupplierPayment::create(['deal_id' => $deal->id, 'counterparty_id' => $deal->supplier_id, 'payment_date' => today(), 'currency' => 'EUR',
                'amount' => 50000, 'bank_account_id' => $account->id, 'account_currency' => 'EUR', 'cbar_rate' => 1.9, 'cbar_account_rate' => 1.9, 'cbar_cross' => 1, 'bank_rate' => 1,
                'account_amount_cbar' => 50000, 'account_amount' => 50000, 'difference' => 0, 'difference_azn' => 0, 'fee_amount' => 0, 'fee_account_amount' => 0]);
        });
        $this->assertSame([[42825.6, 0.0], [99926.4, 92752.0]], $plan(), 'a payment covers the parts in order');
        $remind();
        $this->assertSame(0, $unread(), 'the paid part no longer reminds');

        $put = fn (array $rows) => $this->from(route('invoices.show', $inv))->put(route('invoices.payment-plan', $inv), ['plan_present' => 1, 'payment_terms' => 'Yeni', 'payment_terms_lang' => 'it', 'plan' => $rows]);
        $put([['percent' => '80', 'amount' => '', 'note' => '', 'due_date' => ''], ['percent' => '30', 'amount' => '', 'note' => '', 'due_date' => '']])->assertSessionHasErrors('plan');
        $put([['percent' => '', 'amount' => '42 752,00', 'note' => 'avans', 'due_date' => ''], ['percent' => '', 'amount' => '100000', 'note' => '', 'due_date' => today()->toDateString()]])->assertSessionHasNoErrors();
        $this->assertSame([[42752.0, 0.0], [100000.0, 92752.0]], $plan());
        $this->assertSame('it', $this->inTenant($admin, fn () => $inv->fresh()->payment_terms_lang));
        $remind();
        $this->assertSame(1, $unread());
    }

    /** The terms in another language, by Claude; a bad answer or an unknown language is said in the JSON, with HTTP 200. */
    public function test_payment_terms_are_translated(): void
    {
        $admin = $this->makeCompany();
        $this->actingAs($admin);
        $send = fn (string $lang, array $texts) => $this->postJson(route('ajax.terms.translate'), ['lang' => $lang, 'texts' => $texts])->assertOk();
        $send('fr', ['30% avans'])->assertJson(['ok' => false]);   // no key yet
        $admin->company->putSetting('ai.anthropic_key', Crypt::encryptString('sk-ant-test'));
        $admin->company->save();
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode(['texts' => ['30% d’acompte', 'avant expédition']])]]])]);
        $send('fr', ['30% avans', 'yükləmədən əvvəl'])->assertJson(['ok' => true, 'texts' => ['30% d’acompte', 'avant expédition']]);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->data()['messages'][0]['content'], 'Language: French'));
        $send('fr', ['one text only'])->assertJson(['ok' => false]);
        $send('xx', ['30% avans'])->assertJson(['ok' => false]);
    }

    /** Legal forms, spaces, case, alphabet and brands do not make two companies different; another company does. */
    public function test_document_parties_are_compared_loosely(): void
    {
        foreach ([['Blumer Maschi nenbau AG', 'BLUMER MASCHINENBAU'], ['Arconvert S.A.U. (Fedrigoni)', 'Fedrigoni Self-Adhesives'], ['ООО «Вектор»', 'VEKTOR LLC'], ['', 'Satıcı GmbH'], ['Nümunə MMC', 'NUMUNE LLC']] as [$a, $b]) {
            $this->assertTrue(PartyCheck::same($a, $b), "{$a} = {$b}");
        }
        foreach ([['Arconvert S.A.U.', 'Blumer Maschinenbau AG'], ['Delta Trading LLC', 'Omega Trading LLC'], ['Alfa Line LLC', 'ARTLABEL']] as [$a, $b]) {
            $this->assertFalse(PartyCheck::same($a, $b), "{$a} ≠ {$b}");
        }
        $this->assertTrue(PartyCheck::same('Alfa', 'Omega', 'AZ 1234567', '1234567'), 'the same tax number is the same company');
    }
}
