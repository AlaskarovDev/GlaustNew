<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Deal;
use App\Models\DealWorkflow;
use App\Models\Project;
use App\Models\Reminder;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowItem;
use App\Models\WorkflowStage;
use App\Support\Tenancy\CompanyGroup;
use App\Support\Workflow\WorkflowRules;
use App\Support\Workflow\WorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** Layihə idarəetməsi: the Trades' board, moved by the system facts and by people. */
class WorkflowTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    private function card(User $admin, int $dealId): DealWorkflow
    {
        WorkflowRules::forget();

        return $this->inTenant($admin, fn () => DealWorkflow::with('stage')->where('deal_id', $dealId)->firstOrFail());
    }

    public function test_the_system_places_a_trade_at_the_first_step_not_done_and_moves_it_on(): void
    {
        [$admin, $inv] = $this->calculated();

        // contracts, the seller invoice, logistics and commission are there; the conversion is not
        $this->get(route('workflow.index'))->assertOk()->assertSee('TD-1')->assertSee('Qiymət və sənədlər')->assertSee(__('Konvertasiya kursunu tətbiq et'));
        $card = $this->card($admin, $inv->deal_id);
        $this->assertSame('pricing', $card->stage->key);
        $this->assertTrue($this->inTenant($admin, fn () => WorkflowItem::where('deal_id', $inv->deal_id)->where('rule', 'logistics')->first())->isDone());

        // the conversion makes the buyer's documents; no approval flow: on to the buyer's payment
        $this->applyRub($inv)->assertSessionHasNoErrors();
        WorkflowRules::forget();
        $this->post(route('workflow.sync'))->assertRedirect();
        $card = $this->card($admin, $inv->deal_id);
        $this->assertSame('payments', $card->stage->key);
        $this->assertNotNull($card->stage_due_at);
        $this->assertTrue($this->inTenant($admin, fn () => WorkflowEvent::where('deal_id', $inv->deal_id)->where('type', 'auto')->exists()));
    }

    public function test_a_step_with_required_work_open_cannot_be_passed_by_dragging(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->get(route('workflow.index'))->assertOk();
        $c = $admin->company_id;

        $r = $this->postJson(route('workflow.move', [$c, $inv->deal_id]), ['stage' => 'payments'])->assertOk()->assertJson(['ok' => false]);
        $this->assertStringContainsString('«Qiymət və sənədlər» addımında tamamlanmamış işlər var', $r->json('message'));
        $this->assertStringContainsString(__('Konvertasiya kursunu tətbiq et'), $r->json('message'));
        $this->assertSame('pricing', $this->card($admin, $inv->deal_id)->stage->key);

        // back is always allowed; the system then leaves it there
        $this->postJson(route('workflow.move', [$c, $inv->deal_id]), ['stage' => 'start'])->assertJson(['ok' => true]);
        $card = $this->card($admin, $inv->deal_id);
        $this->assertSame('start', $card->stage->key);
        $this->assertTrue($card->manual_stage);
        $this->post(route('workflow.sync'));
        $this->assertSame('start', $this->card($admin, $inv->deal_id)->stage->key);

        // an admin may force it on
        $this->post(route('workflow.stage', [$c, $inv->deal_id]), ['stage_id' => $this->inTenant($admin, fn () => WorkflowStage::where('key', 'payments')->value('id')), 'force' => 1])->assertRedirect();
        $this->assertSame('payments', $this->card($admin, $inv->deal_id)->stage->key);
    }

    public function test_hand_over_next_doer_comments_and_items_notify_and_are_timed(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->get(route('workflow.index'))->assertOk();
        $c = $admin->company_id;
        $logist = $this->makeUser($admin->company, 'manager', 'm@test.az');

        $this->post(route('workflow.handoff', [$c, $inv->deal_id]), ['user_id' => $logist->id, 'note' => 'Logistika xərcini yoxla'])->assertRedirect();
        $this->assertSame($logist->id, $this->card($admin, $inv->deal_id)->assignee_id);
        $this->assertTrue($this->inTenant($admin, fn () => Reminder::where('user_id', $logist->id)->where('source', 'workflow_handoff')->exists()));

        $this->post(route('workflow.next', [$c, $inv->deal_id]), ['user_id' => $admin->id])->assertRedirect();
        $this->assertSame($admin->id, $this->card($admin, $inv->deal_id)->next_assignee_id);

        $this->post(route('workflow.comment', [$c, $inv->deal_id]), ['body' => 'Kurs sabah', 'mentions' => [$logist->id]])->assertRedirect();
        $this->assertSame(1, $this->inTenant($admin, fn () => Reminder::where('user_id', $logist->id)->where('source', 'workflow_comment')->count()));

        $stage = $this->card($admin, $inv->deal_id)->stage_id;
        $this->post(route('workflow.items.store', [$c, $inv->deal_id]), ['title' => 'Alıcıya zəng et', 'stage_id' => $stage, 'required' => 1, 'assignee_id' => $logist->id, 'due_date' => today()->toDateString()])->assertRedirect();
        $item = $this->inTenant($admin, fn () => WorkflowItem::where('title', 'Alıcıya zəng et')->firstOrFail());
        $this->post(route('workflow.items.toggle', [$c, $inv->deal_id, $item->id]))->assertRedirect();
        $this->assertNotNull($item->fresh()->done_at);

        // the card opens in the drawer with all of it
        $this->get(route('workflow.card', [$c, $inv->deal_id]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('Kurs sabah')->assertSee('Alıcıya zəng et')->assertSee(__('Kimdə nə qədər qaldı'))->assertSee($logist->name);
        $this->get(route('workflow.card', [$c, $inv->deal_id]))->assertRedirect(route('workflow.index', ['open' => $c.'-'.$inv->deal_id]));
        foreach (['calendar', 'list', 'stats'] as $v) {
            $this->get(route('workflow.index', ['view' => $v]))->assertOk();
        }
    }

    public function test_a_late_step_reminds_whoever_has_it_and_shows_in_the_calendar_feed(): void
    {
        [$admin, $inv] = $this->calculated();
        $this->get(route('workflow.index'))->assertOk();
        $this->inTenant($admin, fn () => DealWorkflow::where('deal_id', $inv->deal_id)->update(['assignee_id' => $admin->id, 'stage_due_at' => now()->subDays(2)]));

        $n = $this->inTenant($admin, fn () => app(WorkflowService::class)->dueReminders());
        $this->assertSame(1, $n);
        $this->assertSame(0, $this->inTenant($admin, fn () => app(WorkflowService::class)->dueReminders()));   // once a day
        $this->get(route('workflow.index', ['late' => 1]))->assertOk()->assertSee('TD-1')->assertSee(__(':s gecikir', ['s' => __(':d gün', ['d' => 2])]));

        $this->post(route('workflow.calendar-token'))->assertRedirect();
        $token = $admin->fresh()->calendar_token;
        auth()->logout();
        $this->get(route('workflow.feed', $token))->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertSee('BEGIN:VEVENT')->assertSee('TD-1 · Qiymət və sənədlər');
        $this->get('/calendar/'.str_repeat('a', 48).'.ics')->assertNotFound();
    }

    public function test_all_companies_on_one_board_and_a_card_moved_in_its_own_company(): void
    {
        [$admin, $inv] = $this->calculated();
        $other = $this->makeCompany('İkinci MMC', 'two@test.az');
        CompanyGroup::link($admin->company, $other->company);
        $second = $this->inTenant($other, function () {
            $p = Project::create(['code' => 'P2', 'name' => 'P2', 'status' => 'active', 'priority' => 'medium', 'currency' => 'EUR']);

            return Deal::create(['project_id' => $p->id, 'code' => 'TD-77', 'title' => 'Second', 'deal_date' => today(), 'currency' => 'EUR', 'status' => 'draft']);
        });
        $admin = $admin->fresh();

        // all companies by default; one company when chosen, and «always this one» remembered for the user
        $this->get(route('workflow.index'))->assertOk()->assertSee('TD-1')->assertSee('TD-77')->assertSee('İkinci MMC')->assertSee(__('Sizin seçiminiz'));
        $this->get(route('workflow.index', ['scope' => $admin->company_id]))->assertOk()->assertSee('TD-1')->assertDontSee('TD-77')->assertSee(__('Mənim üçün həmişə bu şirkətdən göstər'));
        $this->post(route('workflow.board-company'), ['company' => $other->company_id])->assertRedirect();
        $this->assertSame($other->company_id, (int) $admin->fresh()->board_company_id);
        $this->get(route('workflow.index'))->assertOk()->assertSee('TD-77')->assertDontSee('TD-1')->assertSee(__('Sizin seçiminiz'));
        $this->post(route('workflow.board-company'), ['company' => 'all'])->assertRedirect();
        $this->assertNull($admin->fresh()->board_company_id);
        $stranger0 = $this->makeCompany('Üçüncü MMC', 'three@test.az');
        $this->post(route('workflow.board-company'), ['company' => $stranger0->company_id])->assertSessionHas('error');

        $this->postJson(route('workflow.move', [$other->company_id, $second->id]), ['stage' => 'pricing'])->assertJson(['ok' => false]);   // contracts not chosen
        $this->postJson(route('workflow.move', [$other->company_id, $second->id]), ['stage' => 'pricing', 'force' => true])->assertJson(['ok' => true]);
        $this->assertSame('pricing', $this->inTenant($other, fn () => DealWorkflow::with('stage')->where('deal_id', $second->id)->first()->stage->key));
        $this->assertSame($admin->company_id, $admin->fresh()->company_id);   // the user stays where they were

        // a company that is not the user's
        $stranger = $this->makeCompany('Yad MMC', 'x@test.az');
        $this->postJson(route('workflow.move', [$stranger->company_id, 1]), ['stage' => 'done'])->assertNotFound();
    }

    public function test_the_board_speaks_the_users_language(): void
    {
        [$admin, $inv] = $this->calculated();
        $admin->forceFill(['locale' => 'ru'])->save();
        $this->get(route('workflow.index'))->assertOk()->assertSee('Цена и документы')->assertSee('Применить курс конвертации')
            ->assertDontSee('Qiymət və sənədlər')->assertDontSee('Yalnız məndə olanlar');
        foreach (['calendar', 'stats'] as $v) {
            $this->get(route('workflow.index', ['view' => $v]))->assertOk()->assertDontSee('Kimdə nə qədər iş var');
        }
        $this->get(route('workflow.card', [$admin->company_id, $inv->deal_id]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('Комментарии и история')->assertDontSee('Şərhlər və tarixçə');
    }

    public function test_the_steps_are_edited_in_the_settings(): void
    {
        [$admin] = $this->calculated();
        $this->get(route('workflow.settings'))->assertOk()->assertSee('Başlanğıc')->assertSee('Ödənişlər');
        $stages = $this->inTenant($admin, fn () => WorkflowStage::orderBy('position')->get());
        $rows = $stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'color' => $s->color, 'sla_days' => $s->sla_days, 'rule' => $s->rule,
            'checklist' => collect($s->checklist)->map(fn ($i) => ($i['required'] ? '* ' : '').$i['title'])->implode("\n")])->all();
        $rows[0]['sla_days'] = 7;
        $rows[0]['checklist'] .= "\n* Satıcıdan orijinalı al";
        array_splice($rows, 2, 0, [['name' => 'Gömrük', 'color' => 'amber', 'sla_days' => 2, 'checklist' => '* Bəyannamə']]);

        $this->put(route('workflow.settings.update'), ['stages' => $rows, 'final' => count($rows) - 1])->assertSessionHasNoErrors();
        $after = $this->inTenant($admin, fn () => WorkflowStage::orderBy('position')->get());
        $this->assertSame('Gömrük', $after[2]->name);
        $this->assertSame(7, $after[0]->sla_days);
        $this->assertSame('seller_invoice', collect($after[0]->checklist)->firstWhere('title', 'Satıcının proformasını import et')['rule']);
        $this->assertTrue(collect($after[0]->checklist)->firstWhere('title', 'Satıcıdan orijinalı al')['required']);

        // a stage with cards on it stays
        $this->get(route('workflow.index'))->assertOk();
        $busy = $this->inTenant($admin, fn () => DealWorkflow::first()->stage_id);
        $without = array_values(array_filter($this->inTenant($admin, fn () => WorkflowStage::orderBy('position')->get())->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'color' => $s->color])->all(), fn ($r) => $r['id'] !== $busy));
        $this->put(route('workflow.settings.update'), ['stages' => $without, 'final' => count($without) - 1])->assertSessionHasErrors('stages');
    }
}
