<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Reached only through a tenant-scoped CostAllocation. */
class CostAllocationCost extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'rate' => 'decimal:8', 'amount_azn' => 'decimal:2'];
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class)->withTrashed();
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class)->withTrashed();
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(CostAllocation::class, 'cost_allocation_id');
    }
}
