<?php

namespace App\Exports;

use App\Models\ManageStock;
use App\Models\Product;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromView;

class StockReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $warehouseId = request()->get('warehouse_id');
        $user = Auth::user();

        $query = ManageStock::with(['product', 'warehouse']);

        if (! empty($warehouseId) && ! in_array(strtolower((string) $warehouseId), ['null', 'undefined', 'all'], true)) {
            $whId = (int) $warehouseId;
            SalesReportQueryService::assertWarehouseStoreAccess($user, $whId);
            $query->where('warehouse_id', $whId);
        }

        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($query, $user, 'warehouse');

        $stocks = $query->get();

        return view('excel.stock-report-excel', [
            'stocks' => $stocks,
            'canViewCost' => Product::canViewProductCost($user),
        ]);
    }
}
