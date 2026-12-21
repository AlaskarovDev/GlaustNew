<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Deal;
use App\Models\Project;
use App\Models\User;
use App\Support\Contracts\ContractReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** A contract read from its file by AI: the form filled in, the other side into the CRM, the file kept with the contract. */
class ContractImportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(bool $key = true): User
    {
        Storage::fake('local');
        $this->fakeCbar();
        $admin = $this->makeCompany();
        if ($key) {
            $admin->company->putSetting('ai.anthropic_key', Crypt::encryptString('sk-ant-test'));
            $admin->company->save();
        }
        $this->actingAs($admin);

        return $admin;
    }

    private function file(string $name = 'Contract 7.pdf', string $body = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n"): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ctr');
        file_put_contents($path, $body);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function answer(array $over = [], array $party = []): array
    {
        return array_replace([
            'our_side' => 'found', 'our_party' => 'Test LLC', 'kind' => 'purchase',
            'party' => array_replace(['crm_id' => '', 'name' => 'Sample Inks Co., Ltd', 'director_name' => 'Li Example', 'voen' => 'TAX 123-456', 'country' => 'Çin', 'city' => 'Jinan',
                'address' => 'Example road 1', 'phone' => '+86 100', 'email' => 'sales@example.com', 'website' => '', 'bank_name' => 'Example Bank', 'iban' => '1234567890',
                'swift' => 'EXMPCNBJ', 'notes' => ''], $party),
            'number' => 'SMP/01', 'contract_date' => '2026-03-02', 'start_date' => '2026-03-02', 'end_date' => '2028-12-31', 'auto_renew' => 'yes',
            'subject' => 'Mürəkkəblərin alışı', 'amount' => '', 'currency' => 'USD', 'payment_terms' => '45 gün ərzində', 'payments' => [], 'signed' => 'both', 'amendment_to' => '',
            'party_block' => "Sample Inks Co., Ltd\r\nExample road 1, Jinan, China\n\nsales@example.com",
            'service' => array_fill_keys(['route_from', 'route_to', 'transport_mode', 'tariff', 'tariff_currency', 'tariff_unit', 'transit_days', 'payment_days', 'payment_basis'], ''),
            'notes' => 'Çatdırılma: CIF Poti', 'check' => '',
        ], $over);
    }

    private function claude(array $answer, int $status = 200): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.anthropic.com/*' => $status === 200
            ? Http::response(['model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($answer)]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]])
            : Http::response(['error' => ['message' => 'bad key']], $status)]);
        $this->fakeCbar();
    }

    private function upload(?UploadedFile $file = null): string
    {
        return $this->post(route('contracts.import'), ['file' => $file ?? $this->file()])
            ->assertSessionHasNoErrors()->assertSessionMissing('error')->headers->get('Location');
    }

    private function form(string $url, array $over = []): array
    {
        return array_replace(['import_token' => basename($url), 'number' => 'SMP/01', 'contract_date' => '2026-03-02', 'kind' => 'purchase', 'subject' => '', 'amount' => '0',
            'currency' => 'USD', 'start_date' => '2026-03-02', 'end_date' => '2028-12-31', 'status' => 'signed'], $over);
    }

    public function test_the_other_side_goes_into_the_crm_with_the_contract(): void
    {
        $admin = $this->admin();
        $this->claude($this->answer());
        $this->get(route('contracts.create'))->assertOk()->assertSee(route('contracts.import'));
        $url = $this->upload();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'anthropic')
            && collect($r->data()['messages'][0]['content'])->contains(fn ($b) => ($b['type'] ?? '') === 'document'));

        $this->get($url)->assertOk()->assertSee('value="SMP/01"', false)->assertSee('value="2026-03-02"', false)->assertSee('Sample Inks Co., Ltd')->assertSee('name="party_new"', false);
        $this->assertSame([0, 0], $this->inTenant($admin, fn () => [Contract::count(), Counterparty::count()]), 'nothing is saved before the person confirms');

        $party = ['name' => 'Sample Inks Co., Ltd', 'country' => 'Çin', 'voen' => 'TAX123-456', 'director_name' => 'Li Example', 'swift' => 'EXMPCNBJ', 'notes' => 'Hesab: 1234567890'];
        // a mistake in the contract: no half-made CRM record stays behind
        $this->from($url)->post(route('contracts.store'), $this->form($url, ['party_new' => '1', 'party' => $party, 'currency' => 'XXX']))->assertRedirect($url)->assertSessionHasErrors('currency');
        $this->assertSame(0, $this->inTenant($admin, fn () => Counterparty::count()));

        $this->post(route('contracts.store'), $this->form($url, ['party_new' => '1', 'party' => $party]))->assertSessionHasNoErrors();
        [$c, $cp] = $this->inTenant($admin, fn () => [Contract::with('attachments')->firstOrFail(), Counterparty::firstOrFail()]);
        $this->assertSame(['supplier', 'TAX123-456', 'Li Example', 'Çin', $cp->id], [$cp->type, $cp->voen, $cp->director_name, $cp->country, $c->counterparty_id]);
        $this->assertSame('Contract 7.pdf', $c->attachments->first()?->original_name);
        Storage::disk('local')->assertExists($c->attachments->first()->path);
        $this->get($url)->assertNotFound();   // used once
        $this->post(route('contracts.store'), $this->form($url, ['number' => 'SMP/02', 'counterparty_id' => $cp->id]))->assertSessionHas('error');
    }

    public function test_the_waiting_page_counts_the_seconds(): void
    {
        $this->admin();
        \Illuminate\Support\Facades\Bus::fake();   // Claude has not answered yet
        $url = $this->upload();
        $this->travel(12)->seconds();
        $this->get($url)->assertOk()->assertSee('AI müqaviləni oxuyur')->assertSee('role="timer"', false)->assertSee('<span x-text="s">12</span>', false);
    }

    public function test_a_known_company_is_found_and_only_its_empty_fields_are_filled(): void
    {
        $admin = $this->admin();
        $cp = $this->inTenant($admin, fn () => Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'SAMPLE INKS', 'country' => 'Çin', 'phone' => '+86 999']));
        $this->claude($this->answer(['signed' => 'one', 'our_side' => 'not_found', 'our_party' => 'Other Firm'], ['crm_id' => (string) $cp->id]));
        $url = $this->upload();
        $this->get($url)->assertOk()->assertSee(__('CRM-də tapıldı:'))->assertSee('Other Firm')->assertSee('name="party_fill"', false);
        $this->post(route('contracts.store'), $this->form($url, ['counterparty_id' => $cp->id, 'party_fill' => '1']))->assertSessionHasNoErrors();
        $cp = $this->inTenant($admin, fn () => Counterparty::sole());
        $this->assertSame(['SAMPLE INKS', '+86 999', 'TAX123-456', 'Jinan'], [$cp->name, $cp->phone, $cp->voen, $cp->city]);
    }

    public function test_a_word_file_is_sent_as_text(): void
    {
        $this->admin();
        $path = tempnam(sys_get_temp_dir(), 'dcx');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>Contract SMP/01 between Test LLC and Sample Inks, delivery CIF Poti</w:t></w:r></w:p><w:tbl><w:tr><w:tc><w:p><w:r><w:t>Buyer &amp; payer</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Seller</w:t><w:delText>old</w:delText></w:r></w:p></w:tc></w:tr></w:tbl></w:body></w:document>');
        $zip->close();
        $this->claude($this->answer());
        $url = $this->upload(new UploadedFile($path, 'Contract.docx', null, null, true));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'anthropic') && collect($r->data()['messages'][0]['content'])
            ->contains(fn ($b) => str_contains($b['text'] ?? '', 'CIF Poti') && str_contains($b['text'], 'Buyer & payer') && ! str_contains($b['text'], 'old')));
        $this->get($url)->assertOk()->assertSee('SMP/01');
    }

    public function test_failures_are_explained_and_permissions_hold(): void
    {
        $admin = $this->admin(false);
        $this->post(route('contracts.import'), ['file' => $this->file()])->assertSessionHas('error', fn ($m) => str_contains($m, 'Claude API'));
        $admin->company->putSetting('ai.anthropic_key', Crypt::encryptString('sk-ant-test'));
        $admin->company->save();
        $this->post(route('contracts.import'), ['file' => $this->file('Contract.pdf', '<html></html>')])->assertSessionHasErrors('file');
        $this->post(route('contracts.import'), ['file' => $this->file('Contract.doc')])->assertSessionHasErrors('file');

        $this->claude([], 401);
        $url = $this->upload();
        $this->get($url)->assertOk()->assertSee(__('Müqavilə oxunmadı'))->assertSee(__('Claude API açarı qəbul edilmədi — Tənzimləmələr → AI-da yoxlayın.'));

        $this->actingAs($this->makeUser($admin->company, 'manager', 'm@test.az'))->get($url)->assertNotFound();   // another user's upload
        $this->actingAs($this->makeUser($admin->company, 'accountant', 'a@test.az'))->post(route('contracts.import'), ['file' => $this->file()])->assertForbidden();
    }

    public function test_values_the_form_would_refuse_are_moved_or_dropped(): void
    {
        $d = ContractReader::clean($this->answer(['amount' => '1000.00', 'contract_date' => '2026-02-31', 'currency' => 'usd',
            'payments' => [['due_date' => '2026-05-01', 'amount' => '1500.00', 'note' => '']]], ['crm_id' => '77', 'swift' => 'BAD', 'email' => 'x']), [5]);
        $this->assertSame([null, 'USD', 1000.0, [], null], [$d['contract']['contract_date'], $d['contract']['currency'], $d['contract']['amount'], $d['payments'], $d['crm_id']]);
        $this->assertSame(['', '', ''], [$d['party']['iban'], $d['party']['swift'], $d['party']['email']]);
        $this->assertStringContainsString('1234567890', $d['party']['notes']);
    }

    private function order(User $admin): array
    {
        return $this->inTenant($admin, function () {
            $cp = fn ($type, $name) => Counterparty::create(['type' => $type, 'entity_type' => 'legal', 'name' => $name, 'country' => 'Çin']);
            [$buyer, $seller] = [$cp('customer', 'Buyer Example'), $cp('supplier', 'Sample Inks Co., Ltd')];

            return [$buyer, $seller, Project::create(['code' => 'PRJ-1', 'name' => 'L', 'status' => 'active', 'priority' => 'medium', 'currency' => 'EUR'])];
        });
    }

    private function trade(array $over): array
    {
        return array_replace(['title' => 'Partiya', 'deal_date' => today()->toDateString(), 'currency' => 'USD', 'status' => 'draft'], $over);
    }

    public function test_without_ai_a_contract_file_is_only_kept_with_the_order(): void
    {
        $admin = $this->admin(false);
        [$buyer, $seller, $project] = $this->order($admin);
        $post = fn (array $over) => $this->post(route('deals.store', $project), $this->trade($over));
        $post(['purchase_contract_file' => $this->file()])->assertSessionHasErrors('purchase_contract_file');   // no seller chosen
        $post(['code' => 'A-1', 'supplier_id' => $seller->id, 'purchase_contract_file' => $this->file()])->assertSessionHasNoErrors();
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'anthropic'));
        $deal = $this->inTenant($admin, fn () => Deal::with('attachments')->sole());
        $this->assertSame([null, 0], [$deal->purchase_contract_id, $this->inTenant($admin, fn () => Contract::count())]);
        $file = $deal->attachments->sole();
        $this->assertSame(['Contract 7.pdf', 'purchase'], [$file->original_name, $file->side]);
        $this->get(route('deals.show', [$deal, 'tab' => 'contracts']))->assertOk()->assertSee('Contract 7.pdf')->assertDontSee('data-testid="contract-read"', false);

        // a wrong file is removed on the form
        $this->get(route('deals.edit', $deal))->assertOk()->assertSee('Contract 7.pdf')->assertSee('Faylı sil');
        $this->put(route('deals.update', $deal), $this->trade(['code' => 'A-1', 'supplier_id' => $seller->id, 'remove_files' => [$file->id]]))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->inTenant($admin, fn () => $deal->attachments()->count()));
        Storage::disk('local')->assertMissing($file->path);
    }

    public function test_a_contract_file_on_an_order_becomes_its_contract_and_fills_the_crm(): void
    {
        $admin = $this->admin();
        [$buyer, $seller, $project] = $this->order($admin);
        $this->inTenant($admin, fn () => $seller->update(['country' => 'Azərbaycan']));   // the default of a card made from the name alone
        $this->claude($this->answer());
        $post = fn (array $over) => $this->post(route('deals.store', $project), $this->trade($over));
        $post(['code' => 'A-1', 'supplier_id' => $seller->id, 'purchase_contract_file' => $this->file()])->assertSessionHasNoErrors();
        [$deal, $c, $cp] = $this->inTenant($admin, fn () => [Deal::firstOrFail(), Contract::with('attachments')->sole(), $seller->fresh()]);
        $this->assertSame([$c->id, 'SMP/01', $seller->id, 'purchase', 'signed'], [$deal->purchase_contract_id, $c->number, $c->counterparty_id, $c->kind, $c->status]);
        $this->assertSame(['Contract 7.pdf', null], [$c->attachments->sole()->original_name, $c->attachments->sole()->side]);
        $this->assertSame(['TAX123-456', 'Çin', 'Li Example', 'Example Bank'], [$cp->voen, $cp->country, $cp->director_name, $cp->bank_name]);
        $this->assertSame("Sample Inks Co., Ltd\nExample road 1, Jinan, China\nsales@example.com", $c->party_block);
        $this->get(route('deals.show', [$deal, 'tab' => 'contracts']))->assertOk()->assertSee('Müqavilə № SMP/01 oxundu')->assertSee('dolduruldu')->assertSee('AI ilə oxu');

        // the same contract on the next order is linked, not made again
        $post(['code' => 'A-2', 'supplier_id' => $seller->id, 'purchase_contract_file' => $this->file('Again.pdf')])->assertSessionHasNoErrors();
        $this->assertSame([1, 2], $this->inTenant($admin, fn () => [Contract::count(), Deal::where('purchase_contract_id', $c->id)->count()]));

        // a file already here is read on demand
        $file = $c->attachments->sole();
        $this->inTenant($admin, fn () => $seller->fresh()->update(['phone' => null]));
        $this->post(route('deals.contract-files.read', [$deal, $file]))->assertRedirect(route('deals.show', [$deal, 'tab' => 'contracts']));
        $this->assertSame('+86 100', $this->inTenant($admin, fn () => $seller->fresh()->phone));
    }

    public function test_a_file_that_does_not_fit_the_order_stays_with_it(): void
    {
        $admin = $this->admin();
        [$buyer, $seller, $project] = $this->order($admin);
        $this->claude($this->answer());   // the seller's contract, uploaded on the buyer's side
        $this->post(route('deals.store', $project), $this->trade(['code' => 'A-1', 'counterparty_id' => $buyer->id, 'sale_contract_file' => $this->file()]))->assertSessionHasNoErrors();
        $deal = $this->inTenant($admin, fn () => Deal::with('attachments')->firstOrFail());
        $this->assertNull($deal->sale_contract_id);
        $this->assertSame('Contract 7.pdf', $deal->attachments->sole()->original_name);
        $this->assertSame(0, $this->inTenant($admin, fn () => Contract::count()));
        $this->get(route('deals.show', $deal))->assertOk()->assertSee('sifarişdə isə «Buyer Example» seçilib');
    }

    /** The sale contract's number, date and CUSTOMER text go to the documents already made; hand-typed text stays. */
    public function test_the_buyers_documents_take_the_contract_as_it_is_written(): void
    {
        $admin = $this->admin();
        [$buyer, $seller, $project] = $this->order($admin);
        $this->post(route('deals.store', $project), $this->trade(['code' => 'A-1', 'counterparty_id' => $buyer->id]))->assertSessionHasNoErrors();
        $deal = $this->inTenant($admin, fn () => Deal::sole());
        [$plain, $typed] = $this->inTenant($admin, function () use ($deal, $buyer) {
            $doc = fn (string $kind, string $block) => \App\Models\SalesDocument::create(['deal_id' => $deal->id, 'project_id' => $deal->project_id, 'kind' => $kind, 'number' => 'P1', 'doc_date' => today(),
                'counterparty_id' => $buyer->id, 'currency' => 'RUB', 'customer_block' => $block, 'lines' => [], 'total' => 0]);

            return [$doc('proforma', "Buyer Example\nÇin"), $doc('commercial', "Buyer Example\nTyped street 5")];
        });
        $this->claude($this->answer(['kind' => 'sale', 'number' => 'BUY-7/E', 'party_block' => "Buyer Example LLC\nReal street 9, bld. 2, Moscow, Russia"], ['name' => 'Buyer Example LLC']));
        $this->put(route('deals.update', $deal), $this->trade(['code' => 'A-1', 'counterparty_id' => $buyer->id, 'sale_contract_file' => $this->file()]))
            ->assertRedirect(route('deals.show', [$deal, 'tab' => 'contracts']));
        [$plain, $typed] = $this->inTenant($admin, fn () => [$plain->fresh(), $typed->fresh()]);
        $this->assertSame(['BUY-7/E', '02.03.2026', "Buyer Example LLC\nReal street 9, bld. 2, Moscow, Russia"], [$plain->contract_number, $plain->contract_date, $plain->customer_block]);
        $this->assertSame(['BUY-7/E', "Buyer Example\nTyped street 5"], [$typed->contract_number, $typed->customer_block]);
    }

    public function test_a_linked_contract_takes_the_file_and_can_be_unlinked(): void
    {
        $admin = $this->admin();
        [$buyer, $seller, $project] = $this->order($admin);
        $c = $this->inTenant($admin, fn () => Contract::create(['number' => 'SMP/01', 'contract_date' => '2026-03-02', 'counterparty_id' => $seller->id, 'kind' => 'purchase',
            'subject' => 'X', 'amount' => 0, 'currency' => 'USD', 'cbar_rate' => 1.7, 'rate_date' => '2026-03-02', 'amount_azn' => 0, 'start_date' => '2026-03-02', 'status' => 'signed', 'project_id' => $project->id]));
        $this->claude($this->answer());
        $this->post(route('deals.store', $project), $this->trade(['code' => 'A-1', 'supplier_id' => $seller->id, 'purchase_contract_id' => $c->id, 'purchase_contract_file' => $this->file()]))->assertSessionHasNoErrors();
        $deal = $this->inTenant($admin, fn () => Deal::sole());
        $file = $this->inTenant($admin, fn () => $c->attachments()->sole());
        $edit = fn (array $over) => $this->put(route('deals.update', $deal), $this->trade($over + ['code' => 'A-1', 'supplier_id' => $seller->id]));
        $edit(['purchase_contract_id' => $c->id, 'remove_files' => [$file->id]])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->inTenant($admin, fn () => $c->attachments()->count()));
        Storage::disk('local')->assertMissing($file->path);
        $edit(['purchase_contract_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->inTenant($admin, fn () => $deal->fresh()->purchase_contract_id));
    }
}
