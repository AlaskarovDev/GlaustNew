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
}
