<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Counterparty;
use App\Models\Deal;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\StockDocument;
use App\Models\Warehouse;
use App\Rules\TenantExists;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Anbar sənədləri: the list, a new one of each type (a receipt filled from a seller invoice, an issue from a Trade, a count
 * from what the warehouse holds), one document, and its cancelling.
 */
class StockDocumentController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        $this->authorize('warehouse.view');
        $f = $request->validate(['type' => ['nullable', Rule::in(array_keys(StockDocument::TYPES))], 'warehouse_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'q' => ['nullable', 'string', 'max:100']]);
        $docs = StockDocument::with('warehouse', 'toWarehouse', 'counterparty', 'deal')
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['warehouse_id'] ?? null, fn ($q, $v) => $q->where(fn ($o) => $o->where('warehouse_id', $v)->orWhere('to_warehouse_id', $v)))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('date', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('date', '<=', $v.' 23:59:59'))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($o) => $o->where('doc_no', 'like', "%{$v}%")->orWhere('note', 'like', "%{$v}%")))
            ->orderByDesc('date')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('warehouse.documents.index', ['docs' => $docs, 'filters' => $f, 'warehouses' => Warehouse::orderBy('code')->get()]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $this->authorize('warehouse.create');
        $type = array_key_exists((string) $request->query('type'), StockDocument::TYPES) ? $request->query('type') : 'receipt';
        $warehouses = Warehouse::where('is_active', true)->orderBy('code')->get();
        if ($warehouses->isEmpty()) {
            return redirect()->route('warehouse.warehouses.index')->with('error', __('Əvvəlcə anbar əlavə edin.'));
        }
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? $request->query('date') : today()->toDateString();
        $wh = $request->integer('warehouse_id') ?: $warehouses->first()->id;
        $header = ['date' => $date, 'warehouse_id' => $wh, 'counterparty_id' => null, 'deal_id' => null, 'invoice_id' => null, 'note' => null];
        $lines = [];

        // a receipt from a seller invoice: its lines, their products found by the code (or to be added), the price with its logistics share
        if ($type === 'receipt' && ($inv = $request->integer('invoice') ? Invoice::with('items', 'deal')->find($request->integer('invoice')) : null)) {
            $inv->items->each->setRelation('invoice', $inv);
            $header = array_merge($header, ['invoice_id' => $inv->id, 'deal_id' => $inv->deal_id, 'counterparty_id' => $inv->counterparty_id,
                'note' => __('Satıcının fakturası').' № '.$inv->number.($inv->deal ? ' · Sifariş '.$inv->deal->code : '')]);
            foreach ($inv->items as $it) {
                $p = $it->product_code ? Product::where('code', $it->product_code)->first() : Product::whereNull('code')->where('name', $it->description)->first();
                $lines[] = ['product_id' => $p?->id, 'label' => $p?->label(), 'new' => $p ? null : ['code' => $it->product_code, 'name' => $it->description, 'hs' => $it->hs_code, 'uom' => $it->uom],
                    'qty' => (string) (float) $it->quantity, 'price' => (string) round($it->unitPriceLog() ?? (float) $it->unit_price, 4), 'currency' => $inv->currency];
            }
        }
        // an issue for a Trade: to its buyer, the goods of its seller invoices
        if ($type === 'issue' && ($deal = $request->integer('deal') ? Deal::with('invoices.items')->find($request->integer('deal')) : null)) {
            $header = array_merge($header, ['deal_id' => $deal->id, 'counterparty_id' => $deal->counterparty_id, 'note' => 'Sifariş '.$deal->code]);
            foreach ($deal->invoices->where('type', 'supplier')->flatMap->items as $it) {
                if ($p = $it->product_code ? Product::where('code', $it->product_code)->first() : Product::whereNull('code')->where('name', $it->description)->first()) {
                    $lines[] = ['product_id' => $p->id, 'label' => $p->label(), 'new' => null, 'qty' => (string) (float) $it->quantity];
                }
            }
        }
        // a count: what the warehouse holds on the day, each to be counted
        if ($type === 'count') {
            foreach ($this->stock->balances($date, $wh) as $r) {
                $lines[] = ['product_id' => $r['product']->id, 'label' => $r['product']->label(), 'new' => null, 'system' => $r['qty'], 'counted_qty' => ''];
            }
        }

        return view('warehouse.documents.form', [
            'type' => $type, 'header' => $header, 'lines' => $lines, 'warehouses' => $warehouses,
            'products' => Product::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'uom'])->map(fn ($p) => ['id' => $p->id, 'label' => $p->label(), 'uom' => $p->uom])->values(),
            'counterparties' => Counterparty::orderBy('name')->get(['id', 'name']),
            'deals' => Deal::orderByDesc('deal_date')->orderByDesc('id')->limit(300)->get(['id', 'code', 'title']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('warehouse.create');
        $type = (string) $request->input('type');
        $lines = array_values((array) $request->input('lines', []));
        foreach ($lines as $i => $l) {
            foreach (['qty', 'price', 'counted_qty'] as $k) {
                $lines[$i][$k] = isset($l[$k]) && $l[$k] !== '' ? parse_number($l[$k]) : null;
            }
        }
        $request->merge(['lines' => $lines]);
        $h = $request->validate([
            'type' => ['required', Rule::in(array_keys(StockDocument::TYPES))],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'warehouse_id' => ['required', 'integer', TenantExists::in('warehouses')],
            'to_warehouse_id' => ['nullable', 'required_if:type,transfer', 'integer', TenantExists::in('warehouses')],
            'received_date' => ['nullable', 'date', 'before_or_equal:today'],
            'counterparty_id' => ['nullable', 'integer', TenantExists::in('counterparties')],
            'deal_id' => ['nullable', 'integer', TenantExists::in('deals')],
            'invoice_id' => ['nullable', 'integer', TenantExists::in('invoices')],
            'reason' => ['nullable', 'string', 'max:32'],
            'note' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:1000'],
            'lines.*.product_id' => ['nullable', 'integer', TenantExists::in('products')],
            'lines.*.new.name' => ['nullable', 'string', 'max:255'],
            'lines.*.new.code' => ['nullable', 'string', 'max:64'],
            'lines.*.qty' => ['nullable', 'numeric', 'max:999999999'],
            'lines.*.counted_qty' => ['nullable', 'numeric', 'max:999999999'],
            'lines.*.price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.currency' => ['nullable', Rule::in(config('glaust.currencies'))],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
        ], ['lines.required' => __('Ən azı bir məhsul sətri əlavə edin.')], ['date' => __('Tarix'), 'warehouse_id' => __('Anbar'), 'to_warehouse_id' => __('Hansı anbara')]);

        $doc = DB::transaction(function () use ($h, $request) {
            // a line of a seller invoice whose good is not in the catalogue yet: added now
            $lines = array_map(function ($l) {
                if (empty($l['product_id']) && ! empty($l['new']['name'])) {
                    $l['product_id'] = Product::forLine($l['new']['code'] ?? null, $l['new']['name'], $l['new']['hs'] ?? null, $l['new']['uom'] ?? null)->id;
                }

                return $l;
            }, $h['lines']);

            return $this->stock->post($h['type'], $h, array_values(array_filter($lines, fn ($l) => ! empty($l['product_id']))), $request->user()->id);
        });

        return redirect()->route('warehouse.documents.show', $doc)->with('success', $doc->typeLabel().' '.$doc->doc_no.__(' yazıldı.'));
    }

    public function show(StockDocument $document): View
    {
        $this->authorize('warehouse.view');
        $document->load('lines.product', 'warehouse', 'toWarehouse', 'counterparty', 'deal', 'invoice', 'creator');

        return view('warehouse.documents.show', ['doc' => $document]);
    }

    public function cancel(Request $request, StockDocument $document): RedirectResponse
    {
        $this->authorize('warehouse.delete');
        $reason = mb_substr(trim((string) $request->input('reason')), 0, 255) ?: null;
        $this->stock->cancel($document, $request->user()->id, $reason);

        return back()->with('success', $document->doc_no.__(' ləğv edildi — onun hərəkətləri qalıqlardan çıxdı.'));
    }
}
