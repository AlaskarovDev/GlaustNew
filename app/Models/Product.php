<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A good kept in the warehouses: its code is the seller's Product Code (a seller invoice's lines find it by it). */
class Product extends Model
{
    use Auditable, BelongsToCompany, SoftDeletes;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['min_qty' => 'decimal:3', 'is_active' => 'boolean'];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function label(): string
    {
        return ($this->code ? $this->code.' · ' : '').$this->name;
    }

    /** The product of a seller invoice's line: by its code, else by its name; created when there is none. */
    public static function forLine(?string $code, string $name, ?string $hs = null, ?string $uom = null): self
    {
        $code = trim((string) $code) ?: null;
        $found = $code ? self::where('code', $code)->first() : self::whereNull('code')->where('name', $name)->first();

        return $found ?? self::create(['code' => $code, 'name' => mb_substr($name, 0, 255), 'hs_code' => $hs ?: null, 'uom' => $uom ?: null]);
    }

    public function auditLabel(): string
    {
        return 'Məhsul '.$this->label();
    }
}
