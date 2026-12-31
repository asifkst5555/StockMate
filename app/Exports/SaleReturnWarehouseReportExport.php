<?php

namespace App\Exports;

use App\Models\SaleReturn;
use App\Services\Reporting\SalesReportQueryService;
use Maatwebsite\Excel\Concerns\FromView;
use Illuminate\Support\Facades\Auth;

class SaleReturnWarehouseReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $warehouseId = request()->get('warehouse_id');
        $saleReturns = SaleReturn::lifecycleActive()->with('warehouse', 'customer');
        if (isset($warehouseId) && $warehouseId != 'null') {
            $saleReturns->whereWarehouseId($warehouseId);
        }
        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($saleReturns, Auth::user());

        return view('excel.sale-return-report-excel', ['saleReturns' => $saleReturns->get()]);
    }
}
