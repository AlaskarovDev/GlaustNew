<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\CostAllocation;
use App\Models\Counterparty;
use App\Models\Deal;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\Warehouse;
use App\Rules\TenantExists;
use App\Services\PurchasingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Satınalma: orders, receipts and cost allocations — lists, forms, documents, cancelling. */
class PurchasingController extends Controller
{
    public function __construct(private PurchasingService $svc) {}

    /* ---------- orders ---------- */

    public function orders(Request $request): View
    {
        $this->authorize('purchasing.view');
        $orders = PurchaseOrder::with('counterparty', 'lines', 'deal')->when($request->integer('counterparty_id'), fn ($q, $v) => $q->where('counterparty_id', $v))
            ->orderByDesc('date')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('purchasing.orders.index', ['orders' => $orders, 'suppliers' => $this->suppliers()]);
    }

    public function createOrder(): View
    {
        $this->authorize('purchasing.create');

        return view('purchasing.orders.form', $this->formData());
    }

    public function storeOrder(Request $request): RedirectResponse
    {
        $this->authorize('purchasing.create');
        $h = $this->validated($request, [
            'date' => ['required', 'date'], 'expected_date' => ['nullable', 'date', 'after_or_equal:date'],
            'counterparty_id' => ['required', 'integer', TenantExists::in('counterparties')], 'warehouse_id' => ['nullable', 'integer', TenantExists::in('warehouses')],
            'deal_id' => ['nullable', 'integer', TenantExists::in('deals')], 'currency' => ['required', Rule::in(config('glaust.currencies'))], 'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $o = $this->svc->createOrder($h, $h['lines'], $request->user()->id);

        return redirect()->route('purchasing.orders.show', $o)->with('success', __('Sifariş :n yaradıldı.', ['n' => $o->doc_no]));
    }

    public function showOrder(PurchaseOrder $order): View
    {
        $this->authorize('purchasing.view');
        $order->load('lines.product', 'counterparty', 'warehouse', 'deal', 'receipts');

        return view('purchasing.orders.show', ['order' => $order, 'got' => $order->receivedByLine(), 'status' => $order->status()]);
    }

    public function closeOrder(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->authorize('purchasing.update');
        if ($request->input('action') === 'cancel') {
            if ($order->receipts()->whereNull('cancelled_at')->exists()) {
                return back()->with('error', __('Sifarişə qəbul var — ləğv edilmir; bağlayın.'));
            }
            $order->update(['cancelled_at' => now(), 'cancel_reason' => mb_substr((string) $request->input('reason'), 0, 255) ?: null]);

            return back()->with('success', __('Sifariş ləğv edildi.'));
        }
        $order->update(['closed_at' => $order->closed_at ? null : now()]);

        return back()->with('success', $order->closed_at ? __('Sifariş bağlandı — qalan miqdar gözlənilmir.') : __('Sifariş yenidən açıldı.'));
    }

    /* ---------- receipts ---------- */

    public function receipts(Request $request): View
    {
        $this->authorize('purchasing.view');
        $receipts = PurchaseReceipt::with('counterparty', 'warehouse', 'order')->when($request->integer('counterparty_id'), fn ($q, $v) => $q->where('counterparty_id', $v))
            ->orderByDesc('date')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('purchasing.receipts.index', ['receipts' => $receipts, 'suppliers' => $this->suppliers()]);
    }

    public function createReceipt(Request $request): View|RedirectResponse
    {
        $this->authorize('purchasing.create');
        if (! Warehouse::where('is_active', true)->exists()) {
            return redirect()->route('warehouse.warehouses.index')->with('error', __('Əvvəlcə anbar əlavə edin.'));
        }
        $data = $this->formData();
        // from an order: what is still open on it
        if ($order = $request->integer('order') ? PurchaseOrder::with('lines.product')->find($request->integer('order')) : null) {
            $got = $order->receivedByLine();
            $data['header'] = ['counterparty_id' => $order->counterparty_id, 'warehouse_id' => $order->warehouse_id, 'deal_id' => $order->deal_id, 'currency' => $order->currency, 'purchase_order_id' => $order->id];
            $data['lines'] = $order->lines->map(fn ($l) => ['product_id' => (string) $l->product_id, 'label' => $l->product?->label(), 'qty' => (string) round((float) $l->qty - ($got[$l->id] ?? 0), 3),
                'price' => (string) (float) $l->price, 'purchase_order_line_id' => $l->id])->filter(fn ($l) => (float) $l['qty'] > 0)->values()->all();
            $data['order'] = $order;
        }

        return view('purchasing.receipts.form', $data);
    }

    public function storeReceipt(Request $request): RedirectResponse
    {
        $this->authorize('purchasing.create');
        $h = $this->validated($request, [
            'date' => ['required', 'date', 'before_or_equal:today'], 'counterparty_id' => ['required', 'integer', TenantExists::in('counterparties')],
            'warehouse_id' => ['required', 'integer', TenantExists::in('warehouses')], 'deal_id' => ['nullable', 'integer', TenantExists::in('deals')],
            'purchase_order_id' => ['nullable', 'integer', TenantExists::plain('purchase_orders')], 'currency' => ['required', Rule::in(config('glaust.currencies'))],
            'supplier_invoice_no' => ['nullable', 'string', 'max:64'], 'supplier_invoice_date' => ['nullable', 'date'], 'note' => ['nullable', 'string', 'max:2000'],
            'lines.*.weight_kg' => ['nullable', 'numeric', 'min:0'], 'lines.*.purchase_order_line_id' => ['nullable', 'integer'],
        ]);
        $r = $this->svc->createReceipt($h, $h['lines'], $request->user()->id);

        return redirect()->route('purchasing.receipts.show', $r)->with('success', __('Alış qəbulu :n yazıldı — mal anbara daxil oldu.', ['n' => $r->doc_no]));
    }

    public function showReceipt(PurchaseReceipt $receipt): View
    {
        $this->authorize('purchasing.view');
        $receipt->load('lines.product', 'counterparty', 'warehouse', 'order', 'deal', 'stockDocument');
        $shares = \App\Models\CostAllocationLine::with('allocation.costs')->whereIn('purchase_receipt_line_id', $receipt->lines->pluck('id'))->get();

        return view('purchasing.receipts.show', ['r' => $receipt, 'shares' => $shares,
            'allocations' => $receipt->allocations()->with('costs')->get()]);
    }

    public function cancelReceipt(Request $request, PurchaseReceipt $receipt): RedirectResponse
    {
        $this->authorize('purchasing.delete');
        $this->svc->cancelReceipt($receipt, $request->user()->id, mb_substr((string) $request->input('reason'), 0, 255) ?: null);

        return back()->with('success', $receipt->doc_no.__(' ləğv edildi — mal anbardan çıxdı.'));
    }

    /* ---------- cost allocations ---------- */

    public function allocations(): View
    {
        $this->authorize('purchasing.view');

        return view('purchasing.allocations.index', ['allocations' => CostAllocation::with('costs', 'lines.receiptLine.receipt')->orderByDesc('date')->orderByDesc('id')->paginate(30)]);
    }

    public function createAllocation(Request $request): View
    {
        $this->authorize('purchasing.create');
        $receipts = PurchaseReceipt::with('lines.product', 'counterparty')->whereNull('cancelled_at')->orderByDesc('date')->orderByDesc('id')->limit(200)->get();

        return view('purchasing.allocations.form', [
            'receipts' => $receipts->map(fn ($r) => ['id' => $r->id, 'label' => azdate($r->date).' · '.$r->label(), 'lines' => $r->lines->map(fn ($l) => ['id' => $l->id,
                'product' => $l->product?->label(), 'qty' => (float) $l->qty, 'value' => (float) $l->amount_azn, 'weight' => (float) $l->weight_kg, 'extra' => (float) $l->extra_azn])->values()])->values(),
            'selected' => array_values(array_filter([(string) $request->integer('receipt')])),
            // the cost documents not yet in an allocation — Alınan xidmət fakturası, daşınma, gömrük…
            'expenses' => \App\Models\Expense::with('counterparty')->whereNull('cost_allocation_id')->whereNotNull('amount_azn')
                ->orderByDesc('expense_date')->orderByDesc('id')->limit(400)->get()
                ->map(fn ($e) => ['id' => $e->id, 'doc' => $e->docLabel(), 'date' => azdate($e->expense_date), 'party' => $e->counterparty?->name, 'text' => $e->description,
                    'amount' => money($e->amount, $e->currency), 'azn' => (float) $e->amount_azn])->values(),
            'pickedExpenses' => array_values(array_filter([(string) $request->integer('expense')])),
        ]);
    }

    public function storeAllocation(Request $request): RedirectResponse
    {
        $this->authorize('purchasing.create');
        $d = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'], 'method' => ['required', Rule::in(array_keys(CostAllocation::METHODS))], 'note' => ['nullable', 'string', 'max:2000'],
            'receipts' => ['required', 'array', 'min:1'], 'receipts.*' => ['integer', TenantExists::plain('purchase_receipts')],
            'expenses' => ['required', 'array', 'min:1'], 'expenses.*' => ['integer', TenantExists::in('expenses')],
        ], ['receipts.required' => __('Ən azı bir alış qəbulu seçin.'), 'expenses.required' => __('Ən azı bir xərc sənədi seçin.')]);
        $a = $this->svc->allocate($d, array_map('intval', $d['receipts']), array_map('intval', $d['expenses']), $request->user()->id);

        return redirect()->route('purchasing.allocations.show', $a)->with('success', __('Maliyyət dağıtımı :n: :t mallara bölündü.', ['n' => $a->doc_no, 't' => money($a->total_azn)]));
    }

