<?php

namespace App\Services;

use App\Models\CostAllocation;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptLine;
use App\Models\StockDocumentLine;
use App\Models\StockMovement;
use App\Services\Cbar\CurrencyRates;
use App\Services\Cbar\RateUnavailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satınalma: orders, receipts (the goods into a warehouse through a stock document, at price × CBAR of the day) and cost
 * allocations — expense documents taken into the goods' cost at their AZN figure, spread over the chosen receipts' lines by value (AZN), quantity,
 * weight or equally; a line's cost = (its goods in AZN + its share) / its quantity, written to its stock movement too, so the
 * warehouse's average follows. Cancelling takes it all back.
 */
class PurchasingService
{
    public function __construct(private CurrencyRates $rates, private StockService $stock) {}

    /** @param list<array{product_id: int, qty: mixed, price: mixed}> $lines */
    public function createOrder(array $h, array $lines, ?int $userId): PurchaseOrder
    {
        $rows = $this->rows($lines, false);

        return DB::transaction(function () use ($h, $rows, $userId) {
            $o = PurchaseOrder::create(['doc_no' => $this->number(PurchaseOrder::class, 'SS', $h['date']), 'date' => $h['date'], 'expected_date' => $h['expected_date'] ?? null,
                'counterparty_id' => $h['counterparty_id'], 'warehouse_id' => $h['warehouse_id'] ?? null, 'deal_id' => $h['deal_id'] ?? null, 'currency' => $h['currency'],
                'note' => $h['note'] ?? null, 'created_by' => $userId, 'total_amount' => round(array_sum(array_column($rows, 'amount')), 2)]);
            foreach ($rows as $n => $r) {
                $o->lines()->create(['row_no' => $n + 1, 'product_id' => $r['product_id'], 'qty' => $r['qty'], 'price' => $r['price'], 'amount' => $r['amount']]);
            }

            return $o;
        });
    }

    /** @param list<array{product_id: int, qty: mixed, price: mixed, weight_kg?: mixed, purchase_order_line_id?: ?int}> $lines */
    public function createReceipt(array $h, array $lines, ?int $userId): PurchaseReceipt
    {
        $rows = $this->rows($lines, true);
        $cur = $h['currency'];
        try {
            $rate = $cur === 'AZN' ? 1.0 : $this->rates->rate($cur, $h['date']);
        } catch (RateUnavailable $e) {
            throw ValidationException::withMessages(['date' => $e->getMessage()]);
        }
        // not more than is still open on the order line
        if ($ids = array_filter(array_column($rows, 'purchase_order_line_id'))) {
            $orderLines = PurchaseOrderLine::whereIn('id', $ids)->get()->keyBy('id');
            $got = PurchaseReceiptLine::whereIn('purchase_order_line_id', $ids)->whereHas('receipt', fn ($q) => $q->whereNull('cancelled_at'))
                ->selectRaw('purchase_order_line_id, SUM(qty) as q')->groupBy('purchase_order_line_id')->pluck('q', 'purchase_order_line_id');
            foreach ($rows as $i => $r) {
                if (($id = $r['purchase_order_line_id']) && isset($orderLines[$id])) {
                    $open = round((float) $orderLines[$id]->qty - (float) ($got[$id] ?? 0), 3);
                    if ($r['qty'] > $open + 0.0005) {
                        throw ValidationException::withMessages(["lines.$i.qty" => __(':p: sifarişdə qalan :q-dən çox qəbul edilir.', ['p' => Product::find($r['product_id'])?->label(), 'q' => num($open, 3)])]);
                    }
                }
            }
        }

        return DB::transaction(function () use ($h, $rows, $cur, $rate, $userId) {
            $no = $this->number(PurchaseReceipt::class, 'AL', $h['date']);
            $doc = $this->stock->post('receipt', ['date' => $h['date'], 'warehouse_id' => $h['warehouse_id'], 'counterparty_id' => $h['counterparty_id'], 'deal_id' => $h['deal_id'] ?? null,
                'note' => __('Alış qəbulu').' '.$no.(! empty($h['supplier_invoice_no']) ? ' · '.__('faktura').' '.$h['supplier_invoice_no'] : '')],
                array_map(fn ($r) => ['product_id' => $r['product_id'], 'qty' => $r['qty'], 'price' => $r['price'], 'currency' => $cur], $rows), $userId);
            $stockLines = $doc->lines->values();
            $receipt = PurchaseReceipt::create(['doc_no' => $no, 'date' => $h['date'], 'counterparty_id' => $h['counterparty_id'], 'warehouse_id' => $h['warehouse_id'],
                'purchase_order_id' => $h['purchase_order_id'] ?? null, 'deal_id' => $h['deal_id'] ?? null, 'supplier_invoice_no' => $h['supplier_invoice_no'] ?? null,
                'supplier_invoice_date' => $h['supplier_invoice_date'] ?? null, 'currency' => $cur, 'rate' => $rate, 'stock_document_id' => $doc->id, 'note' => $h['note'] ?? null,
                'created_by' => $userId, 'goods_amount' => round(array_sum(array_column($rows, 'amount')), 2),
                'goods_azn' => round(array_sum(array_map(fn ($r) => round($r['amount'] * $rate, 2), $rows)), 2)]);
            foreach ($rows as $n => $r) {
                $azn = round($r['amount'] * $rate, 2);
                $line = $receipt->lines()->create(['row_no' => $n + 1, 'product_id' => $r['product_id'], 'purchase_order_line_id' => $r['purchase_order_line_id'],
                    'stock_document_line_id' => $stockLines[$n]->id ?? null, 'qty' => $r['qty'], 'price' => $r['price'], 'amount' => $r['amount'], 'amount_azn' => $azn,
                    'weight_kg' => $r['weight_kg'], 'unit_cost_azn' => round($azn / $r['qty'], 4)]);
                $this->addExtra($line, 0.0);   // the stock's cost exactly the line's
            }

            return $receipt;
        });
    }

