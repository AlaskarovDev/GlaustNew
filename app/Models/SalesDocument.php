<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A document for the buyer, generated from a seller's invoice and then freely editable:
 *   proforma      — Proforma Invoice (EN): unit price = the sheet's rounded UNIT PRICE RUR (P);
 *   specification — Спецификация к Контракту (RU): starts as the same lines, often adjusted by hand
 *                   (units, quantities, prices) while keeping the proforma total.
 */
class SalesDocument extends Model
{
    use Auditable, BelongsToCompany, SoftDeletes;

    public const KINDS = [
        'proforma' => ['Proforma Invoice', 'Alıcıya proforma faktura (EN)'],
        'specification' => ['Спецификация', 'Müqaviləyə spesifikasiya (RU)'],
        'commercial' => ['Commercial Invoice', 'Kommersiya fakturası (EN)'],
        'packing' => ['Packing List', 'Qablaşdırma siyahısı — paletlər və çəkilər (EN)'],
    ];

    /** Follow the calculation (refreshable from it); the commercial invoice is created with them and follows the specification. */
    public const AUTO_KINDS = ['proforma', 'specification'];

    protected $guarded = ['id', 'company_id'];

    /** Why the next save changes the total (kept on the revision); set by the code that saves. */
    public ?string $revisionReason = null;

    /** Commercial invoice only: the next change of the total also corrects the seller's invoice by the same share. */
    public bool $adjustSeller = false;

    protected static function booted(): void
    {
        // every change of the total is kept with its difference
        static::updated(function (SalesDocument $doc) {
            if (! $doc->wasChanged('total')) {
                return;
            }
            $before = (float) $doc->getOriginal('total');
            $after = (float) $doc->total;
            $revision = SalesDocumentRevision::create([
                'sales_document_id' => $doc->id, 'deal_id' => $doc->deal_id, 'kind' => $doc->kind, 'currency' => $doc->currency,
                'total_before' => $before, 'total_after' => $after, 'difference' => round($after - $before, 2),
                'reason' => $doc->revisionReason, 'user_id' => auth()->id(),
            ]);
            // asked for when the commercial invoice is corrected because the seller's invoice was wrong: correct
            // that one in its own currency by the same share (editable / removable on the Trade)
            if ($doc->kind === 'commercial' && $doc->adjustSeller && $before > 0 && ($inv = $doc->sourceInvoice)) {
                InvoiceAdjustment::create([
                    'invoice_id' => $inv->id, 'deal_id' => $inv->deal_id, 'sales_document_revision_id' => $revision->id,
                    'adjustment_date' => today(), 'currency' => $inv->currency,
                    'amount' => round(($after - $before) * (float) $inv->total / $before, 2),
                    'reason' => 'Commercial Invoice düzəlişi ilə'.($doc->revisionReason ? ': '.$doc->revisionReason : ''), 'created_by' => auth()->id(),
                ]);
            }
            $doc->revisionReason = null;
            $doc->adjustSeller = false;
        });
    }

    public function revisions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SalesDocumentRevision::class)->orderByDesc('id');
    }

    protected function casts(): array
    {
        return ['doc_date' => 'date', 'lines' => 'array', 'packing_table' => 'array', 'sheet' => 'array', 'extra_rows' => 'array', 'freight' => 'decimal:2', 'insurance' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function sourceInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'source_invoice_id')->withTrashed();
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class)->withTrashed();
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isProforma(): bool
    {
        return $this->kind === 'proforma';
    }

    public function title(): string
    {
        return self::KINDS[$this->kind][0];
    }

    public function label(): string
    {
        return __(self::KINDS[$this->kind][1]);
    }

    /** One line for lists: the amount, or pallets and weight for a packing list. */
    public function summary(): string
    {
        if ($this->isPacking()) {
            $t = $this->packingTotals();

            return $t['pallets'].' '.__('palet').' · '.num($t['weight']).' kg';
        }

        return money($this->grandTotal(), $this->currency);
    }

    /** The packing list made from the manufacturer's files (a table of its own columns) instead of pallets. */
    public function hasTable(): bool
    {
        return $this->isPacking() && ! empty($this->packing_table['columns']);
    }

    public function isPacking(): bool
    {
        return $this->kind === 'packing';
    }

    /** Packing list: [{title, packing, weight, items: [{code, description, package, quantity, qty_unit, total, total_unit, weight}]}]. */
    public function pallets(): array
    {
        return $this->isPacking() ? array_values((array) $this->lines) : [];
    }

    /** @return array{pallets: int, weight: float, packed: float} pallets, weight with pallets, weight with packing */
    public function packingTotals(): array
    {
        if ($this->hasTable()) {   // the manufacturer's list in our form: its totals
            return array_intersect_key(\App\Support\Packing\PackingTable::totals($this->packing_table), array_flip(['pallets', 'weight', 'packed']));
        }
        $p = $this->pallets();

        return [
            'pallets' => count($p),
            'weight' => round(array_sum(array_map(fn ($x) => (float) ($x['weight'] ?? 0), $p)), 2),
            'packed' => round(array_sum(array_map(fn ($x) => array_sum(array_map(fn ($i) => (float) ($i['weight'] ?? 0), $x['items'] ?? [])), $p)), 2),
        ];
    }

    /** Sum of the lines (each line total is quantity × unit price, to the kopeck). */
    public function linesTotal(): float
    {
        return round(array_sum(array_map(fn ($l) => (float) ($l['total'] ?? 0), $this->lines ?? [])), 2);
    }

    /** The user's own rows of the totals (under Insurance). */
    public function extrasTotal(): float
    {
        return round(array_sum(array_column($this->extra_rows ?? [], 'amount')), 2);
    }

    /** Lines + freight + insurance + the added rows (the proforma's TOTAL). */
    public function grandTotal(): float
    {
        return round($this->linesTotal() + (float) $this->freight + (float) $this->insurance + $this->extrasTotal(), 2);
    }

    public function auditLabel(): string
    {
        return $this->title().' '.$this->number;
    }
}
