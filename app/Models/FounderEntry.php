<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Təsisçi qoyuluşu: a founder's money into an account (in) or back to the founder (out), booked as the account's movement. */
class FounderEntry extends Model
{
    use Auditable, BelongsToCompany;

    public const DIRECTIONS = ['in' => 'Mədaxil (təsisçidən hesaba)', 'out' => 'Məxaric (hesabdan təsisçiyə)'];

    /** The bank category of their movements: what the cash flow lists them under. */
    public const CATEGORIES = ['in' => 'Təsisçi qoyuluşu', 'out' => 'Təsisçiyə qaytarılma'];

    /** What the money is: only a loan (and its return) makes a debt to the founder. By direction. */
    public const NATURES = ['in' => ['loan' => 'Borc (qaytarılmalıdır)', 'capital' => 'Nizamnamə kapitalı (borc deyil)'],
        'out' => ['loan' => 'Borcun qaytarılması', 'dividend' => 'Dividend (borca aid deyil)']];

    /** What is owed to each founder, by currency: + the company owes, − it has paid back more than it got. */
    public static function owed(\Illuminate\Support\Collection $entries): \Illuminate\Support\Collection
    {
        return $entries->where('nature', 'loan')->groupBy('founder')
            ->map(fn ($g) => $g->groupBy('currency')->map(fn ($c) => round($c->sum(fn ($e) => $e->signed()), 2))->filter(fn ($v) => abs($v) >= 0.005))
            ->filter->isNotEmpty()->sortKeys();
    }

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'amount' => 'decimal:2', 'cbar_rate' => 'decimal:8', 'amount_azn' => 'decimal:2'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id')->withTrashed();
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class, 'bank_transaction_id');
    }

    /** + money owed to the founders (in), − paid back (out), in the entry's currency. */
    public function signed(): float
    {
        return $this->direction === 'in' ? (float) $this->amount : -(float) $this->amount;
    }

    public function auditLabel(): string
    {
        return 'Təsisçi qoyuluşu '.$this->founder.' '.$this->amount.' '.$this->currency;
    }
}
