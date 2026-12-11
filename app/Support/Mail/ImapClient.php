<?php

namespace App\Support\Mail;

/**
 * A small IMAP client over a TLS socket (no ext-imap): log in, open a folder, list the new letters' UIDs and sizes, read
 * a letter without marking it read (BODY.PEEK). Literals {n} in answers are read byte-exact.
 */
class ImapClient implements MailServer
{
    /** @var resource */
    private $s;

    private int $tag = 0;

    /** Tests: a callable (host, port, encryption) => stream resource standing in for the server. */
    public static $connector = null;

    /** @param resource $stream */
    private function __construct($stream)
    {
        $this->s = $stream;
    }

    public static function connect(string $host, int $port, string $encryption = 'ssl', int $timeout = 20): self
    {
        if (self::$connector) {
            $c = new self((self::$connector)($host, $port, $encryption));
            $c->greeting();

            return $c;
        }
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true]]);
        $scheme = $encryption === 'ssl' ? 'ssl' : 'tcp';
        $s = @stream_socket_client("{$scheme}://{$host}:{$port}", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (! $s) {
            throw new MailError(__('Poçt serverinə qoşulmaq alınmadı (:host, port :port): :e', ['host' => $host, 'port' => $port, 'e' => trim($errstr) ?: $errno]), 'connect');
        }
        stream_set_timeout($s, 60);
        $c = new self($s);
        $c->greeting();
        if ($encryption === 'tls') {
            $c->command('STARTTLS');
            if (! @stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new MailError(__('Server STARTTLS ilə şifrələməni qəbul etmədi.'), 'connect');
            }
        }

        return $c;
    }

    public function login(string $user, string $password): void
    {
        try {
            $this->command('LOGIN', [$user, $password]);
        } catch (MailError $e) {
            throw new MailError(__('Poçt serveri giriş məlumatlarını qəbul etmədi: :m', ['m' => $e->getMessage()]), 'auth');
        }
    }

    /** @return array{exists: int, uidvalidity: ?int, uidnext: ?int} */
    public function select(string $folder): array
    {
        $out = ['exists' => 0, 'uidvalidity' => null, 'uidnext' => null];
        foreach ($this->command('EXAMINE', [$folder]) as $r) {   // read-only: nothing is flagged
            if (preg_match('/^\* (\d+) EXISTS/i', $r['text'], $m)) {
                $out['exists'] = (int) $m[1];
            }
            if (preg_match('/\[UIDVALIDITY (\d+)\]/i', $r['text'], $m)) {
                $out['uidvalidity'] = (int) $m[1];
            }
            if (preg_match('/\[UIDNEXT (\d+)\]/i', $r['text'], $m)) {
                $out['uidnext'] = (int) $m[1];
            }
        }

        return $out;
    }

    /** UID => size of the letters with UID ≥ $from. */
    public function sizesFrom(int $from): array
    {
        return $this->sizes($this->command('UID FETCH '.max(1, $from).':* (UID RFC822.SIZE)'), $from);
    }

    /** UID => size of the last $n letters of the open folder (of $exists). */
    public function sizesOfLast(int $n, int $exists): array
    {
        if ($exists < 1) {
            return [];
        }

        return $this->sizes($this->command('FETCH '.max(1, $exists - $n + 1).':'.$exists.' (UID RFC822.SIZE)'), 0);
    }

    /** The whole letter (or only its header), unread flag untouched. */
    public function fetch(int $uid, bool $headerOnly = false): ?string
    {
        $part = $headerOnly ? 'BODY.PEEK[HEADER]' : 'BODY.PEEK[]';
        foreach ($this->command("UID FETCH {$uid} ({$part})") as $r) {
            if ($r['literals'] && preg_match('/FETCH \(/i', $r['text'])) {
                return $r['literals'][0];
            }
        }

        return null;
    }

    public function logout(): void
    {
        try {
            $this->command('LOGOUT');
        } catch (\Throwable) {
            // closing anyway
        }
        if (is_resource($this->s)) {
            fclose($this->s);
        }
    }

    private function sizes(array $responses, int $from): array
    {
        $out = [];
        foreach ($responses as $r) {
            if (preg_match('/^\* \d+ FETCH \(/i', $r['text']) && preg_match('/\bUID (\d+)/i', $r['text'], $u)) {
                $uid = (int) $u[1];
                if ($uid >= $from) {   // «n:*» answers with the last letter when n is past the end
                    $out[$uid] = preg_match('/RFC822\.SIZE (\d+)/i', $r['text'], $m) ? (int) $m[1] : 0;
                }
            }
        }
        ksort($out);

        return $out;
    }

    private function greeting(): void
    {
        $line = $this->line();
        if (! preg_match('/^\* (OK|PREAUTH)/i', $line)) {
            throw new MailError(__('Poçt serveri gözlənilməz cavab verdi: :m', ['m' => mb_substr(trim($line), 0, 200)]), 'connect');
        }
    }

    /**
     * Sends a command (arguments quoted, or as literals when they hold 8-bit or line breaks) and reads up to its tagged
     * answer. Returns the untagged responses: [{text (literals cut out), literals: [string]}].
     */
    public function command(string $command, array $args = []): array
    {
        $tag = 'G'.(++$this->tag);
        $line = $tag.' '.$command;
        foreach ($args as $a) {
            $a = (string) $a;
            if (preg_match('/[\x00-\x1f\x7f-\xff]/', $a)) {
                $this->write($line.' {'.strlen($a)."}\r\n");   // synchronising literal: wait for «+»
                $cont = $this->line();
                if (! str_starts_with($cont, '+')) {
                    $this->finish($tag, $cont);
                }
                $line = $a;
            } else {
                $line .= ' "'.addcslashes($a, '"\\').'"';
            }
        }
        $this->write($line."\r\n");

        return $this->finish($tag);
    }

    private function finish(string $tag, ?string $first = null): array
    {
        $out = [];
        $cur = null;
        while (true) {
            $line = $first ?? $this->line();
            $first = null;
            if ($cur === null) {
                if (str_starts_with($line, $tag.' ')) {
                    if (! preg_match('/^\S+ OK/i', $line)) {
                        throw new MailError(trim(preg_replace('/^\S+ (NO|BAD) ?/i', '', $line)) ?: 'IMAP error', 'command');
                    }

                    return $out;
                }
                $cur = ['text' => '', 'literals' => []];
            }
            if (preg_match('/\{(\d+)\}\r\n$/', $line, $m)) {
                $cur['text'] .= substr($line, 0, -strlen($m[0])).'{L}';
                $cur['literals'][] = $this->bytes((int) $m[1]);

                continue;   // the response goes on after the literal
            }
            $cur['text'] .= rtrim($line, "\r\n");
            $out[] = $cur;
            $cur = null;
        }
    }

    private function line(): string
    {
        $line = fgets($this->s);
        if ($line === false) {
            $meta = stream_get_meta_data($this->s);
            throw new MailError(($meta['timed_out'] ?? false) ? __('Poçt serveri cavab vermir (vaxt bitdi).') : __('Poçt serveri ilə əlaqə kəsildi.'), 'connect');
        }

        return $line;
    }

    private function bytes(int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = fread($this->s, min(65536, $n - strlen($buf)));
            if ($chunk === false || ($chunk === '' && feof($this->s))) {
                throw new MailError(__('Poçt serveri ilə əlaqə kəsildi.'), 'connect');
            }
            $buf .= $chunk;
        }

        return $buf;
    }

    private function write(string $data): void
    {
        if (@fwrite($this->s, $data) === false) {
            throw new MailError(__('Poçt serveri ilə əlaqə kəsildi.'), 'connect');
        }
    }
}
