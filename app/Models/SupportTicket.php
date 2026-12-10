<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request the AI assistant passed on to the developer (a missing feature, a fault, a question it could not answer). */
class SupportTicket extends Model
{
    use BelongsToCompany;

    public const KINDS = ['feature' => 'Yeni funksiya', 'bug' => 'Xəta', 'question' => 'Sual'];

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['emailed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
