<?php

namespace Tests\Feature;

use App\Models\PackingAiRun;
use App\Models\SalesDocument;
use App\Support\Packing\PackingAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** «AI ilə düzəlt»: the manufacturer's packing list (any layout) into our form by Claude — the API faked here. */
class PackingAiTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    private function packing(): array
    {
        config(['glaust.invoice_approval_flow' => false]);
        [$admin, $inv] = $this->calculated();
        $this->applyRub($inv);

        return [$admin, $this->inTenant($admin, fn () => SalesDocument::where('kind', 'packing')->firstOrFail())];
    }

    /** Claude's answer first: the CBAR fake answers every other request (and would shadow a stub added after it). */
    private function fakeClaude($response): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.anthropic.com/*' => $response]);
        $this->fakeCbar();
    }

    private function manufacturerXlsx(): UploadedFile
    {
        $book = new Spreadsheet;
        $ws = $book->getActiveSheet();
        $ws->fromArray([['Order line', 'Article', 'Description', 'Barcode', 'Qty m2', 'Net', 'Gross'],
            ['NLAOBLX/001', 'BJ9930436', 'Self-adhesive paper', '4006000000011', '2938', '389.1', '409.4'],
            ['NLAOBLX/001', 'BJ9930437', 'Self-adhesive paper', '4006000000028', '2938', '389.2', '409.5']]);
        $path = tempnam(sys_get_temp_dir(), 'pl').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'manufacturer PL.xlsx', null, null, true);
    }

    private function answer(): array
    {
        $table = [
            'columns' => [['label' => 'No', 'role' => 'no'], ['label' => 'Description', 'role' => 'description'], ['label' => 'HS Code', 'role' => 'hs_code'],
                ['label' => 'QTY', 'role' => 'quantity'], ['label' => 'UOM', 'role' => 'uom'], ['label' => 'Netto (kg)', 'role' => 'net'], ['label' => 'Brutto (kg)', 'role' => 'gross'],
                ['label' => 'Order line', 'role' => 'other'], ['label' => 'Article', 'role' => 'other'], ['label' => 'Barcode', 'role' => 'other']],
            'rows' => [
                ['kind' => 'item', 'cells' => ['1', 'Self-adhesive paper', '4810', '2938', 'm2', '389.1', '409.4', 'NLAOBLX/001', 'BJ9930436', '4006000000011']],
                ['kind' => 'item', 'cells' => ['2', 'Self-adhesive paper', '4810', '2938', 'm2', '389.2', '409.5', 'NLAOBLX/001', 'BJ9930437', '4006000000028']],
                ['kind' => 'subtotal', 'cells' => ['', 'Total for order line NLAOBLX/001', '', '5876', 'm2', '778.3', '818.9', '', '', '']],
            ],
            'totals' => ['quantity' => '5876', 'uom' => 'm2', 'net' => '778.3', 'gross' => '818.9', 'pallets' => '2', 'packages' => '2'],
            'warnings' => ['HS kodu proformadan götürüldü.'],
        ];

        return ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => PackingAi::MODEL, 'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => json_encode($table)]], 'usage' => ['input_tokens' => 1200, 'output_tokens' => 900]];
    }

    public function test_the_key_is_kept_encrypted_and_the_files_become_our_table(): void
    {
        [$admin, $pl] = $this->packing();
        $files = ['files' => [$this->manufacturerXlsx(), UploadedFile::fake()->create('scan.pdf', 50, 'application/pdf')]];

        // no key: told where to put it
        $this->post(route('packing-ai.start', $pl), $files)->assertOk()->assertJson(['ok' => false]);
        $this->get(route('settings.ai'))->assertOk()->assertSee('Claude API');
        $this->put(route('settings.ai.update'), ['anthropic_key' => 'not-a-key'])->assertSessionHasErrors('anthropic_key');
        $this->put(route('settings.ai.update'), ['anthropic_key' => 'sk-ant-test_123'])->assertSessionHasNoErrors();
        $stored = $admin->company->fresh()->setting('ai.anthropic_key');
        $this->assertNotSame('sk-ant-test_123', $stored);
        $this->assertSame('sk-ant-test_123', Crypt::decryptString($stored));
        $this->put(route('settings.ai.update'), ['anthropic_key' => ''])->assertSessionHasNoErrors();   // empty keeps it
        $this->assertTrue($this->inTenant($admin, fn () => PackingAi::configured()));
        $this->get(route('settings.ai'))->assertOk()->assertDontSee('sk-ant-test_123');

        $this->fakeClaude(Http::response($this->answer()));
        $r = $this->post(route('packing-ai.start', $pl), ['files' => [$this->manufacturerXlsx(), UploadedFile::fake()->create('scan.pdf', 50, 'application/pdf')]])
            ->assertOk()->assertJson(['ok' => true]);
        $this->get($r->json('url'))->assertOk()->assertJson(['ok' => true, 'status' => 'done']);

        Http::assertSent(function (HttpRequest $req) {
            if (! str_contains($req->url(), 'api.anthropic.com')) {
                return false;
            }
            $body = $req->data();
            $types = collect($body['messages'][0]['content'])->pluck('type');

            return $req->hasHeader('x-api-key', 'sk-ant-test_123') && $req->hasHeader('anthropic-version')
                && $body['model'] === 'claude-opus-5-5' && $body['output_config']['format']['type'] === 'json_schema'
                && $types->contains('document')
                && collect($body['messages'][0]['content'])->contains(fn ($b) => $b['type'] === 'text' && str_contains($b['text'], "BJ9930436\tSelf-adhesive paper"));
        });

        $pl = $this->inTenant($admin, fn () => SalesDocument::find($pl->id));
        $this->assertTrue($pl->hasTable());
        $this->assertCount(10, $pl->packing_table['columns']);
        $this->assertSame('BJ9930437', $pl->packing_table['rows'][1]['cells'][8]);
        $this->assertSame(['pallets' => 2, 'weight' => 818.9, 'packed' => 778.3], $pl->packingTotals());
        $this->assertSame(['manufacturer PL.xlsx', 'scan.pdf'], $pl->packing_table['sources']);
        $run = $this->inTenant($admin, fn () => PackingAiRun::latest('id')->first());
        $this->assertSame(1200, $run->usage['input_tokens']);
        $this->assertDirectoryDoesNotExist(storage_path('app/packing-ai/'.$admin->company_id.'/'.$run->id), 'uploaded files are not kept');

        // the page edits it, the PDF prints it (landscape: many columns)
        $this->get(route('sales-documents.show', $pl))->assertOk()->assertSee('Packing List cədvəli')->assertSee('HS kodu proformadan götürüldü.')->assertSee(__('AI dəyişikliyini geri al'));
        $this->get(route('sales-documents.pdf', $pl))->assertOk();
        $table = $pl->packing_table;
        $table['rows'][0]['cells'][5] = '390.0';
        $this->put(route('sales-documents.update', $pl), ['number' => $pl->number, 'doc_date' => today()->toDateString(), 'table_json' => json_encode($table)])->assertSessionHasNoErrors();
        $this->assertSame('390.0', $this->inTenant($admin, fn () => SalesDocument::find($pl->id))->packing_table['rows'][0]['cells'][5]);

        // back to what it was: our form with the proforma's products
        $this->post(route('packing-ai.undo', $pl))->assertRedirect();
        $pl = $this->inTenant($admin, fn () => SalesDocument::find($pl->id));
        $this->assertSame('N of Pallets', $pl->packing_table['columns'][7]['label']);
        $this->get(route('sales-documents.show', $pl))->assertOk()->assertSee('Proforma ilə yoxlama');
    }

    public function test_a_refused_key_ends_the_run_with_a_message(): void
    {
        [$admin, $pl] = $this->packing();
        $this->put(route('settings.ai.update'), ['anthropic_key' => 'sk-ant-wrong']);
        $this->fakeClaude(Http::response(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401));

        $r = $this->post(route('packing-ai.start', $pl), ['files' => [UploadedFile::fake()->image('pl.png')]])->assertOk()->assertJson(['ok' => true]);
        $this->get($r->json('url'))->assertOk()->assertJson(['status' => 'failed', 'message' => __('Claude API açarı qəbul edilmədi — Tənzimləmələr → AI-da yoxlayın.')]);
        $this->assertCount(8, $this->inTenant($admin, fn () => SalesDocument::find($pl->id))->packing_table['columns'], 'our form unchanged');

        $this->post(route('packing-ai.start', $pl), ['files' => [UploadedFile::fake()->create('virus.exe', 10)]])->assertOk()->assertJson(['ok' => false]);
    }

    public function test_a_key_entered_in_one_company_of_the_group_works_in_all(): void
    {
        $a = $this->makeCompany('Birinci MMC', 'a@test.az');
        $b = $this->makeCompany('Ikinci MMC', 'b@test.az');
        \App\Support\Tenancy\CompanyGroup::link($a->company, $b->company);
        $this->assertFalse($this->inTenant($b, fn () => PackingAi::configured()));

        $a->company->putSetting('ai.anthropic_key', Crypt::encryptString('sk-ant-group_1'));
        $a->company->save();
        $this->assertSame('sk-ant-group_1', $this->inTenant($b, fn () => PackingAi::key()));
        $this->actingAs($b)->get(route('settings.ai'))->assertOk()->assertSee('qrupdakı');

        // a key that no longer decrypts (another APP_KEY): said so, not silently «no key»
        $b->company->putSetting('ai.anthropic_key', 'not-encrypted');
        $b->company->save();
        $this->get(route('settings.ai'))->assertOk()->assertSee('açarı yenidən daxil edin');
        $this->assertSame('sk-ant-group_1', $this->inTenant($b, fn () => PackingAi::key()), 'the group key still serves');
    }
}
