<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class BankAccount extends Model
{
    use Auditable, BelongsToCompany, SoftDeletes;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['opening_balance' => 'decimal:2', 'opening_date' => 'date', 'is_active' => 'boolean'];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class);
    }

    /** Adds `balance` (account currency) computed in SQL, so lists need no N+1. */
    public function scopeWithBalance(Builder $q): Builder
    {
        return $q->addSelect([
            'balance' => BankTransaction::query()
                ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0)")
                ->whereColumn('bank_transactions.bank_account_id', 'bank_accounts.id'),
        ]);
    }

    public function balance(): float
    {
        $moves = (float) $this->transactions()
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) as s")
            ->value('s');

        return round((float) $this->opening_balance + $moves, 2);
    }

    public function currentBalance(): float
    {
        return isset($this->attributes['balance'])
            ? round((float) $this->opening_balance + (float) $this->attributes['balance'], 2)
            : $this->balance();
    }

    /** TuranBank, however it is written: «TuranBank», «Turan Bank», «Turanbank». */
    public function isTuran(): bool
    {
        return str_starts_with(preg_replace('/\s+/u', '', mb_strtolower((string) $this->bank_name)), 'turanbank');
    }

    /** A card or blocked money: listed, but never offered first. */
    private function isSide(): bool
    {
        return (bool) preg_match('/kart|card|blok/iu', (string) $this->name);
    }

    /**
     * The order of every account picker: TuranBank first (its manat account, then its currencies, then its cards), the other
     * banks after it as they were. A form offers the first account of its currency, so TuranBank is the default everywhere.
     *
     * @param  Collection<int, self>  $accounts
     * @return Collection<int, self>
     */
    public static function turanFirst(Collection $accounts): Collection
    {
        return $accounts->sortBy(fn (self $a) => ! $a->isTuran() ? 9 : ($a->isSide() ? 2 : 0) + ($a->currency === 'AZN' ? 0 : 1))->values();
    }

    /** The account a bank fee comes off unless another is chosen: TuranBank's manat account; null — the company has none. */
    public static function feeDefaultId(Collection $accounts): ?int
    {
        return $accounts->first(fn (self $a) => $a->isTuran() && ! $a->isSide() && $a->currency === 'AZN')?->id;
    }

    public function auditLabel(): string
    {
        return $this->name.' ('.$this->currency.')';
    }
}
