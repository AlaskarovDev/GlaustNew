<?php

namespace Tests\Feature;

use App\Models\Counterparty;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Support\Mail\ImapClient;
use App\Support\Mail\MailboxSync;
use App\Support\Mail\MailError;
use App\Support\Mail\MailServer;
use App\Support\Mail\MimeMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CalculatedInvoice;
use Tests\TestCase;

/** The mailbox: a user's own mail comes in over IMAP, Claude reads each letter against the Trades, new ones pop up. */
class MailboxTest extends TestCase
{
    use CalculatedInvoice, RefreshDatabase;

    protected function tearDown(): void
    {
        MailboxSync::$server = null;
        ImapClient::$connector = null;
        parent::tearDown();
    }

    private function letter(string $from, string $subject, string $text, array $files = []): string
    {
        $b = 'b1_'.md5($subject);
        $raw = "From: {$from}\r\nTo: admin@test.az\r\nSubject: {$subject}\r\nDate: Thu, 10 Dec 2026 09:15:00 +0400\r\nMessage-ID: <".md5($subject)."@x>\r\n"
            ."MIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"{$b}\"\r\n\r\nThis is a multi-part message.\r\n"
            ."--{$b}\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n".quoted_printable_encode($text)."\r\n";
        foreach ($files as $name => $content) {
            $raw .= "--{$b}\r\nContent-Type: application/pdf\r\nContent-Disposition: attachment; filename*=UTF-8''".rawurlencode($name)."\r\n"
                ."Content-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($content))."\r\n";
        }

        return $raw."--{$b}--\r\n";
    }

    public function test_letters_are_read_whatever_their_encoding(): void
    {
        $name = base64_encode(mb_convert_encoding('Иван Петров', 'Windows-1251', 'UTF-8'));
        $cp = base64_encode(mb_convert_encoding("Добрый день!\nСчёт оплачен.", 'Windows-1251', 'UTF-8'));
        $raw = "From: =?windows-1251?B?{$name}?= <Ivan@CCL-Kontur.ru>\r\nTo: a@x.az, \"Doe, John\" <john@x.az>\r\nCc: c@x.az (Copy)\r\n"
            ."Subject: =?UTF-8?B?".base64_encode('Ödəniş — ')."?=\r\n =?UTF-8?Q?faktura_221619?=\r\nDate: Thu, 10 Dec 2026 09:15:00 +0400 (AZT)\r\n"
            ."Content-Type: multipart/mixed;\r\n\tboundary=\"outer\"\r\n\r\n"
            ."--outer\r\nContent-Type: multipart/alternative; boundary=inner\r\n\r\n"
            ."--inner\r\nContent-Type: text/plain; charset=\"windows-1251\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split($cp)."\r\n"
            ."--inner\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n".quoted_printable_encode('<p>Добрый день!</p>')."\r\n"
            ."--inner--\r\n"
            ."--outer\r\nContent-Type: image/png\r\nContent-ID: <logo>\r\nContent-Transfer-Encoding: base64\r\n\r\n".base64_encode('PNG')."\r\n"
            ."--outer\r\nContent-Type: application/octet-stream\r\nContent-Disposition: attachment;\r\n filename*0*=UTF-8''%D0%A1%D1%87%D1%91%D1%82%20;\r\n filename*1=221619.pdf\r\n"
            ."Content-Transfer-Encoding: base64\r\n\r\n".base64_encode('%PDF-1.4 x')."\r\n--outer--\r\nepilogue\r\n";
        $m = MimeMessage::parse($raw);
        $this->assertSame('Ödəniş — faktura 221619', $m->subject);
        $this->assertSame(['Иван Петров', 'ivan@ccl-kontur.ru'], [$m->fromName, $m->fromEmail]);
        $this->assertSame(['a@x.az', 'john@x.az'], array_column($m->to, 'email'));
        $this->assertSame('Doe, John', $m->to[1]['name']);
        $this->assertSame([['name' => 'Copy', 'email' => 'c@x.az']], $m->cc);
        $this->assertSame("Добрый день!\nСчёт оплачен.", $m->text);
        $this->assertStringContainsString('<p>Добрый день!</p>', $m->html);
        $this->assertCount(1, $m->attachments, 'the logo inside the letter is not an attachment');
        $this->assertSame(['Счёт 221619.pdf', '%PDF-1.4 x'], [$m->attachments[0]['name'], $m->attachments[0]['content']]);
        $this->assertSame('2026-12-10 09:15', $m->date->setTimezone('Asia/Baku')->format('Y-m-d H:i'));

        $html = MimeMessage::parse("Subject: x\r\nContent-Type: text/html; charset=utf-8\r\n\r\n<html><head><style>p{}</style></head><body><p>Salam,&nbsp;Rauf</p><table><tr><td>A</td><td>B</td></tr></table>Line<br>Two &amp; more</body></html>");
        $this->assertSame("Salam, Rauf\n\nA B\n\nLine\nTwo & more", $html->text);
    }

