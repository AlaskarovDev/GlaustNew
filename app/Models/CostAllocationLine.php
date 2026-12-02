<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Reached only through a tenant-scoped CostAllocation. */
class CostAllocationLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['base' => 'decimal:4', 'share_azn' => 'decimal:2'];
    }

    public function receiptLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceiptLine::class, 'purchase_receipt_line_id');
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(CostAllocation::class, 'cost_allocation_id');
    }
}
