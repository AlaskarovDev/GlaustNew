<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Support\Export\SpreadsheetExporter;
use App\Tables\Column;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Anbar qalıqları: what each warehouse holds at the end of a day, at the average cost — and how much is on the road. */
class StockController extends Controller
{
    public function index(Request $request, StockService $stock): View|Response
    {
        $this->authorize('warehouse.view');
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? $request->query('date') : today()->toDateString();
        $wh = $request->integer('warehouse_id') ?: null;
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $warehouses = Warehouse::orderBy('code')->get()->keyBy('id');
        $rows = $stock->balances($date, $wh)->filter(fn ($r) => $q === '' || str_contains(mb_strtolower($r['product']->label()), $q))
            ->when($request->boolean('low'), fn ($c) => $c->where('low', true))->values();

        if ($request->query('format') === 'xlsx') {
            $this->authorize('warehouse.export');
            $cols = [
                Column::make(__('Anbar'), fn ($r) => $warehouses[$r['warehouse_id']]?->label()),
                Column::make(__('Kod'), fn ($r) => $r['product']->code),
                Column::make(__('Məhsul'), fn ($r) => $r['product']->name),
                Column::make(__('Vahid'), fn ($r) => $r['product']->uom),
                Column::make(__('Qalıq'), 'qty', 'number', total: true),
                Column::make(__('Orta maya (AZN)'), 'cost', 'rate'),
                Column::make(__('Dəyər (AZN)'), 'value', 'money', total: true),
            ];

            return app(SpreadsheetExporter::class)->download(__('Anbar qalıqları'), $cols, $rows, 'anbar-qaliqlari-'.$date.'.xlsx',
                [azdate($date).($wh ? ' · '.$warehouses[$wh]?->label() : '')]);
        }

        return view('warehouse.stock', [
            'rows' => $rows, 'date' => $date, 'warehouseId' => $wh, 'warehouses' => $warehouses, 'q' => $request->query('q', ''),
            'total' => round((float) $rows->sum('value'), 2), 'lowCount' => $rows->where('low', true)->count(),
            'byWarehouse' => $rows->groupBy('warehouse_id')->map(fn ($g) => round((float) $g->sum('value'), 2)),
            'onTheRoad' => \App\Models\StockDocument::where('type', 'transfer')->whereNull('cancelled_at')->where('date', '<=', $date.' 23:59:59')
                ->where('received_date', '>', $date.' 23:59:59')->with('warehouse', 'toWarehouse')->get(),
        ]);
    }
}
