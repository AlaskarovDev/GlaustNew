<?php

namespace App\Models;

use App\Support\Tenancy\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Şirkətlərarası borc: money from one company's account into another's — a loan, or its return. It belongs to both
 * companies, so instead of company_id the scope lets a company see the rows it is a side of (fail-closed without one).
 */
class CompanyLoan extends Model
{
    public const KINDS = ['loan' => 'Borc verilir', 'repayment' => 'Borc qaytarılır'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::addGlobalScope('side', function (Builder $q) {
            $tenant = app(Tenant::class);
            if (! $tenant->bypassed()) {
                $q->ofCompanies([$tenant->id() ?? 0]);
            }
        });
    }

    public function scopeOfCompanies(Builder $q, array $ids): Builder
    {
        return $q->where(fn ($w) => $w->whereIn('from_company_id', $ids)->orWhereIn('to_company_id', $ids));
    }

    protected function casts(): array
    {
        return ['loan_date' => 'date', 'amount' => 'decimal:2', 'linked' => 'boolean'];
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'from_company_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'to_company_id');
    }

    /** What it does to the company's debt: + money it got (owes more, or is owed less), − money it gave. */
    public function signedFor(int $companyId): float
    {
        return (int) $this->to_company_id === $companyId ? (float) $this->amount : -(float) $this->amount;
    }

    /** The other side of it, seen from a company. */
    public function other(int $companyId): ?Company
    {
        return (int) $this->to_company_id === $companyId ? $this->from : $this->to;
    }

    /**
     * Where a company stands with each other one, by currency: + it owes, − it is owed.
     *
     * @param  Collection<int, self>  $loans
     * @return Collection<int, array{company: ?Company, currency: string, amount: float, loans: Collection}>
     */
    public static function positions(Collection $loans, int $companyId): Collection
    {
        return $loans->groupBy(fn ($l) => $l->other($companyId)?->id.'|'.$l->currency)
            ->map(fn ($g) => ['company' => $g->first()->other($companyId), 'currency' => $g->first()->currency,
                'amount' => round($g->sum(fn ($l) => $l->signedFor($companyId)), 2), 'loans' => $g])
            ->filter(fn ($p) => abs($p['amount']) >= 0.005)->values();
    }
}
