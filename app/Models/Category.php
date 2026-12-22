<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected $casts = ['cashflow' => 'boolean'];

    /** Its money is shown in «Pul axını» (off for a receipt that came by mistake and its return: both are hidden, the cash stays right). */
    public function inCashflow(): bool
    {
        return $this->cashflow !== false;
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
