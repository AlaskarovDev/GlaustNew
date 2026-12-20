<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reached only through a tenant-scoped Invoice.
 *
 * Computed columns follow the company's sheet (H = total, I = logistics, K = commission, E = quantity):
 *   UNIT PRICE+LOG      J = (I + H) / E
 *   TOTAL PRICE CCL EUR M = H + I + K
 *   UNIT PRICE CCL EUR  L = M / E
 *   UNIT PRICE RUR      N = L × rate          (rate = D18 / D19, see RubConverter)
 *   TOTAL PRICE RUR     O = N × E
 *   UNIT PRICE RUR      P = ROUND(N, 2)       (the yellow columns)
 *   TOTAL PRICE RUR     Q = P × E
 * Each is null until the inputs it needs have been entered. Any of them may be typed by hand (`overrides`, column key →
 * figure): the typed figure replaces the formula and the later columns are worked from it. A column may be rounded
 * («Round», the invoice's `column_rounding`): ROUND(formula; digits), and the later columns use the rounded figure.
 */
class InvoiceItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_price' => 'decimal:4', 'total' => 'decimal:2', 'logistics_original' => 'decimal:2', 'logistics' => 'decimal:2',
            'commission' => 'decimal:2', 'extra' => 'array',
            'base_unit_price' => 'decimal:4', 'base_total' => 'decimal:2', 'freight' => 'decimal:2', 'discount' => 'decimal:2', 'overrides' => 'array'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** The computed columns a line's figure may be typed over, in the sheet's order. */
    public const OVERRIDABLE = ['logistics', 'unit_price_log', 'fee', 'unit_price_ccl_eur', 'total_ccl_eur', 'unit_price_rur', 'total_rur', 'unit_price_rur_rounded', 'total_rur_rounded'];

    /** The figure typed over a computed column, or null when the formula stands. */
    public function override(string $key): ?float
    {
        $v = ($this->overrides ?? [])[$key] ?? null;

        return $v === null || $v === '' ? null : $this->rounded($key, (float) $v);
    }

    /** The figure with the column's «Round», if it has one (else with $default digits, when given). */
    private function rounded(string $key, ?float $v, ?int $default = null): ?float
    {
        $digits = $this->invoice?->roundingOf($key) ?? $default;

        return $v === null || $digits === null ? $v : round($v, $digits);
    }

    private function isRounded(string $key): bool
    {
        return $this->invoice?->roundingOf($key) !== null;
    }

    /** K: our commission on the line (typed or Total × rate). */
    public function commissionValue(): ?float
    {
        return $this->override('fee') ?? ($this->isRounded('fee') ? $this->commissionExact() : ($this->commission === null ? null : (float) $this->commission));
    }

    /**
     * K unrounded, as the sheet's =H*rate keeps it: the stored `commission` is rounded to cents (so the column adds up);
     * computing L / M / RUR with it moves them by a cent (179,10 × 2,5% = 4,4775, not 4,48).
     */
    public function commissionExact(): ?float
    {
        if (($typed = $this->override('fee')) !== null) {
            return $typed;
        }
        if ($this->commission === null) {
            return null;
        }
        $rate = $this->invoice?->commission_rate;

        return $this->rounded('fee', $rate === null ? (float) $this->commission : (float) $this->total * (float) $rate / 100);
    }

    /** I as shown: the typed figure or the stored share. */
    public function logisticsValue(): ?float
    {
        return $this->override('logistics') ?? ($this->isRounded('logistics') ? $this->logisticsExact() : ($this->logistics === null ? null : (float) $this->logistics));
    }

    /**
     * The line's logistics share unrounded, as the sheet's =H*$I$12/$H$12 keeps it. The stored
     * `logistics` is rounded to cents (so the column adds up); computing with it would move
     * TOTAL PRICE RUR by tenths of a rouble.
     */
    public function logisticsExact(): ?float
    {
        if (($typed = $this->override('logistics')) !== null) {
            return $this->logistics === null ? null : $typed;
        }
        if ($this->logistics === null) {
            return null;
        }
        $inv = $this->invoice;
        if ($inv?->logistics_method === 'total' && (float) $inv->total > 0) {
            return $this->rounded('logistics', (float) $this->total * (float) $inv->logistics_total / (float) $inv->total);
        }

        return $this->rounded('logistics', $inv?->logistics_rate !== null && $this->logistics_original !== null
            ? (float) $this->logistics_original * (float) $inv->logistics_rate
            : (float) $this->logistics);
    }

    public function unitPriceLog(): ?float
    {
        if (($typed = $this->override('unit_price_log')) !== null) {
            return $this->logistics === null ? null : $typed;
        }
        $i = $this->logisticsExact();

        return $i === null || (float) $this->quantity <= 0 ? null : $this->rounded('unit_price_log', ((float) $this->total + $i) / (float) $this->quantity);
    }

    /** M = H + I + K, unrounded like the sheet (displayed with 2 decimals). */
    public function totalCcl(): ?float
    {
        $i = $this->logisticsExact();
        $k = $this->commissionExact();
        if ($i === null || $k === null) {
            return null;
        }
        if (($typed = $this->override('total_ccl_eur')) !== null) {
            return $typed;
        }
        $sum = (float) $this->total + $i + $k;
        $l = $this->override('unit_price_ccl_eur');
        if ($l === null && $this->isRounded('unit_price_ccl_eur') && (float) $this->quantity > 0) {
            $l = $this->rounded('unit_price_ccl_eur', $sum / (float) $this->quantity);
        }

        return $this->rounded('total_ccl_eur', $l === null ? $sum : $l * (float) $this->quantity);   // a typed or rounded unit price: M = L × E
    }

    public function unitPriceCcl(): ?float
    {
        $m = $this->totalCcl();
        if ($m !== null && ($typed = $this->override('unit_price_ccl_eur')) !== null) {
            return $typed;
        }

        if ($m === null || (float) $this->quantity <= 0) {
            return null;
        }
        // L comes from the exact sum, not from an M that «Round» has rounded; a typed M stands
        $m = $this->override('total_ccl_eur') ?? (float) $this->total + $this->logisticsExact() + $this->commissionExact();

        return $this->rounded('unit_price_ccl_eur', $m / (float) $this->quantity);
    }

    private function rubRate(): ?float
    {
        return $this->invoice?->fx_rate === null ? null : (float) $this->invoice->fx_rate;
    }

    public function unitPriceRub(): ?float
    {
        $l = $this->unitPriceCcl();
        $rate = $this->rubRate();
        if ($l === null || $rate === null) {
            return null;
        }

        return $this->override('unit_price_rur') ?? $this->rounded('unit_price_rur', $l * $rate);
    }

    public function totalRub(): ?float
    {
        $n = $this->unitPriceRub();

        return $n === null ? null : $this->override('total_rur') ?? $this->rounded('total_rur', $n * (float) $this->quantity); // unrounded, like the sheet: its column total is the sum of exact values
    }

    public function unitPriceRubRounded(): ?float
    {
        $n = $this->unitPriceRub();

        return $n === null ? null : $this->override('unit_price_rur_rounded') ?? $this->rounded('unit_price_rur_rounded', $n, 2);
    }

    public function totalRubRounded(): ?float
    {
        $p = $this->unitPriceRubRounded();

        return $p === null ? null : $this->override('total_rur_rounded') ?? $this->rounded('total_rur_rounded', $p * (float) $this->quantity, 2);
    }
}
