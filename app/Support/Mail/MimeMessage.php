<?php

namespace App\Support\Mail;

use Carbon\CarbonImmutable;

/**
 * An RFC 822 letter read into what we keep: sender, recipients, subject, date, the text (an HTML letter turned into
 * text) and the attachments. Handles multipart nesting, base64 / quoted-printable, encoded words and RFC 2231 names,
 * and any charset PHP knows (to UTF-8).
 */
class MimeMessage
{
    public string $subject = '';

    public string $fromEmail = '';

    public string $fromName = '';

    /** @var array<int, array{name: string, email: string}> */
    public array $to = [];

    /** @var array<int, array{name: string, email: string}> */
    public array $cc = [];

    public ?CarbonImmutable $date = null;

    public string $messageId = '';

    public string $text = '';

    public string $html = '';

    /** @var array<int, array{name: string, mime: string, content: string}> */
    public array $attachments = [];

    private int $unnamed = 0;

    public static function parse(string $raw): self
    {
        $m = new self;
        $raw = str_replace("\r\n", "\n", $raw);
        [$headers, $body] = self::split($raw);
        $m->subject = self::words(self::first($headers, 'subject'));
        $from = self::addresses(self::first($headers, 'from'))[0] ?? ['name' => '', 'email' => ''];
        $m->fromEmail = $from['email'];
        $m->fromName = $from['name'];
        $m->to = self::addresses(self::first($headers, 'to'));
        $m->cc = self::addresses(self::first($headers, 'cc'));
        $m->messageId = trim(self::first($headers, 'message-id'), " <>\t");
        $date = trim(preg_replace('/\s*\([^)]*\)\s*$/', '', self::first($headers, 'date')));
        if ($date !== '') {
            try {
                $m->date = CarbonImmutable::parse($date)->setTimezone(config('app.timezone'));
            } catch (\Throwable) {
                $m->date = null;
            }
        }
        $m->part($headers, $body, 0);
        if (trim($m->text) === '' && $m->html !== '') {
            $m->text = self::htmlToText($m->html);
        }
        $m->text = trim(preg_replace("/\n{3,}/", "\n\n", $m->text));

        return $m;
    }

    /** Header lines (unfolded, names in lower case) and the body. */
    private static function split(string $raw): array
    {
        $pos = strpos($raw, "\n\n");
        $head = $pos === false ? $raw : substr($raw, 0, $pos);
        $body = $pos === false ? '' : substr($raw, $pos + 2);
        $head = preg_replace('/\n[ \t]+/', ' ', ltrim($head, "\n"));
        $headers = [];
        foreach (explode("\n", $head) as $line) {
            if (preg_match('/^([^:\s]+)\s*:\s*(.*)$/', $line, $h)) {
                $headers[strtolower($h[1])][] = $h[2];
            }
        }

        return [$headers, $body];
    }

    private static function first(array $headers, string $name): string
    {
        return (string) ($headers[$name][0] ?? '');
    }

    private function part(array $headers, string $body, int $depth): void
    {
        [$type, $tp] = self::params(self::first($headers, 'content-type') ?: 'text/plain');
        [$disp, $dp] = self::params(self::first($headers, 'content-disposition'));
        $enc = strtolower(trim(self::first($headers, 'content-transfer-encoding')));

        if (str_starts_with($type, 'multipart/') && ! empty($tp['boundary']) && $depth < 20) {
            foreach (self::multipart($body, $tp['boundary']) as $p) {
                [$h, $b] = self::split($p);
                $this->part($h, $b, $depth + 1);
            }

            return;
        }

        $data = match ($enc) {
            'base64' => (string) base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $body)),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
        $name = self::words($dp['filename'] ?? $tp['name'] ?? '');
        $attached = $disp === 'attachment' || $name !== '';

        if (! $attached && $type === 'text/plain' && $this->text === '') {
            $this->text = self::utf8($data, $tp['charset'] ?? '');

            return;
        }
        if (! $attached && $type === 'text/html' && $this->html === '') {
            $charset = $tp['charset'] ?? (preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', $data, $c) ? $c[1] : '');
            $this->html = self::utf8($data, $charset);

            return;
        }
        if (! $attached && ($disp === 'inline' || self::first($headers, 'content-id') !== '') && str_starts_with($type, 'image/')) {
            return;   // a picture inside the letter (a logo, a signature): not an attachment
        }
        if (! $attached && str_starts_with($type, 'text/')) {
            return;   // an alternative we do not need (text/calendar, text/enriched)
        }
        if ($type === 'message/rfc822') {
            $inner = self::parse($data);
            $name = $name ?: (($inner->subject ?: 'letter').'.eml');
        }
        if ($name === '') {
            $ext = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif'][$type] ?? 'bin';
            $name = 'attachment-'.(++$this->unnamed).'.'.$ext;
        }
        $this->attachments[] = ['name' => $name, 'mime' => $type, 'content' => $data];
    }

