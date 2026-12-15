<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\AssistantConversation;
use App\Models\SupportTicket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The AI assistant: answers from the system guide, reads screenshots, passes a missing feature on as a mailed ticket. */
class AssistantTest extends TestCase
{
    use RefreshDatabase;

    private function reply(string $text): array
    {
        return ['id' => 'msg', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn',
            'content' => [['type' => 'text', 'text' => $text]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]];
    }

    public function test_it_answers_reads_a_screenshot_and_opens_a_ticket_when_the_user_agrees(): void
    {
        $admin = $this->makeCompany();
        $this->actingAs($admin);
        $this->post(route('assistant.send'), ['text' => 'Salam'])->assertOk()->assertJson(['ok' => false]);   // no key yet
        $c = $admin->company;
        $c->putSetting('ai.anthropic_key', Crypt::encryptString('sk-ant-test'));
        $c->save();

        Mail::fake();
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push($this->reply("Komissiya faizi **«Komissiya faizi»** kartında dəyişdirilir:\n\n1. Sifarişi açın"))
            ->push($this->reply('Bu funksiya sistemdə yoxdur. Developerə bildirim?'))
            ->push(['id' => 'm3', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => 'tool_use',
                'content' => [['type' => 'text', 'text' => 'Göndərirəm.'], ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'create_ticket',
                    'input' => ['kind' => 'feature', 'subject' => 'Telegram bildirişləri', 'user_request' => 'Telegram-a bildiriş istəyir', 'assistant_answer' => 'Sistemdə yoxdur']]],
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5]])
            ->push($this->reply('Müraciətiniz developerə göndərildi.')),
        ]);

        $r = $this->post(route('assistant.send'), ['text' => 'Komissiya faizini necə dəyişim?', 'page' => '/invoices/5', 'title' => 'Faktura',
            'files' => [UploadedFile::fake()->image('ekran.png', 40, 30)]])->assertOk()->assertJson(['ok' => true]);
        $this->assertStringContainsString('<strong>«Komissiya faizi»</strong>', $r->json('message.html'));
        $conv = $r->json('conversation');
        Http::assertSent(function (HttpRequest $req) {
            $b = $req->data();
            $first = $b['messages'][0]['content'] ?? [];

            return $req->hasHeader('x-api-key', 'sk-ant-test') && $b['model'] === 'claude-opus-5-5'
                && ($first[0]['type'] ?? '') === 'image' && ($first[0]['source']['type'] ?? '') === 'base64'
                && str_contains($b['system'][1]['text'], '/invoices/5') && ($b['tools'][0]['name'] ?? '') === 'create_ticket';
        });

        $this->post(route('assistant.send'), ['text' => 'Telegram-a bildiriş göndərə bilərmi?', 'conversation' => $conv])->assertOk()->assertJson(['ok' => true, 'ticket' => null]);
        $r = $this->post(route('assistant.send'), ['text' => 'Bəli, bildir', 'conversation' => $conv])->assertOk()->assertJson(['ok' => true]);
        $this->assertNotNull($r->json('ticket.id'));
        $t = $this->inTenant($admin, fn () => SupportTicket::firstOrFail());
        $this->assertSame('Telegram bildirişləri', $t->subject);
        $this->assertNotNull($t->emailed_at);
        Mail::assertSent(SystemMail::class, fn ($m) => $m->hasTo('info@cronotech.az') && str_contains($m->mailSubject, 'Telegram bildirişləri'));

        // the conversation comes back without the tool turns; it is the user's own
        $msgs = $this->get(route('assistant.show', $conv))->assertOk()->json('messages');
        $this->assertCount(7, $msgs);
        $this->assertSame([['name' => 'ekran.png', 'kind' => 'image']], $msgs[0]['files']);
        $this->get(route('assistant.conversations'))->assertOk()->assertJsonPath('conversations.0.id', $conv);
        $this->get(route('settings.tickets'))->assertOk()->assertSee('Telegram bildirişləri')->assertSee(__('AI köməkçi'));

        $other = $this->makeUser($admin->company, 'manager', 'm@test.az');
        $this->actingAs($other)->get(route('assistant.show', $conv))->assertNotFound();
        $this->assertSame(1, $this->inTenant($admin, fn () => AssistantConversation::count()));

        // the microphone is allowed on our own pages (voice questions), the widget has the button
        $this->get(route('dashboard'))->assertHeader('Permissions-Policy', 'camera=(), microphone=(self), geolocation=()')->assertSee('toggleVoice()', false);

        // deleting: only the owner; the ticket stays
        $this->actingAs($other)->delete(route('assistant.destroy', $conv))->assertNotFound();
        $this->delete(route('assistant.destroy-all'))->assertOk()->assertJson(['ok' => true]);   // the other user's (none) only
        $this->assertSame(1, $this->inTenant($admin, fn () => AssistantConversation::count()));
        $this->actingAs($admin)->delete(route('assistant.destroy', $conv))->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(0, $this->inTenant($admin, fn () => AssistantConversation::count() + \App\Models\AssistantMessage::count()));
        $this->assertSame(1, $this->inTenant($admin, fn () => SupportTicket::count()));
        $this->get(route('assistant.show', $conv))->assertNotFound();
    }
}
