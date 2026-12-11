<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A letter from a user's mailbox with Claude's reading of it. */
class MailMessage extends Model
{
    use BelongsToCompany;

    /** category => [label, badge colour] */
    public const CATEGORIES = [
        'payment' => ['Ödəniş', 'green'], 'invoice' => ['Faktura', 'teal'], 'documents' => ['Sənədlər', 'slate'],
        'logistics' => ['Logistika', 'amber'], 'contract' => ['Müqavilə', 'violet'], 'offer' => ['Qiymət təklifi', 'teal'],
        'question' => ['Sual', 'slate'], 'complaint' => ['Şikayət', 'rose'], 'info' => ['Məlumat', 'slate'],
        'newsletter' => ['Reklam / bülleten', 'slate'], 'other' => ['Digər', 'slate'],
    ];

    public const URGENCY = ['high' => ['Təcili', 'rose'], 'normal' => ['Adi', 'slate'], 'low' => ['Aşağı', 'slate']];

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'analysis' => 'array', 'sent_at' => 'datetime', 'analyzed_at' => 'datetime',
            'notified_at' => 'datetime', 'read_at' => 'datetime', 'truncated' => 'boolean', 'deal_by_hand' => 'boolean'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MailAccount::class, 'account_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class)->withTrashed();
    }

    public function sender(): string
    {
        return $this->from_name ?: ($this->from_email ?: '—');
    }

    public function summary(): string
    {
        return (string) ($this->analysis['summary'] ?? '');
    }

    /** A newsletter or an advert: no pop-up. */
    public function isNoise(): bool
    {
        return $this->category === 'newsletter';
    }
}
