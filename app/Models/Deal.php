<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAttachments;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Trade: one buy-and-resell lot of a project (see the deals migration). */
class Deal extends Model
{
    use Auditable, BelongsToCompany, HasAttachments, SoftDeletes;

    public const STATUSES = ['draft', 'active', 'invoiced', 'completed', 'cancelled'];

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['deal_date' => 'date', 'pl_external' => 'boolean', 'act_date' => 'date'];
    }

    /** Trades of the books: not those brought in from a report whose money is already in the P&L («mənfəət-zərərə artıq daxildir»). */
    public function scopeInBooks(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        return $q->where('pl_external', false);
    }

    /** The reference of a payment bound to a bank operation that was already in the books: removing the payment keeps the operation. */
    public const LINKED = 'link:';

    public static function linked(?string $reference): bool
    {
        return str_starts_with((string) $reference, self::LINKED);
    }

    /** The ids of every Trade the books leave out (deleted ones too, so their payments stay out). */
    public static function externalIds(): array
    {
        return static::withTrashed()->where('pl_external', true)->pluck('id')->all();
    }

    /** What the buyer pays in: the proforma, commercial invoice and the conversion step use it. */
    public function saleCurrency(): string
    {
        return $this->sale_currency ?: 'RUB';
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class)->withTrashed();
    }

    public function saleContract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'sale_contract_id')->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class, 'supplier_id')->withTrashed();
    }

    public function purchaseContract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'purchase_contract_id')->withTrashed();
    }

    /** Whoever created the Trade (set on create from the signed-in user). */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function booted(): void
    {
        static::creating(function (Deal $deal) {
            // getAttributes(): strict mode forbids reading an attribute that was never set
            if (($deal->getAttributes()['created_by'] ?? null) === null) {
                $deal->setAttribute('created_by', auth()->id());
            }
        });
        // The row stays (soft delete) under «CODE ~id», so its number can be given to a new order; see DealCode.
        static::deleted(function (Deal $deal) {
            $deal->newQueryWithoutScopes()->whereKey($deal->id)->toBase()->update(['code' => mb_substr((string) $deal->code, 0, 20).' ~'.$deal->id]);
        });
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    /** Incoming payments from the buyer (bank movements linked to this deal). */
    public function payments(): HasMany
    {
        return $this->hasMany(BankTransaction::class)->where('direction', 'in')->orderByDesc('transaction_date')->orderByDesc('id');
    }

    /** Outgoing bank movements of this deal; those to the seller are our payments for the goods. */
    public function outgoing(): HasMany
    {
        return $this->hasMany(BankTransaction::class)->where('direction', 'out')->orderByDesc('transaction_date')->orderByDesc('id');
    }

    /** Our payments to the seller (amount in the invoice currency, debit + fee on the account). */
    public function supplierPayments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class)->orderByDesc('payment_date')->orderByDesc('id');
    }

    /** Currency exchanges done for this Trade (their CBAR difference belongs to its profit). */
    public function currencyExchanges(): HasMany
    {
        return $this->hasMany(CurrencyExchange::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** The Trade's card on the Layihə idarəetməsi board. */
    public function workflow(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(DealWorkflow::class);
    }

    public function logisticsActs(): HasMany
    {
        return $this->hasMany(LogisticsAct::class)->orderBy('logistics_invoice_date')->orderBy('id');
    }

    /** The buyer's documents as the person sees them: without the proformas nobody needs. */
    public function listedDocuments(): \Illuminate\Support\Collection
    {
        $hidden = $this->invoices->filter->hidesProforma()->pluck('id')->all();

        return $this->salesDocuments->reject(fn ($d) => $d->isProforma() && in_array($d->source_invoice_id, $hidden, true))->values();
    }

    public function salesDocuments(): HasMany
    {
        return $this->hasMany(SalesDocument::class)->orderBy('source_invoice_id')->orderBy('kind');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('invoice_date')->orderBy('id');
    }

    public function supplierInvoices(): HasMany
    {
        return $this->invoices()->where('type', 'supplier');
    }

    public function customerInvoices(): HasMany
    {
        return $this->invoices()->where('type', 'customer');
    }

    public function auditLabel(): string
    {
        return $this->code.' '.$this->title;
    }
}
