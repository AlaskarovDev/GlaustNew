<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockDocument;
use App\Models\StockMovement;
use App\Services\Cbar\CurrencyRates;
use App\Services\Cbar\RateUnavailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anbar: posts and cancels stock documents and reads the stock from their movements.
 *
 *   receipt / opening   + into the warehouse at the cost entered (price × CBAR of the day → AZN)
 *   issue / write_off / consumption   − out of the warehouse
 *   transfer            − out of one warehouse on its day, + into the other on the day received (in between: on the road)
 *   count               ± the difference between what was counted and the system's balance on the day
 *
 * The cost is the weighted average per product (all warehouses): a receipt moves it, everything else leaves at it. No
 * warehouse may go below zero on any day — a document dated back is checked against what follows it too.
 */
class StockService
{
    public function __construct(private CurrencyRates $rates) {}

    /**
     * @param  array{date: string, warehouse_id: int, to_warehouse_id?: ?int, received_date?: ?string, counterparty_id?: ?int, deal_id?: ?int, invoice_id?: ?int, reason?: ?string, note?: ?string}  $h
     * @param  list<array{product_id: int, qty?: mixed, counted_qty?: mixed, price?: mixed, currency?: ?string, note?: ?string}>  $lines
     *
     * @throws ValidationException
     */
    public function post(string $type, array $h, array $lines, ?int $userId): StockDocument
    {
        if (! isset(StockDocument::TYPES[$type])) {
            throw ValidationException::withMessages(['type' => __('Sənəd növü tanınmadı.')]);
        }
        $date = substr((string) $h['date'], 0, 10);
        $wh = (int) $h['warehouse_id'];
        $to = $type === 'transfer' ? (int) ($h['to_warehouse_id'] ?? 0) : null;
        $received = $type === 'transfer' ? (substr((string) ($h['received_date'] ?? ''), 0, 10) ?: $date) : null;
        if ($type === 'transfer' && (! $to || $to === $wh)) {
            throw ValidationException::withMessages(['to_warehouse_id' => __('Transfer başqa anbara olmalıdır.')]);
        }
        if ($received !== null && $received < $date) {
            throw ValidationException::withMessages(['received_date' => __('Qəbul tarixi göndərmə tarixindən əvvəl ola bilməz.')]);
        }
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => __('Ən azı bir məhsul sətri əlavə edin.')]);
        }

        return DB::transaction(function () use ($type, $h, $lines, $date, $wh, $to, $received, $userId) {
            $products = Product::withTrashed()->whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
            $avg = $this->averageCosts($date);
            $rows = [];
            foreach (array_values($lines) as $i => $l) {
                $p = $products[(int) $l['product_id']] ?? null;
                if (! $p) {
                    throw ValidationException::withMessages(["lines.$i.product_id" => __(':n-ci sətir: məhsulu seçin.', ['n' => $i + 1])]);
                }
                $row = ['product' => $p, 'note' => $l['note'] ?? null, 'system_qty' => null, 'counted_qty' => null, 'price' => null, 'currency' => null, 'rate' => null];
                if ($type === 'count') {
                    if (($l['counted_qty'] ?? '') === '' || $l['counted_qty'] === null) {
                        continue;   // not counted: left as it is
                    }
                    $counted = round((float) $l['counted_qty'], 3);
                    if ($counted < 0) {
                        throw ValidationException::withMessages(["lines.$i.counted_qty" => __(':p: sayılan miqdar mənfi ola bilməz.', ['p' => $p->label()])]);
                    }
                    $system = $this->onHand($wh, $p->id, $date);
                    $row += ['qty' => round($counted - $system, 3)];
                    $row['system_qty'] = $system;
                    $row['counted_qty'] = $counted;
                    $row['unit_cost'] = $avg[$p->id] ?? null;
                } else {
                    $qty = round((float) ($l['qty'] ?? 0), 3);
                    if ($qty <= 0) {
                        throw ValidationException::withMessages(["lines.$i.qty" => __(':p: miqdar 0-dan böyük olmalıdır.', ['p' => $p->label()])]);
                    }
                    $row['qty'] = $qty;
                    if (in_array($type, ['receipt', 'opening'], true)) {
                        $cur = strtoupper((string) ($l['currency'] ?? 'AZN')) ?: 'AZN';
                        $price = round((float) ($l['price'] ?? 0), 4);
                        if ($price < 0) {
                            throw ValidationException::withMessages(["lines.$i.price" => __(':p: qiymət mənfi ola bilməz.', ['p' => $p->label()])]);
                        }
                        try {
                            $rate = $cur === 'AZN' ? 1.0 : $this->rates->rate($cur, $date);
                        } catch (RateUnavailable $e) {
                            throw ValidationException::withMessages(['date' => $e->getMessage()]);
                        }
                        $row = array_merge($row, ['price' => $price, 'currency' => $cur, 'rate' => $rate, 'unit_cost' => round($price * $rate, 4)]);
                    } else {
                        $row['unit_cost'] = $avg[$p->id] ?? null;
                    }
                }
                $rows[] = $row;
            }
            if (! $rows) {
                throw ValidationException::withMessages(['lines' => __('Sayılan miqdar yazılmayıb.')]);
            }

            $doc = StockDocument::create([
                'doc_no' => $this->number($type, $date), 'type' => $type, 'date' => $date, 'warehouse_id' => $wh, 'to_warehouse_id' => $to, 'received_date' => $received,
                'counterparty_id' => $h['counterparty_id'] ?? null, 'deal_id' => $h['deal_id'] ?? null, 'invoice_id' => $h['invoice_id'] ?? null,
                'reason' => $h['reason'] ?? null, 'note' => $h['note'] ?? null, 'created_by' => $userId,
                'total_qty' => round(array_sum(array_map(fn ($r) => abs($r['qty']), $rows)), 3),
                'total_cost' => round(array_sum(array_map(fn ($r) => abs($r['qty']) * (float) ($r['unit_cost'] ?? 0), $rows)), 2),
            ]);
            $sign = StockDocument::TYPES[$type][2];
            foreach ($rows as $n => $r) {
                $line = $doc->lines()->create(['row_no' => $n + 1, 'product_id' => $r['product']->id, 'qty' => $r['qty'], 'system_qty' => $r['system_qty'],
                    'counted_qty' => $r['counted_qty'], 'price' => $r['price'], 'currency' => $r['currency'], 'rate' => $r['rate'], 'unit_cost' => $r['unit_cost'], 'note' => $r['note']]);
                $move = fn (int $w, string $d, float $q, ?float $cost = null) => abs($q) < 0.0005 ? null : StockMovement::create([
                    'stock_document_id' => $doc->id, 'stock_document_line_id' => $line->id, 'date' => $d, 'warehouse_id' => $w, 'product_id' => $r['product']->id,
                    'qty' => round($q, 3), 'unit_cost' => $cost]);
                match (true) {
                    $type === 'transfer' => [$move($wh, $date, -$r['qty']), $move($to, $received, $r['qty'])],
                    $type === 'count' => $move($wh, $date, $r['qty']),
                    $sign > 0 => $move($wh, $date, $r['qty'], (float) $r['unit_cost']),
                    default => $move($wh, $date, -$r['qty']),
                };
            }
            $this->assertNoNegative($doc->movements()->get());

            return $doc->fresh('lines');
        });
    }

    /** A cancelled document stays (marked), its movements go — refused when that would leave a warehouse below zero. */
    public function cancel(StockDocument $doc, ?int $userId, ?string $reason = null): void
    {
        if ($doc->isCancelled()) {
            throw ValidationException::withMessages(['cancel' => __('Sənəd artıq ləğv edilib.')]);
        }
        DB::transaction(function () use ($doc, $userId, $reason) {
            $moves = $doc->movements()->get();
            $doc->movements()->delete();
            // what came in by it, gone: the warehouse must still cover what went out after
            $this->assertNoNegative($moves->filter(fn ($m) => (float) $m->qty > 0)->map(fn ($m) => tap(clone $m, fn ($c) => $c->qty = -(float) $m->qty)), true);
            $doc->update(['cancelled_at' => now(), 'cancelled_by' => $userId, 'cancel_reason' => $reason]);
        });
    }

    /** The balance of a product in a warehouse at the end of a day. */
    public function onHand(int $warehouseId, int $productId, string $date): float
    {
        return round((float) StockMovement::where('warehouse_id', $warehouseId)->where('product_id', $productId)->where('date', '<=', $date.' 23:59:59')->sum('qty'), 3);
    }

    /**
     * Every product's weighted average cost (AZN) at the end of a day, all warehouses together.
     *
     * @return array<int, float>
     */
    public function averageCosts(string $date, ?array $productIds = null): array
    {
        $q = [];
        $avg = [];
        $moves = StockMovement::where('date', '<=', $date.' 23:59:59')->when($productIds !== null, fn ($w) => $w->whereIn('product_id', $productIds))
            ->orderBy('date')->orderBy('id')->get(['product_id', 'qty', 'unit_cost']);
        foreach ($moves as $m) {
            $p = $m->product_id;
            $qty = (float) $m->qty;
            $have = $q[$p] ?? 0.0;
            if ($qty > 0 && $m->unit_cost !== null) {
                $avg[$p] = $have + $qty > 0.0005 ? (max($have, 0) * ($avg[$p] ?? 0) + $qty * (float) $m->unit_cost) / (max($have, 0) + $qty) : (float) $m->unit_cost;
            }
            $q[$p] = $have + $qty;
        }

        return array_map(fn ($v) => round($v, 4), $avg);
    }

    /**
     * The stock at the end of a day: one row per product (and warehouse, unless all are summed), with its value at the average cost.
     *
     * @return Collection<int, array{product: Product, warehouse_id: ?int, qty: float, cost: float, value: float, low: bool}>
     */
    public function balances(string $date, ?int $warehouseId = null, bool $byWarehouse = true): Collection
    {
        $q = StockMovement::where('date', '<=', $date.' 23:59:59')->when($warehouseId, fn ($w) => $w->where('warehouse_id', $warehouseId))
            ->selectRaw('product_id'.($byWarehouse ? ', warehouse_id' : '').', SUM(qty) as qty')->groupBy('product_id')->when($byWarehouse, fn ($w) => $w->groupBy('warehouse_id'))->get();
        $avg = $this->averageCosts($date);
        $products = Product::withTrashed()->whereIn('id', $q->pluck('product_id'))->get()->keyBy('id');

        return $q->filter(fn ($r) => abs((float) $r->qty) >= 0.0005)->map(function ($r) use ($avg, $products, $byWarehouse) {
            $p = $products[$r->product_id];
            $qty = round((float) $r->qty, 3);
            $cost = $avg[$p->id] ?? 0.0;

            return ['product' => $p, 'warehouse_id' => $byWarehouse ? (int) $r->warehouse_id : null, 'qty' => $qty, 'cost' => $cost, 'value' => round($qty * $cost, 2),
                'low' => $p->min_qty !== null && $qty <= (float) $p->min_qty];
        })->sortBy(fn ($r) => mb_strtolower($r['product']->label()))->values();
    }

    /**
     * A product's card: every movement in date order with the running balance (in its warehouse and in all) and the average then.
     *
     * @return Collection<int, array{m: StockMovement, wh: float, all: float, avg: float}>
     */
    public function card(int $productId, ?int $warehouseId = null): Collection
    {
        $moves = StockMovement::with('document', 'warehouse')->where('product_id', $productId)->orderBy('date')->orderBy('id')->get();
        $wh = [];
        $all = 0.0;
        $avg = 0.0;
        $out = collect();
        foreach ($moves as $m) {
            $qty = (float) $m->qty;
            if ($qty > 0 && $m->unit_cost !== null) {
                $avg = $all + $qty > 0.0005 ? (max($all, 0) * $avg + $qty * (float) $m->unit_cost) / (max($all, 0) + $qty) : (float) $m->unit_cost;
            }
            $all += $qty;
            $wh[$m->warehouse_id] = ($wh[$m->warehouse_id] ?? 0.0) + $qty;
            if ($warehouseId === null || $m->warehouse_id === $warehouseId) {
                $out->push(['m' => $m, 'wh' => round($wh[$m->warehouse_id], 3), 'all' => round($all, 3), 'avg' => round($avg, 4)]);
            }
        }

        return $out;
    }

    /**
     * No warehouse below zero at the end of any day from the movements' day on — the stock as it stands, with them.
     *
     * @param  Collection<int, StockMovement>  $moves  already written (or, $removed, the inflows just taken away as negatives)
     */
    private function assertNoNegative(Collection $moves, bool $removed = false): void
    {
        foreach ($moves->filter(fn ($m) => (float) $m->qty < 0)->groupBy(fn ($m) => $m->warehouse_id.'|'.$m->product_id) as $group) {
            $first = $group->sortBy(fn ($m) => $m->date->toDateString())->first();
            $from = $first->date->toDateString();
            $days = StockMovement::where('warehouse_id', $first->warehouse_id)->where('product_id', $first->product_id)
                ->selectRaw('DATE(date) as d, SUM(qty) as q')->groupBy('d')->orderBy('d')->pluck('q', 'd');
            $run = 0.0;
            foreach ($days as $d => $q) {
                $run += (float) $q;
                if ($d >= $from && $run < -0.0005) {
                    $p = Product::withTrashed()->find($first->product_id);
                    $w = \App\Models\Warehouse::withTrashed()->find($first->warehouse_id);
                    throw ValidationException::withMessages(['lines' => ($removed ? __('Ləğv etmək olmur: ') : '')
                        .__(':p: :w anbarında :d tarixinə qalıq çatmır (:q əskik).', ['p' => $p?->label(), 'w' => $w?->name, 'd' => azdate($d), 'q' => num(-$run, 3)])]);
                }
            }
        }
    }

    private function number(string $type, string $date): string
    {
        $prefix = StockDocument::TYPES[$type][1].'-'.substr($date, 0, 4).'-';
        $max = StockDocument::where('doc_no', 'like', $prefix.'%')->pluck('doc_no')->map(fn ($n) => (int) substr($n, strlen($prefix)))->max() ?? 0;

        return $prefix.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }
}
