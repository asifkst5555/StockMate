<?php

namespace App\Exports;

use App\Models\PurchaseReturn;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromView;

class PurchaseReturnWarehouseReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $query = PurchaseReturn::lifecycleActive()->with('warehouse', 'supplier');
        SalesReportQueryService::applyWarehouseFilterAndStoreScope(
            $query,
            Auth::user(),
            request()->get('warehouse_id')
        );
        if ($supplierId = SalesReportQueryService::normalizeFilterValue(request()->get('supplier_id'))) {
            $query->whereSupplierId((int) $supplierId);
        }

        return view('excel.purchase-return-report-excel', ['purchaseReturns' => $query->get()]);
    }
}