    public function cancelReceipt(PurchaseReceipt $r, ?int $userId, ?string $reason): void
    {
        if ($r->cancelled_at) {
            throw ValidationException::withMessages(['cancel' => __('Qəbul artıq ləğv edilib.')]);
        }
        if ($r->allocations()->whereNull('cancelled_at')->exists()) {
            throw ValidationException::withMessages(['cancel' => __('Bu qəbula maliyyət dağıtımı var — əvvəlcə onu ləğv edin.')]);
        }
        DB::transaction(function () use ($r, $userId, $reason) {
            if ($r->stockDocument && ! $r->stockDocument->isCancelled()) {
                $this->stock->cancel($r->stockDocument, $userId, __('Alış qəbulu ləğv edildi').' '.$r->doc_no);
            }
            $r->update(['cancelled_at' => now(), 'cancel_reason' => $reason]);
        });
    }

    /**
     * The costs are expense documents (Alınan xidmət fakturası, daşınma, gömrük…): each is taken into the goods' cost at its own
     * AZN figure and leaves the MZ while the allocation stands.
     *
     * @param  array{date: string, method: string, note?: ?string}  $h
     * @param  list<int>  $receiptIds
     * @param  list<int>  $expenseIds
     */
    public function allocate(array $h, array $receiptIds, array $expenseIds, ?int $userId): CostAllocation
    {
        $expenses = \App\Models\Expense::whereIn('id', $expenseIds)->get();
        if ($expenses->isEmpty()) {
            throw ValidationException::withMessages(['expenses' => __('Ən azı bir xərc sənədi seçin.')]);
        }
        if ($taken = $expenses->first(fn ($e) => $e->cost_allocation_id)) {
            throw ValidationException::withMessages(['expenses' => __(':d artıq başqa dağıtımdadır.', ['d' => $taken->docLabel()])]);
        }
        if ($noRate = $expenses->first(fn ($e) => $e->amount_azn === null)) {
            throw ValidationException::withMessages(['expenses' => __(':d: CBAR kursu olmadığından AZN dəyəri yoxdur.', ['d' => $noRate->docLabel()])]);
        }
        $costs = $expenses->map(fn ($e) => ['kind' => \App\Models\Expense::ALLOCATION_KIND[$e->doc_type] ?? 'other', 'expense_id' => $e->id,
            'description' => mb_substr($e->docLabel().' · '.$e->description, 0, 255), 'counterparty_id' => $e->counterparty_id,
            'amount' => (float) $e->amount, 'currency' => $e->currency, 'rate' => (float) $e->cbar_rate ?: 1.0, 'amount_azn' => (float) $e->amount_azn])->all();

        $receipts = PurchaseReceipt::with('lines')->whereIn('id', $receiptIds)->whereNull('cancelled_at')->get();
        if ($receipts->isEmpty()) {
            throw ValidationException::withMessages(['receipts' => __('Ən azı bir alış qəbulu seçin.')]);
        }
        $lines = $receipts->flatMap->lines->values();
        $base = $lines->mapWithKeys(fn ($l) => [$l->id => match ($h['method']) {
            'qty' => (float) $l->qty, 'weight' => (float) $l->weight_kg, 'equal' => 1.0, default => (float) $l->amount_azn}])->all();
        if ($h['method'] === 'weight' && $lines->contains(fn ($l) => (float) $l->weight_kg <= 0)) {
            throw ValidationException::withMessages(['method' => __('Çəkiyə görə bölmək üçün qəbulların bütün sətirlərində çəki yazılmalıdır.')]);
        }
        if (array_sum($base) <= 0) {
            throw ValidationException::withMessages(['method' => __('Bölmə əsası sıfırdır — başqa üsul seçin.')]);
        }
        $rows = $costs;
        $total = round(array_sum(array_column($rows, 'amount_azn')), 2);
        $shares = app(\App\Support\Invoices\LogisticsAllocator::class)->split($base, $total);

        return DB::transaction(function () use ($h, $rows, $lines, $base, $shares, $total, $userId) {
            $a = CostAllocation::create(['doc_no' => $this->number(CostAllocation::class, 'XD', $h['date']), 'date' => $h['date'], 'method' => $h['method'],
                'total_azn' => $total, 'note' => $h['note'] ?? null, 'created_by' => $userId]);
            foreach ($rows as $c) {
                $a->costs()->create(['kind' => $c['kind'], 'expense_id' => $c['expense_id'], 'description' => $c['description'], 'counterparty_id' => $c['counterparty_id'],
                    'amount' => $c['amount'], 'currency' => $c['currency'], 'rate' => $c['rate'], 'amount_azn' => $c['amount_azn']]);
                \App\Models\Expense::whereKey($c['expense_id'])->update(['cost_allocation_id' => $a->id]);
            }
            foreach ($lines as $l) {
                $a->lines()->create(['purchase_receipt_line_id' => $l->id, 'base' => round($base[$l->id], 4), 'share_azn' => $shares[$l->id]]);
                $this->addExtra($l, $shares[$l->id]);
            }

            return $a;
        });
    }

