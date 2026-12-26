<?php

namespace App\Exports;

use App\Models\Purchase;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromView;

class PurchasesWarehouseReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $query = Purchase::lifecycleActive()->with('warehouse', 'supplier');
        SalesReportQueryService::applyWarehouseFilterAndStoreScope(
            $query,
            Auth::user(),
            request()->get('warehouse_id')
        );
        if ($supplierId = SalesReportQueryService::normalizeFilterValue(request()->get('supplier_id'))) {
            $query->whereSupplierId((int) $supplierId);
        }

        return view('excel.purchase-report-excel', ['purchases' => $query->get()]);
    }
}
