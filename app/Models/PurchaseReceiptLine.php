<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Reached only through a tenant-scoped PurchaseReceipt. */
class PurchaseReceiptLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'price' => 'decimal:4', 'amount' => 'decimal:2', 'amount_azn' => 'decimal:2', 'weight_kg' => 'decimal:3',
            'extra_azn' => 'decimal:2', 'unit_cost_azn' => 'decimal:4'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceipt::class, 'purchase_receipt_id');
    }
}
