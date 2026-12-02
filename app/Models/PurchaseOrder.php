<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satınalma sifarişi: what we order from a seller; its state follows the receipts made against it. */
class PurchaseOrder extends Model
{
    use Auditable, BelongsToCompany;

    public const STATUSES = ['open' => ['Gözləyir', 'blue'], 'partial' => ['Qismən qəbul edilib', 'amber'], 'received' => ['Qəbul edilib', 'green'],
        'closed' => ['Bağlanıb', 'slate'], 'cancelled' => ['Ləğv edilib', 'rose']];

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'expected_date' => 'date', 'closed_at' => 'datetime', 'cancelled_at' => 'datetime', 'total_amount' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('row_no');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class)->orderBy('date')->orderBy('id');
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    /** Received so far per order line (active receipts). @return array<int, float> */
    public function receivedByLine(): array
    {
        return PurchaseReceiptLine::whereIn('purchase_order_line_id', $this->lines()->pluck('id'))
            ->whereHas('receipt', fn ($q) => $q->whereNull('cancelled_at'))
            ->selectRaw('purchase_order_line_id, SUM(qty) as q')->groupBy('purchase_order_line_id')->pluck('q', 'purchase_order_line_id')
            ->map(fn ($v) => round((float) $v, 3))->all();
    }

    public function status(): string
    {
        if ($this->cancelled_at) {
            return 'cancelled';
        }
        $got = $this->receivedByLine();
        $lines = $this->lines;
        $all = $lines->isNotEmpty() && $lines->every(fn ($l) => ($got[$l->id] ?? 0) >= (float) $l->qty - 0.0005);
        if ($all) {
            return 'received';
        }
        if ($this->closed_at) {
            return 'closed';
        }

        return array_sum($got) > 0.0005 ? 'partial' : 'open';
    }

    public function auditLabel(): string
    {
        return 'Satınalma sifarişi '.$this->doc_no;
    }
}
