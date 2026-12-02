<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A stock document of a warehouse; its movements are what the balances are read from. Cancelled: kept, its movements gone. */
class StockDocument extends Model
{
    use Auditable, BelongsToCompany;

    /** type => [label, number prefix, sign on the warehouse (0: a transfer / count decides by line)] */
    public const TYPES = [
        'receipt' => ['Mədaxil (alış)', 'MD', 1],
        'issue' => ['Məxaric (satış / göndəriş)', 'MX', -1],
        'transfer' => ['Anbarlararası transfer', 'AT', 0],
        'opening' => ['Açılış qalığı', 'AQ', 1],
        'count' => ['Sayım', 'SY', 0],
        'write_off' => ['Silinmə', 'SL', -1],
        'consumption' => ['Sərf (daxili istifadə)', 'SR', -1],
    ];

    public const WRITE_OFF_REASONS = ['damaged' => 'Zədələnib', 'expired' => 'Müddəti bitib', 'shortage' => 'Əskik', 'lost' => 'İtki', 'other' => 'Digər'];

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'received_date' => 'date', 'cancelled_at' => 'datetime', 'total_qty' => 'decimal:3', 'total_cost' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockDocumentLine::class)->orderBy('row_no');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id')->withTrashed();
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class)->withTrashed();
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->type][0] ?? $this->type);
    }

    public function auditLabel(): string
    {
        return 'Anbar sənədi '.$this->doc_no;
    }
}