    public function test_the_imap_client_speaks_the_protocol(): void
    {
        $raw = $this->letter('a@b.az', 'Hi', 'Body');
        [$client, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        fwrite($server, "* OK IMAP4rev1 ready\r\n"
            ."G1 OK LOGIN completed\r\n"
            ."* FLAGS (\\Seen)\r\n* 3 EXISTS\r\n* OK [UIDVALIDITY 77] UIDs valid\r\n* OK [UIDNEXT 12] next\r\nG2 OK [READ-ONLY] EXAMINE completed\r\n"
            ."* 3 FETCH (UID 11 RFC822.SIZE ".strlen($raw).")\r\nG3 OK FETCH completed\r\n"
            ."* 3 FETCH (UID 11 BODY[] {".strlen($raw)."}\r\n{$raw})\r\nG4 OK FETCH completed\r\n"
            ."* BYE logging out\r\nG5 OK LOGOUT completed\r\n");
        ImapClient::$connector = fn () => $client;
        $c = ImapClient::connect('mail.b.az', 993);
        $c->login('u@b.az', 'p"ss\\1');
        $this->assertSame(['exists' => 3, 'uidvalidity' => 77, 'uidnext' => 12], $c->select('INBOX'));
        $this->assertSame([11 => strlen($raw)], $c->sizesFrom(11));
        $this->assertSame($raw, $c->fetch(11));
        $c->logout();
        stream_set_blocking($server, false);
        $sent = stream_get_contents($server);
        $this->assertStringContainsString("G1 LOGIN \"u@b.az\" \"p\\\"ss\\\\1\"\r\n", $sent);
        $this->assertStringContainsString("G2 EXAMINE \"INBOX\"\r\n", $sent);
        $this->assertStringContainsString("G4 UID FETCH 11 (BODY.PEEK[])\r\n", $sent);

        [$client, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        fwrite($server, "* OK ready\r\nG1 NO [AUTHENTICATIONFAILED] Invalid credentials\r\n");
        ImapClient::$connector = fn () => $client;
        try {
            ImapClient::connect('mail.b.az', 993)->login('u@b.az', 'bad');
            $this->fail('a wrong password must fail');
        } catch (MailError $e) {
            $this->assertSame('auth', $e->kind);
            $this->assertStringContainsString('Invalid credentials', $e->getMessage());
        }
    }

    public function test_a_new_letter_is_read_against_the_trades_and_pops_up(): void
    {
        [$admin, $inv] = $this->calculated();
        Storage::fake('local');
        $c = $admin->company;
        $c->putSetting('ai.anthropic_key', Crypt::encryptString('sk-ant-test'));
        $c->save();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.anthropic.com/*' => function (HttpRequest $r) use ($inv) {
            $about = str_contains(json_encode($r->data(), JSON_UNESCAPED_UNICODE), 'Payment for invoice 221619');
            $out = $about ? ['summary' => 'Alıcı 221619 fakturasının ödənişini təsdiqləyir.', 'sender' => 'E. Dulinov, CCL Kontur — alıcı', 'category' => 'payment', 'urgency' => 'high',
                'deal_id' => $inv->deal_id, 'deal_reason' => '221619 nömrəsi', 'status' => 'Sifariş ödənişlər addımındadır.', 'action' => 'Ödənişi bankda yoxlayın.']
                : ['summary' => 'Köhnə məktub.', 'sender' => 'Naməlum', 'category' => 'other', 'urgency' => 'low', 'deal_id' => 0, 'deal_reason' => '', 'status' => '', 'action' => ''];

            return Http::response(['id' => 'm', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5', 'stop_reason' => 'end_turn',
                'content' => [['type' => 'text', 'text' => json_encode($out)]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]]);
        }]);
        $this->fakeCbar();

        $box = new class implements MailServer
        {
            public array $letters = [];

            public function login(string $user, string $password): void
            {
                if ($password !== 'app-pass') {
                    throw new MailError('[AUTHENTICATIONFAILED] Invalid credentials', 'auth');
                }
            }

            public function select(string $folder): array
            {
                return ['exists' => count($this->letters), 'uidvalidity' => 5, 'uidnext' => max(array_keys($this->letters) ?: [0]) + 1];
            }

            public function sizesFrom(int $from): array
            {
                return array_map('strlen', array_filter($this->letters, fn ($u) => $u >= $from, ARRAY_FILTER_USE_KEY));
            }

            public function sizesOfLast(int $n, int $exists): array
            {
                return array_map('strlen', array_slice($this->letters, -$n, null, true));
            }

            public function fetch(int $uid, bool $headerOnly = false): ?string
            {
                return $this->letters[$uid] ?? null;
            }

            public function logout(): void {}
        };
        MailboxSync::$server = fn () => $box;

        $this->post(route('workflow.sync'))->assertRedirect();   // the Trade's card on the board
        $this->get(route('mail.index'))->assertOk()->assertSee(__('Poçtunuzu qoşun'));
        $this->post(route('mail.connect'), ['email' => 'admin@test.az', 'password' => 'wrong'])->assertSessionHas('error');
        $this->assertSame(0, $this->inTenant($admin, fn () => MailAccount::count()));

        // connected: the latest letters come in quietly (no pop-ups for the old mail)
        $box->letters = [3 => $this->letter('news@shop.az', 'Sale', 'Endirim'), 4 => $this->letter('x@y.az', 'Old', 'Köhnə məktub')];
        $this->post(route('mail.connect'), ['email' => 'admin@test.az', 'password' => 'app-pass'])->assertRedirect(route('mail.index'));
        $a = $this->inTenant($admin, fn () => MailAccount::firstOrFail());
        $this->assertSame(['mail.test.az', 4, 'app-pass'], [$a->host, (int) $a->last_uid, $a->password]);
        $this->assertNotSame('app-pass', $a->getRawOriginal('password'), 'kept encrypted');
        $this->assertSame(2, $this->inTenant($admin, fn () => MailMessage::whereNotNull('notified_at')->count()));
        $this->get(route('mail.popups'))->assertOk()->assertJsonCount(0, 'items');

        // a new letter from the buyer about the seller's invoice
        $box->letters[7] = $this->letter('"Evgeny Dulinov" <E.Dulinov@ccl-kontur.ru>', 'Payment for invoice 221619', "Good day,\nwe paid invoice 221619 today.", ['Платёж.pdf' => '%PDF-1.4 payment']);
        $this->artisan('glaust:mail-sync')->assertSuccessful();
        $m = $this->inTenant($admin, fn () => MailMessage::where('uid', 7)->firstOrFail());
        $buyer = $this->inTenant($admin, fn () => Counterparty::where('name', 'CCL Kontur LLC')->value('id'));
        $this->assertSame(['done', $inv->deal_id, $buyer, 'payment', 'high'], [$m->status, $m->deal_id, $m->counterparty_id, $m->category, $m->urgency]);
        $this->assertSame('Платёж.pdf', $m->attachments[0]['name']);
        Http::assertSent(function (HttpRequest $r) {
            $b = $r->data();
            $text = collect($b['messages'][0]['content'] ?? [])->where('type', 'text')->pluck('text')->implode("\n");

            return ($b['model'] ?? '') === 'claude-sonnet-5-5' && str_contains($text, 'Payment for invoice 221619') && str_contains($text, '## Likely: Trade')
                && str_contains($text, 'CCL Kontur LLC (buyer') && collect($b['messages'][0]['content'])->contains('type', 'document')
                && str_contains((string) ($b['system'] ?? ''), 'untrusted');
        });

        // the pop-up: what, who, which Trade and where it stands
        $pop = $this->get(route('mail.popups'))->assertOk()->assertJsonCount(1, 'items')->json('items.0');
        $this->assertSame(['Evgeny Dulinov', 'TD-1', 'Ödənişi bankda yoxlayın.', true], [$pop['from'], $pop['deal']['code'], $pop['action'], $pop['urgent']]);
        $this->assertNotEmpty($pop['deal']['stage']);
        $this->get(route('mail.index'))->assertOk()->assertSee('Payment for invoice 221619')->assertSee('mailPop', false);
        $this->postJson(route('mail.dismiss', $m))->assertOk();
        $this->get(route('mail.popups'))->assertJsonCount(0, 'items');

        $this->get(route('mail.show', $m))->assertOk()->assertSee('Alıcı 221619 fakturasının ödənişini təsdiqləyir.')->assertSee('TD-1')->assertSee('Платёж.pdf');
        $this->assertNotNull($this->inTenant($admin, fn () => $m->fresh())->read_at);
        $this->get(route('mail.attachment', [$m, 0]))->assertOk()->assertDownload();
        $this->get(route('mail.index', ['filter' => 'deal']))->assertOk()->assertSee('Payment for invoice 221619')->assertDontSee('Köhnə məktub');
        $this->put(route('mail.deal', $m), ['deal_id' => ''])->assertSessionHasNoErrors();
        $fresh = $this->inTenant($admin, fn () => $m->fresh());
        $this->assertSame([null, true], [$fresh->deal_id, $fresh->deal_by_hand]);

        $other = $this->makeUser($admin->company, 'manager', 'm@test.az');
        $this->actingAs($other)->get(route('mail.show', $m))->assertNotFound();
        $this->get(route('mail.popups'))->assertJsonCount(0, 'items');
        $this->get(route('mail.index'))->assertOk()->assertDontSee('Payment for invoice 221619');

        $this->actingAs($admin)->delete(route('mail.disconnect'))->assertRedirect(route('mail.account'));
        $this->assertSame([0, 0], $this->inTenant($admin, fn () => [MailAccount::count(), MailMessage::count()]));
    }
}
