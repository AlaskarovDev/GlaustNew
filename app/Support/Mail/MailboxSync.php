<?php

namespace App\Support\Mail;

use App\Jobs\AnalyzeMail;
use App\Models\MailAccount;
use App\Models\MailMessage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Brings a user's new letters in: the folder is opened read-only, only UIDs past the last one seen are read, a letter is
 * stored once (account + UID) and handed to Claude on the queue. The first run takes only the latest few letters and
 * pops none of them up.
 */
class MailboxSync
{
    public const FIRST = 15;          // letters taken when a mailbox is connected

    public const BATCH = 25;          // letters per run at most (the rest next run)

    public const MAX_SIZE = 25 << 20; // bigger letters: header only

    public const MAX_FILES = 20 << 20; // attachments kept per letter

    /** Tests: a callable (MailAccount) => MailServer. */
    public static $server = null;

    public static function open(MailAccount $a): MailServer
    {
        if (self::$server) {
            return (self::$server)($a);
        }
        $c = ImapClient::connect($a->host, (int) $a->port, $a->encryption);
        $c->login($a->username, (string) $a->password);

        return $c;
    }

    /** Tries the settings before they are saved: connects, logs in, opens the folder. */
    public static function check(MailAccount $a): array
    {
        $s = self::open($a);
        try {
            return $s->select($a->folder ?: 'INBOX');
        } finally {
            $s->logout();
        }
    }

    /** @return int letters stored */
    public function run(MailAccount $a, int $limit = self::BATCH): int
    {
        $stored = 0;
        try {
            $s = self::open($a);
            try {
                $box = $s->select($a->folder ?: 'INBOX');
                $first = ! $a->last_uid || ($a->uid_validity && $box['uidvalidity'] && (int) $a->uid_validity !== (int) $box['uidvalidity']);
                $sizes = $first ? $s->sizesOfLast(self::FIRST, $box['exists']) : $s->sizesFrom((int) $a->last_uid + 1);
                $sizes = array_filter($sizes, fn ($size, $uid) => $first || $uid > $a->last_uid, ARRAY_FILTER_USE_BOTH);
                $a->uid_validity = $box['uidvalidity'];
                if ($first) {
                    $a->last_uid = 0;
                }
                foreach (array_slice($sizes, 0, $first ? self::FIRST : $limit, true) as $uid => $size) {
                    if (! MailMessage::where('account_id', $a->id)->where('uid', $uid)->exists()) {
                        $raw = $s->fetch($uid, $size > self::MAX_SIZE);
                        if ($raw !== null) {
                            $this->store($a, $uid, $raw, $size > self::MAX_SIZE, $first);
                            $stored++;
                        }
                    }
                    $a->last_uid = max((int) $a->last_uid, $uid);
                    $a->save();
                }
                if ($first && ! $sizes && $box['uidnext']) {
                    $a->last_uid = $box['uidnext'] - 1;   // an empty folder: start from here
                }
            } finally {
                $s->logout();
            }
            $a->forceFill(['last_sync_at' => now(), 'last_error' => null, 'failures' => 0])->save();
        } catch (MailError $e) {
            $a->forceFill(['last_sync_at' => now(), 'last_error' => mb_substr($e->getMessage(), 0, 1000), 'failures' => $a->failures + 1])->save();
            if ($stored === 0) {
                throw $e;
            }
        }

        return $stored;
    }

    /** Due for a run: a failing mailbox is tried less often (every 30 minutes after 5 failures). */
    public static function due(MailAccount $a): bool
    {
        return $a->active && ($a->failures < 5 || ! $a->last_sync_at || $a->last_sync_at->lt(now()->subMinutes(30)));
    }

    private function store(MailAccount $a, int $uid, string $raw, bool $truncated, bool $quiet): MailMessage
    {
        $m = MimeMessage::parse($raw);
        $body = $m->text;
        if (mb_strlen($body) > 200000) {
            $body = mb_substr($body, 0, 200000);
            $truncated = true;
        }
        $msg = MailMessage::create([
            'account_id' => $a->id, 'user_id' => $a->user_id, 'uid' => $uid,
            'message_id' => mb_substr($m->messageId, 0, 250) ?: null,
            'from_email' => $m->fromEmail ?: null, 'from_name' => $m->fromName ?: null,
            'to' => implode(', ', array_column($m->to, 'email')) ?: null, 'cc' => implode(', ', array_column($m->cc, 'email')) ?: null,
            'subject' => mb_substr($m->subject, 0, 500) ?: null,
            'sent_at' => $m->date ?? now(), 'body' => $body, 'truncated' => $truncated,
            'status' => 'pending', 'notified_at' => $quiet ? now() : null, 'read_at' => $quiet ? now() : null,
        ]);

        $files = [];
        $total = 0;
        foreach ($m->attachments as $i => $f) {
            $size = strlen($f['content']);
            $entry = ['name' => mb_substr($f['name'], 0, 190), 'mime' => $f['mime'], 'size' => $size, 'path' => null];
            if ($total + $size <= self::MAX_FILES) {
                $safe = Str::limit(preg_replace('/[^\w.\-]+/u', '_', $f['name']), 120, '');
                $path = 'mail/'.$a->company_id.'/'.$a->id.'/'.$msg->id.'/'.$i.'-'.$safe;
                Storage::disk('local')->put($path, $f['content']);
                $entry['path'] = $path;
                $total += $size;
            }
            $files[] = $entry;
        }
        $msg->forceFill(['attachments' => $files ?: null])->save();
        AnalyzeMail::dispatch($msg->id, $a->company_id);

        return $msg;
    }

    /** Removes a mailbox with its letters and their files. */
    public static function disconnect(MailAccount $a): void
    {
        Storage::disk('local')->deleteDirectory('mail/'.$a->company_id.'/'.$a->id);
        MailMessage::where('account_id', $a->id)->delete();
        $a->delete();
    }

    /** IMAP settings guessed from the address: the well-known providers, else the domain's own server. */
    public static function guess(string $email): array
    {
        $domain = mb_strtolower(Str::after($email, '@'));
        $known = [
            'imap.gmail.com' => ['gmail.com', 'googlemail.com'],
            'outlook.office365.com' => ['outlook.com', 'hotmail.com', 'live.com', 'msn.com'],
            'imap.mail.yahoo.com' => ['yahoo.com'],
            'imap.yandex.com' => ['yandex.ru', 'yandex.com', 'ya.ru', 'yandex.az'],
            'imap.mail.ru' => ['mail.ru', 'bk.ru', 'list.ru', 'inbox.ru', 'internet.ru'],
            'imap.mail.me.com' => ['icloud.com', 'me.com'],
            'imap.zoho.com' => ['zoho.com'],
        ];
        foreach ($known as $host => $domains) {
            if (in_array($domain, $domains, true)) {
                return [$host];
            }
        }

        return ['mail.'.$domain, 'imap.'.$domain];
    }
}
