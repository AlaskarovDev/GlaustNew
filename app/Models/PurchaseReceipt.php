<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Alış qəbulu: the goods of a seller into a warehouse (its stock document), at the price × CBAR plus the costs allocated to it. */
class PurchaseReceipt extends Model
{
    use Auditable, BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'supplier_invoice_date' => 'date', 'cancelled_at' => 'datetime', 'rate' => 'decimal:8',
            'goods_amount' => 'decimal:2', 'goods_azn' => 'decimal:2', 'extra_azn' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReceiptLine::class)->orderBy('row_no');
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function stockDocument(): BelongsTo
    {
        return $this->belongsTo(StockDocument::class);
    }

    /** The cost allocations that reach this receipt (any of its lines). */
    public function allocations()
    {
        return CostAllocation::whereHas('lines', fn ($q) => $q->whereIn('purchase_receipt_line_id', $this->lines()->pluck('id')))->orderBy('date')->orderBy('id');
    }

    public function totalCostAzn(): float
    {
        return round((float) $this->goods_azn + (float) $this->extra_azn, 2);
    }

    public function label(): string
    {
        return $this->doc_no.' · '.$this->counterparty?->name.($this->supplier_invoice_no ? ' · '.$this->supplier_invoice_no : '');
    }

    public function auditLabel(): string
    {
        return 'Alış qəbulu '.$this->doc_no;
    }
}
