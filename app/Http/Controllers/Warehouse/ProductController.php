<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Məhsullar: the goods catalogue (a seller invoice's lines add to it) and each good's card. */
class ProductController extends Controller
{
    public function __construct(private StockService $stock) {}

    public function index(Request $request): View
    {
        $this->authorize('warehouse.view');
        $q = trim((string) $request->query('q', ''));
        $products = Product::when($q !== '', fn ($w) => $w->where(fn ($o) => $o->where('code', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")->orWhere('hs_code', 'like', "%{$q}%")))
            ->orderByDesc('is_active')->orderBy('name')->paginate(50)->withQueryString();
        $onHand = StockMovement::whereIn('product_id', $products->pluck('id'))->selectRaw('product_id, SUM(qty) as q')->groupBy('product_id')->pluck('q', 'product_id');

        return view('warehouse.products.index', ['products' => $products, 'onHand' => $onHand, 'q' => $q]);
    }

    public function create(): View
    {
        $this->authorize('warehouse.create');

        return view('warehouse.products.form', ['product' => new Product(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('warehouse.create');
        $p = Product::create($this->validated($request));

        return redirect()->route('warehouse.products.show', $p)->with('success', __('Məhsul əlavə edildi.'));
    }

    public function show(Request $request, Product $product): View
    {
        $this->authorize('warehouse.view');
        $wh = $request->integer('warehouse_id') ?: null;

        return view('warehouse.products.show', [
            'product' => $product, 'card' => $this->stock->card($product->id, $wh), 'warehouseId' => $wh,
            'warehouses' => Warehouse::orderBy('code')->get(),
            'byWarehouse' => $this->stock->balances(today()->toDateString())->where('product.id', $product->id)->values(),
        ]);
    }

    public function edit(Product $product): View
    {
        $this->authorize('warehouse.update');

        return view('warehouse.products.form', ['product' => $product]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->authorize('warehouse.update');
        $product->update($this->validated($request, $product));

        return redirect()->route('warehouse.products.show', $product)->with('success', __('Məhsul yeniləndi.'));
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('warehouse.delete');
        if (StockMovement::where('product_id', $product->id)->exists()) {
            return back()->with('error', __('Bu məhsulun hərəkəti var — silinmir; onu deaktiv edin.'));
        }
        $product->delete();

        return redirect()->route('warehouse.products.index')->with('success', __('Məhsul silindi.'));
    }

    private function validated(Request $request, ?Product $p = null): array
    {
        $request->merge(['min_qty' => $request->filled('min_qty') ? parse_number($request->input('min_qty')) : null]);

        return $request->validate([
            'code' => ['nullable', 'string', 'max:64', Rule::unique('products')->where('company_id', tenant()->id)->whereNull('deleted_at')->ignore($p?->id)],
            'name' => ['required', 'string', 'max:255'],
            'hs_code' => ['nullable', 'string', 'max:20'],
            'uom' => ['nullable', 'string', 'max:16'],
            'min_qty' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['code.unique' => __('Bu kodla məhsul var.')], ['code' => __('Kod'), 'name' => __('Ad')]) + ['is_active' => $request->boolean('is_active', true)];
    }
}