    /** The parts between the boundary lines. */
    private static function multipart(string $body, string $boundary): array
    {
        preg_match_all('/^--'.preg_quote($boundary, '/').'(--)?[ \t]*$/m', $body, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $parts = [];
        foreach ($m as $i => $d) {
            if (($d[1][0] ?? '') === '--') {
                break;   // the closing delimiter
            }
            $start = $d[0][1] + strlen($d[0][0]);
            $end = isset($m[$i + 1]) ? $m[$i + 1][0][1] : strlen($body);
            $p = substr($body, $start, $end - $start);
            $p = str_starts_with($p, "\n") ? substr($p, 1) : $p;
            $parts[] = str_ends_with($p, "\n") ? substr($p, 0, -1) : $p;
        }

        return $parts;
    }

    /** «text/plain; charset="utf-8"; name*=UTF-8''%D0%90.pdf» → ['text/plain', [charset => utf-8, name => А.pdf]] */
    public static function params(string $value): array
    {
        $main = strtolower(trim(strtok($value, ';') ?: ''));
        $raw = [];
        preg_match_all('/;\s*([^\s=;]+)\s*=\s*("(?:[^"\\\\]|\\\\.)*"|[^;]*)/', $value, $m, PREG_SET_ORDER);
        foreach ($m as $p) {
            $v = trim($p[2]);
            if (str_starts_with($v, '"')) {
                $v = preg_replace('/\\\\(.)/s', '$1', substr($v, 1, -1));
            }
            $raw[strtolower($p[1])] = $v;
        }
        $out = [];
        $ext = [];   // RFC 2231: name*0*, name*1, name*
        foreach ($raw as $k => $v) {
            if (preg_match('/^([^*]+)\*(\d+)?(\*)?$/', $k, $x)) {
                $ext[$x[1]][(int) ($x[2] ?? 0)] = [$v, isset($x[3]) || ($x[2] ?? '') === ''];
            } else {
                $out[$k] = $v;
            }
        }
        foreach ($ext as $k => $pieces) {
            ksort($pieces);
            $charset = '';
            $s = '';
            foreach ($pieces as $i => [$v, $encoded]) {
                if ($encoded) {
                    if ($i === 0 && preg_match("/^([^']*)'[^']*'(.*)$/s", $v, $c)) {
                        $charset = $c[1];
                        $v = $c[2];
                    }
                    $v = rawurldecode($v);
                }
                $s .= $v;
            }
            $out[$k] = self::utf8($s, $charset);
        }

        return [$main, $out];
    }

    /** «=?UTF-8?B?...?= =?UTF-8?Q?...?=» → text */
    public static function words(string $v): string
    {
        $v = preg_replace('/(=\?[^?\s]+\?[QqBb]\?[^?\s]*\?=)\s+(?==\?)/', '$1', $v);
        $v = preg_replace_callback('/=\?([^?\s]+)\?([QqBb])\?([^?\s]*)\?=/', function ($m) {
            $charset = preg_replace('/\*.*$/', '', $m[1]);   // RFC 2231 language suffix
            $data = strtoupper($m[2]) === 'B' ? (string) base64_decode($m[3]) : quoted_printable_decode(str_replace('_', ' ', $m[3]));

            return self::utf8($data, $charset);
        }, $v);

        return trim(self::utf8($v, ''));
    }

    /** @return array<int, array{name: string, email: string}> */
    public static function addresses(string $v): array
    {
        $out = [];
        foreach (preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)(?![^<]*>)/', $v) as $a) {
            $a = trim($a);
            if ($a === '') {
                continue;
            }
            if (preg_match('/^(.*)<([^>]*)>\s*$/s', $a, $m)) {
                $name = trim(self::words(trim($m[1])), " \"'");
                $email = trim($m[2]);
            } elseif (preg_match('/^(\S+@\S+)\s*\((.*)\)$/', $a, $m)) {
                $email = $m[1];
                $name = self::words($m[2]);
            } else {
                $email = $a;
                $name = '';
            }
            $email = mb_strtolower(trim($email, " \"'"));
            if (str_contains($email, '@')) {
                $out[] = ['name' => mb_substr($name, 0, 190), 'email' => mb_substr($email, 0, 190)];
            }
        }

        return $out;
    }

    public static function utf8(string $s, string $charset): string
    {
        $cs = strtolower(trim($charset, " \"'"));
        $cs = ['utf8' => 'utf-8', 'cp1251' => 'windows-1251', 'win-1251' => 'windows-1251', 'gb2312' => 'gb18030', 'gbk' => 'gb18030',
            'ks_c_5601-1987' => 'uhc', 'iso-8859-8-i' => 'iso-8859-8', 'x-user-defined' => 'windows-1252', 'ascii' => 'us-ascii'][$cs] ?? $cs;
        if ($cs === '' || $cs === 'utf-8' || $cs === 'us-ascii') {
            if (mb_check_encoding($s, 'UTF-8')) {
                return $s;
            }
            $cs = $cs === '' ? 'windows-1252' : 'utf-8';
        }
        if ($cs !== 'utf-8') {
            try {
                $out = mb_convert_encoding($s, 'UTF-8', $cs);
                if ($out !== false) {
                    return $out;
                }
            } catch (\ValueError) {
                $out = @iconv($cs, 'UTF-8//IGNORE', $s);
                if ($out !== false) {
                    return $out;
                }
            }
        }

        return mb_scrub($s, 'UTF-8');
    }

    public static function htmlToText(string $html): string
    {
        $h = preg_replace('#<(head|style|script|title)\b[^>]*>.*?</\1\s*>#is', '', $html);
        $h = preg_replace('/<!--.*?-->/s', '', $h);
        $h = preg_replace('/\s+/', ' ', $h);
        $h = preg_replace('#<br\s*/?>#i', "\n", $h);
        $h = preg_replace('#<li\b[^>]*>#i', "\n• ", $h);
        $h = preg_replace('#</(p|div|tr|h[1-6]|li|table|blockquote|ul|ol|section|article|header|footer)\s*>#i', "\n", $h);
        $h = preg_replace('#<(p|div|tr|h[1-6]|table|blockquote)\b[^>]*>#i', "\n", $h);
        $h = preg_replace('#</t[dh]\s*>#i', "\t", $h);
        $h = strip_tags($h);
        $h = html_entity_decode($h, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $h = str_replace("\u{00A0}", ' ', $h);
        $lines = array_map(fn ($l) => trim(preg_replace('/[ \t]+/', ' ', $l)), explode("\n", $h));

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }
}
