<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A user's own mailbox connected over IMAP (the password is kept encrypted and never shown again). */
class MailAccount extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'encrypted', 'active' => 'boolean', 'last_sync_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MailMessage::class, 'account_id');
    }

    /** SMTP servers of the known IMAP ones: host, port, scheme (smtps — SSL on 465, smtp — STARTTLS on 587). */
    private const SMTP = [
        'imap.gmail.com' => ['smtp.gmail.com', 465, 'ssl'],
        'outlook.office365.com' => ['smtp.office365.com', 587, 'tls'],
        'imap.mail.yahoo.com' => ['smtp.mail.yahoo.com', 465, 'ssl'],
        'imap.yandex.com' => ['smtp.yandex.com', 465, 'ssl'],
        'imap.mail.ru' => ['smtp.mail.ru', 465, 'ssl'],
        'imap.mail.me.com' => ['smtp.mail.me.com', 587, 'tls'],
        'imap.zoho.com' => ['smtp.zoho.com', 465, 'ssl'],
    ];

    /**
     * Where mail is sent from this mailbox: as set, else after its IMAP server (imap.x → smtp.x, mail.x stays).
     *
     * @return array{host: string, port: int, encryption: string}
     */
    public function smtp(): array
    {
        [$host, $port, $enc] = self::SMTP[mb_strtolower((string) $this->host)]
            ?? [preg_replace('/^imap\./i', 'smtp.', (string) $this->host), 465, 'ssl'];
        $set = $this->smtp_host || $this->smtp_encryption;   // set by hand: its own port, else the usual one of its encryption
        $enc = $this->smtp_encryption ?: ($this->smtp_host ? 'ssl' : $enc);

        return ['host' => $this->smtp_host ?: $host, 'port' => (int) ($this->smtp_port ?: ($set ? ($enc === 'tls' ? 587 : 465) : $port)), 'encryption' => $enc];
    }

    /** The account of the signed-in user in the current company. */
    public static function mine(?User $user = null): ?self
    {
        $user ??= auth()->user();

        return $user ? static::where('user_id', $user->id)->first() : null;
    }
}
