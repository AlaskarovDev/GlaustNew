<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A change of a buyer's amount entered without documents: before → after, and why. */
class SaleAmountChange extends Model
{
    use Auditable, BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['change_date' => 'date', 'total_before' => 'decimal:2', 'total_after' => 'decimal:2', 'difference' => 'decimal:2'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditLabel(): string
    {
        return 'Alıcı məbləğinin dəyişməsi '.$this->total_before.' → '.$this->total_after.' '.$this->currency;
    }
}
