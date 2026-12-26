<?php

namespace App\Exports;

use App\Models\Sale;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromView;

class SalesWarehouseReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $query = Sale::lifecycleActive()->with('warehouse', 'customer');
        SalesReportQueryService::applyWarehouseFilterAndStoreScope(
            $query,
            Auth::user(),
            request()->get('warehouse_id')
        );
        $sales = $query->get();

        return view('excel.sale-report-excel', ['sales' => $sales]);
    }
}