    public function showAllocation(CostAllocation $allocation): View
    {
        $this->authorize('purchasing.view');
        $allocation->load('costs.counterparty', 'costs.expense', 'lines.receiptLine.product', 'lines.receiptLine.receipt');

        return view('purchasing.allocations.show', ['a' => $allocation]);
    }

    public function cancelAllocation(Request $request, CostAllocation $allocation): RedirectResponse
    {
        $this->authorize('purchasing.delete');
        $this->svc->cancelAllocation($allocation, mb_substr((string) $request->input('reason'), 0, 255) ?: null);

        return back()->with('success', $allocation->doc_no.__(' ləğv edildi — mallarin mayası geri qaytarıldı.'));
    }

    /* ---------- helpers ---------- */

    private function suppliers()
    {
        return Counterparty::whereIn('type', ['supplier', 'both'])->orderBy('name')->get(['id', 'name']);
    }

    private function formData(): array
    {
        return [
            'header' => ['currency' => 'EUR'], 'lines' => [], 'order' => null,
            'suppliers' => Counterparty::orderBy('name')->get(['id', 'name']),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(),
            'deals' => Deal::orderByDesc('deal_date')->orderByDesc('id')->limit(300)->get(['id', 'code', 'title']),
            'products' => Product::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'uom'])->map(fn ($p) => ['id' => $p->id, 'label' => $p->label()])->values(),
        ];
    }

    /** The header rules + the lines (numbers typed as 1 234,56). */
    private function validated(Request $request, array $rules): array
    {
        $lines = array_values((array) $request->input('lines', []));
        foreach ($lines as $i => $l) {
            foreach (['qty', 'price', 'weight_kg'] as $k) {
                $lines[$i][$k] = isset($l[$k]) && $l[$k] !== '' ? parse_number($l[$k]) : null;
            }
        }
        $request->merge(['lines' => $lines]);

        return $request->validate($rules + [
            'lines' => ['required', 'array', 'min:1', 'max:1000'], 'lines.*.product_id' => ['nullable', 'integer', TenantExists::in('products')],
            'lines.*.qty' => ['nullable', 'numeric', 'max:999999999'], 'lines.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ], ['lines.required' => __('Ən azı bir məhsul sətri əlavə edin.')], ['date' => __('Tarix'), 'counterparty_id' => __('Satıcı'), 'warehouse_id' => __('Anbar')]);
    }
}
