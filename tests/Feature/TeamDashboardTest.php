<?php

namespace Tests\Feature;

use App\Models\Counterparty;
use App\Models\Deal;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_dashboard_shows_who_did_what_on_which_project(): void
    {
        $admin = $this->makeCompany();
        $emp = $this->makeUser($admin->company, 'manager', 'nigar@test.az');
        $emp->update(['name' => 'Nigar Əliyeva']);
        $other = $this->makeUser($admin->company, 'employee', 'ishci@test.az');

        // what the member does, signed in as the member (the audit log takes the signed-in user)
        $this->actingAs($emp);
        $this->inTenant($admin, function () use ($emp) {
            $project = Project::create(['code' => 'PRJ-T', 'name' => 'Boya layihəsi', 'status' => 'active', 'priority' => 'medium', 'currency' => 'EUR']);
            Counterparty::create(['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Alıcı MMC', 'country' => 'Azərbaycan']);
            Task::create(['project_id' => $project->id, 'title' => 'Proformanı yoxla', 'status' => 'done', 'assignee_id' => $emp->id, 'due_date' => today()->addDay()]);
            Task::create(['project_id' => $project->id, 'title' => 'Gecikmiş iş', 'status' => 'todo', 'assignee_id' => $emp->id, 'due_date' => today()->subDays(2)]);
            Deal::create(['project_id' => $project->id, 'code' => 'BAP/01', 'title' => 'Birinci sifariş', 'deal_date' => today(), 'currency' => 'EUR', 'status' => 'draft']);
        });

        $this->actingAs($admin);
        $page = $this->get(route('team.index'))->assertOk();
        $page->assertSee('Komanda göstəriciləri')->assertSee('Nigar Əliyeva')->assertSee('Boya layihəsi')->assertSee('Son 7 gün')
            ->assertSee('Ən fəal saatlar')->assertSee('Alıcı MMC')->assertSee('aria-current="true"', false);
        // index = actions + 5 × task + 10 × order: the member leads the board
        $members = $page->viewData('r')['members'];
        $this->assertSame($emp->id, $members[0]['id']);
        $this->assertSame(1, $members[0]['tasks_done']);
        $this->assertSame(1, $members[0]['tasks_overdue']);
        $this->assertSame(1, $members[0]['orders']);
        $this->assertGreaterThanOrEqual(5, $members[0]['actions']);
        $this->assertSame('Boya layihəsi', $members[0]['projects'][0]['project']->name);

        // one member, the last 2 days
        $one = $this->get(route('team.index', ['user' => $emp->id, 'days' => 2]))->assertOk();
        $one->assertSee('Tamamlanan tapşırıqlar')->assertSee('Proformanı yoxla')->assertSee('Birinci sifariş')->assertSee('fəallıq indeksi');
        $this->assertCount(2, $one->viewData('r')['days']);

        // dates chosen by hand; a period with nothing in it
        $this->get(route('team.index', ['from' => today()->subMonths(2)->toDateString(), 'to' => today()->subMonth()->toDateString()]))
            ->assertOk()->assertSee('Bu dövrdə əməliyyat yoxdur');
        // a user of another company is ignored
        $stranger = $this->makeCompany('Başqa MMC', 'b@test.az');
        $this->get(route('team.index', ['user' => $stranger->id]))->assertOk()->assertSee('Bütün komanda')->assertDontSee('Admin Başqa MMC');

        // without reports.view: no page, no menu item
        $this->actingAs($other)->get(route('team.index'))->assertForbidden();
    }

    public function test_one_company_or_all_companies_together(): void
    {
        $a = $this->makeCompany('Birinci MMC', 'a@test.az');
        $b = $this->makeCompany('İkinci MMC', 'b@test.az');
        // the admin of the first company works in the second one too
        $a->setAccessIn($b->company_id, \App\Models\Role::withoutGlobalScopes()->where('company_id', $b->company_id)->where('key', 'admin')->value('id'));

        $this->actingAs($a);
        $this->inTenant($a, fn () => Project::create(['code' => 'P-A', 'name' => 'Birincinin layihəsi', 'status' => 'active', 'priority' => 'medium', 'currency' => 'EUR']));
        $this->actingAs($b);
        $this->inTenant($b, fn () => Project::create(['code' => 'P-B', 'name' => 'İkincinin layihəsi', 'status' => 'active', 'priority' => 'medium', 'currency' => 'EUR']));

        $this->actingAs($a);
        // the company the user is in: only its work
        $this->get(route('team.index'))->assertOk()->assertSee('Bütün şirkətlər')->assertSee('Birincinin layihəsi')->assertDontSee('İkincinin layihəsi');
        // the other company alone: its work, without links into it
        $other = $this->get(route('team.index', ['company' => $b->company_id]))->assertOk()->assertSee('İkincinin layihəsi')->assertDontSee('Birincinin layihəsi');
        $this->assertSame(['Admin İkinci MMC'], array_map(fn ($m) => $m['user']->name, array_filter($other->viewData('r')['members'], fn ($m) => $m['actions'] > 0)));
        // all companies: both, every member once, the actions added up
        $all = $this->get(route('team.index', ['company' => 'all']))->assertOk()->assertSee('Birincinin layihəsi')->assertSee('İkincinin layihəsi')->assertSee('Kim nə ilə məşğul olub');
        $r = $all->viewData('r');
        $this->assertCount(2, $r['projects']);
        $ids = array_map(fn ($m) => $m['id'], $r['members']);
        $this->assertSame(count($ids), count(array_unique($ids)));
        $this->assertSame(array_sum(array_map(fn ($m) => $m['actions'], $r['members'])), $r['team']['actions']);
        $theirs = collect($r['projects'])->firstWhere('company.id', $b->company_id)['project'];
        $this->assertStringNotContainsString(route('projects.show', $theirs), $all->getContent());
        // a company the user is not in is ignored
        $c = $this->makeCompany('Üçüncü MMC', 'c@test.az');
        $this->get(route('team.index', ['company' => $c->company_id]))->assertOk()->assertSee('Birincinin layihəsi');
    }
}
