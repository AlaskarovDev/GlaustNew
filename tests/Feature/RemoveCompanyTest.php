<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Project;
use App\Support\Packing\PackingAi;
use App\Support\Tenancy\CompanyGroup;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** glaust:platform-owner and glaust:company-remove: one company goes with its data, nothing of the others, and its users stay. */
class RemoveCompanyTest extends TestCase
{
    use DatabaseMigrations;   // VACUUM INTO and PRAGMA foreign_keys do not work inside a test transaction

    public function test_a_company_is_removed_and_the_others_stay(): void
    {
        Storage::fake('local');
        $old = $this->makeCompany('Köhnə MMC', 'old@test.az');
        $super = $this->makeCompany('Yeni MMC', 'super@test.az');
        $super->forceFill(['name' => 'Super Istifadəçi'])->save();
        $clerk = $this->makeUser($old->company, 'employee', 'clerk@test.az');
        CompanyGroup::link($old->company, $super->company);   // the old one is the group's root
        $old->forceFill(['is_super_admin' => true])->save();
        DB::table('company_user')->where('user_id', $old->id)->where('company_id', '!=', $old->company_id)->delete();
        $c = $old->company->fresh();
        $c->putSetting('ai.anthropic_key', Crypt::encryptString('sk-ant-test'));
        $c->save();
        foreach ([$old, $super] as $u) {
            $this->inTenant($u, function () {
                $cp = Counterparty::create(['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Alıcı', 'country' => 'Rusiya']);
                $cp->contacts()->create(['name' => 'Əlaqə']);
                Project::create(['code' => 'P-1', 'name' => 'Layihə', 'status' => 'active', 'priority' => 'medium', 'currency' => 'EUR', 'counterparty_id' => $cp->id]);
            });
        }
        Storage::disk('local')->put('attachments/'.$c->id.'/a.pdf', 'x');
        Storage::disk('local')->put('attachments/'.$super->company_id.'/b.pdf', 'x');

        $args = ['company' => $c->id, 'name' => 'Köhnə MMC'];
        $this->artisan('glaust:company-remove', ['company' => $c->id, 'name' => 'Köhnə'])->assertFailed();
        $this->artisan('glaust:company-remove', $args + ['--force' => true])->expectsOutputToContain('platforma sahibi yoxdur')->assertFailed();

        $this->artisan('glaust:platform-owner', ['name' => 'super'])->assertSuccessful();
        $this->assertFalse($super->fresh()->is_super_admin);
        $this->artisan('glaust:platform-owner', ['name' => 'super', '--force' => true])->assertSuccessful();
        $this->assertTrue($super->fresh()->is_super_admin);

        $this->artisan('glaust:company-remove', $args)->expectsOutputToContain('heç nə silinmədi')->assertSuccessful();
        $this->assertNotNull(Company::find($c->id));
        $this->artisan('glaust:company-remove', $args + ['--force' => true])->expectsOutputToContain('Şirkət silindi')->assertSuccessful();

        $this->assertNull(Company::find($c->id));
        $this->assertSame([1, 1, 1], [DB::table('counterparties')->count(), DB::table('projects')->count(), DB::table('counterparty_contacts')->count()]);
        $this->assertSame([$super->company_id, 'employee'], [$clerk->fresh()->company_id, $clerk->fresh()->role->key]);
        $this->assertNull($old->fresh()->company_id);   // kept: the platform area only
        $left = Company::find($super->company_id);
        $this->assertSame($left->id, (int) $left->group_id);
        $this->assertSame('sk-ant-test', PackingAi::readable($left));
        Storage::disk('local')->assertMissing('attachments/'.$c->id.'/a.pdf');
        Storage::disk('local')->assertExists('attachments/'.$super->company_id.'/b.pdf');
        $this->assertCount(1, Storage::disk('local')->files('backups'));
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        $this->actingAs($super->fresh())->get(route('dashboard'))->assertOk();
        $this->actingAs($old->fresh())->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
    }
}
