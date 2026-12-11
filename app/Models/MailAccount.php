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

    /** The account of the signed-in user in the current company. */
    public static function mine(?User $user = null): ?self
    {
        $user ??= auth()->user();

        return $user ? static::where('user_id', $user->id)->first() : null;
    }
}
