<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAttachments;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A company expense; a bank-paid one owns the outgoing bank movement that debited the account. */
class Expense extends Model
{
    use Auditable, BelongsToCompany, HasAttachments, SoftDeletes;

    /** «accrued» — a 1C accrual (a salary, a depreciation, a service invoiced): an expense of the period, no money moves. */
    public const STATUSES = ['paid' => ['Ödənilib', 'green'], 'unpaid' => ['Ödənilməyib', 'amber'], 'accrued' => ['Hesablanıb', 'slate']];

    public const METHODS = ['cash' => 'Nağd', 'bank' => 'Hesabdan köçürmə'];

    /** The document an expense is entered by — its amount is the expense. */
    public const DOC_TYPES = [
        'service_invoice' => 'Alınan xidmət fakturası',
        'e_invoice' => 'Elektron qaimə-faktura (e-qaimə)',
        'work_act' => 'Görülən iş / xidmət aktı',
        'goods_invoice' => 'Alış qaiməsi (material, inventar)',
        'transport' => 'Daşınma sənədi (CMR, konosament, navlun hesabı)',
        'customs' => 'Gömrük bəyannaməsi (rüsum, yığım)',
        'insurance' => 'Sığorta polisi / hesabı',
        'rent' => 'İcarə hesabı',
        'utility' => 'Kommunal / rabitə hesabı',
        'bank' => 'Bank sənədi (komissiya, faiz)',
        'receipt' => 'Kassa çeki / qəbz',
        'advance_report' => 'Avans hesabatı',
        'travel' => 'Ezamiyyət sənədi',
        'payroll' => 'Əmək haqqı cədvəli',
        'tax' => 'Vergi / dövlət rüsumu bildirişi',
        'internal' => 'Daxili akt / arayış',
        'other' => 'Digər sənəd',
    ];

    /** A document's kind of cost when it is allocated into goods. */
    public const ALLOCATION_KIND = ['transport' => 'freight', 'customs' => 'customs', 'insurance' => 'insurance', 'bank' => 'bank', 'rent' => 'storage'];

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['expense_date' => 'date', 'due_date' => 'date', 'paid_at' => 'date', 'amount' => 'decimal:2', 'cbar_rate' => 'decimal:8', 'amount_azn' => 'decimal:2'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id')->withTrashed();
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class, 'bank_transaction_id');
    }

    /** The cost allocation that took this expense into goods' cost (then not an expense of the MZ). */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(CostAllocation::class, 'cost_allocation_id');
    }

    /** «Alınan xidmət fakturası № 12» */
    public function docLabel(): string
    {
        return $this->doc_type ? __(self::DOC_TYPES[$this->doc_type] ?? $this->doc_type).($this->doc_number ? ' № '.$this->doc_number : '') : ($this->reference ?: __('Xərc'));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /** Still to be paid: an accrual is not. */
    public function isPayable(): bool
    {
        return $this->status === 'unpaid';
    }

    public function isOverdue(): bool
    {
        return $this->isPayable() && $this->due_date && $this->due_date->lt(today());
    }

    public function auditLabel(): string
    {
        return 'Xərc: '.$this->description;
    }
}
