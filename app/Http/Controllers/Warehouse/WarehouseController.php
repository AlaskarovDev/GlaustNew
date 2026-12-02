<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Anbarlar: the company's warehouses on one page — the list with what each holds, and the form. */
class WarehouseController extends Controller
{
    public function index(Request $request, ?Warehouse $editing = null): View
    {
        $this->authorize('warehouse.view');
        $stock = app(\App\Services\StockService::class)->balances(today()->toDateString())->groupBy('warehouse_id');

        return view('warehouse.warehouses', [
            'warehouses' => Warehouse::orderByDesc('is_active')->orderBy('code')->get(),
            'stock' => $stock->map(fn ($rows) => ['items' => $rows->count(), 'value' => round((float) $rows->sum('value'), 2)]),
            'editing' => $editing ?? new Warehouse(['type' => 'main', 'is_active' => true]),
        ]);
    }

    public function edit(Request $request, Warehouse $warehouse): View
    {
        $this->authorize('warehouse.update');

        return $this->index($request, $warehouse);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('warehouse.create');
        Warehouse::create($this->validated($request));

        return redirect()->route('warehouse.warehouses.index')->with('success', __('Anbar əlavə edildi.'));
    }

    public function update(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $this->authorize('warehouse.update');
        $warehouse->update($this->validated($request, $warehouse));

        return redirect()->route('warehouse.warehouses.index')->with('success', __('Anbar yeniləndi.'));
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        $this->authorize('warehouse.delete');
        if (StockMovement::where('warehouse_id', $warehouse->id)->exists()) {
            return back()->with('error', __('Bu anbarda hərəkət var — silinmir; onu deaktiv edin.'));
        }
        $warehouse->delete();

        return back()->with('success', __('Anbar silindi.'));
    }

    private function validated(Request $request, ?Warehouse $w = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:16', Rule::unique('warehouses')->where('company_id', tenant()->id)->ignore($w?->id)],
            'name' => ['required', 'string', 'max:190'],
            'type' => ['required', Rule::in(array_keys(Warehouse::TYPES))],
            'address' => ['nullable', 'string', 'max:255'],
            'responsible' => ['nullable', 'string', 'max:190'],
            'is_active' => ['boolean'],
        ], [], ['code' => __('Kod'), 'name' => __('Ad')]) + ['is_active' => $request->boolean('is_active')];
    }
}