    public function cancelAllocation(CostAllocation $a, ?string $reason): void
    {
        if ($a->cancelled_at) {
            throw ValidationException::withMessages(['cancel' => __('Dağıtım artıq ləğv edilib.')]);
        }
        DB::transaction(function () use ($a, $reason) {
            foreach ($a->lines()->with('receiptLine')->get() as $l) {
                $this->addExtra($l->receiptLine, -(float) $l->share_azn);
            }
            \App\Models\Expense::where('cost_allocation_id', $a->id)->update(['cost_allocation_id' => null]);   // back to the MZ
            $a->update(['cancelled_at' => now(), 'cancel_reason' => $reason]);
        });
    }

    /** A receipt line's allocated costs ± a share: its cost, its receipt's and its stock document's figures, its movement's cost. */
    private function addExtra(PurchaseReceiptLine $l, float $share): void
    {
        $extra = round((float) $l->extra_azn + $share, 2);
        $unit = round(((float) $l->amount_azn + $extra) / max((float) $l->qty, 0.0005), 4);
        $l->update(['extra_azn' => $extra, 'unit_cost_azn' => $unit]);
        $r = $l->receipt;
        $r->update(['extra_azn' => round((float) $r->extra_azn + $share, 2)]);
        if ($l->stock_document_line_id && ($sl = StockDocumentLine::find($l->stock_document_line_id))) {
            $sl->update(['unit_cost' => $unit]);
            StockMovement::where('stock_document_line_id', $sl->id)->update(['unit_cost' => $unit]);
            $doc = $sl->document;
            $doc->update(['total_cost' => round($doc->lines()->get()->sum(fn ($x) => abs((float) $x->qty) * (float) $x->unit_cost), 2)]);
        }
    }

    /** @return list<array{product_id: int, qty: float, price: float, amount: float, weight_kg: ?float, purchase_order_line_id: ?int}> */
    private function rows(array $lines, bool $receipt): array
    {
        $rows = [];
        foreach (array_values($lines) as $i => $l) {
            if (empty($l['product_id'])) {
                continue;
            }
            $qty = round((float) ($l['qty'] ?? 0), 3);
            $price = round((float) ($l['price'] ?? 0), 4);
            if ($qty <= 0) {
                throw ValidationException::withMessages(["lines.$i.qty" => __(':n-ci sətir: miqdar 0-dan böyük olmalıdır.', ['n' => $i + 1])]);
            }
            if ($price < 0) {
                throw ValidationException::withMessages(["lines.$i.price" => __(':n-ci sətir: qiymət mənfi ola bilməz.', ['n' => $i + 1])]);
            }
            $rows[] = ['product_id' => (int) $l['product_id'], 'qty' => $qty, 'price' => $price, 'amount' => round($qty * $price, 2),
                'weight_kg' => $receipt && isset($l['weight_kg']) && $l['weight_kg'] !== '' && $l['weight_kg'] !== null ? round((float) $l['weight_kg'], 3) : null,
                'purchase_order_line_id' => $receipt && ! empty($l['purchase_order_line_id']) ? (int) $l['purchase_order_line_id'] : null];
        }
        if (! $rows) {
            throw ValidationException::withMessages(['lines' => __('Ən azı bir məhsul sətri əlavə edin.')]);
        }

        return $rows;
    }

    private function number(string $model, string $prefix, string $date): string
    {
        $p = $prefix.'-'.substr($date, 0, 4).'-';
        $max = $model::where('doc_no', 'like', $p.'%')->pluck('doc_no')->map(fn ($n) => (int) substr($n, strlen($p)))->max() ?? 0;

        return $p.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }
}
