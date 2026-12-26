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
        $saleReturns = SaleReturn::lifecycleActive()->with('warehouse', 'customer');
        SalesReportQueryService::applyWarehouseFilterAndStoreScope(
            $saleReturns,
            Auth::user(),
            request()->get('warehouse_id')
        );

        return view('excel.sale-return-report-excel', ['saleReturns' => $saleReturns->get()]);
    }
}
