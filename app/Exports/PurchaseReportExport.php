<?php

namespace App\Exports;

use App\Models\Purchase;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromView;

class PurchaseReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $startDate = SalesReportQueryService::normalizeDate(request()->get('start_date'));
        $endDate = SalesReportQueryService::normalizeDate(request()->get('end_date'));

        $query = Purchase::lifecycleActive()->with(['purchaseItems', 'warehouse', 'supplier']);
        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($query, Auth::user());

        if ($startDate && $endDate) {
            $query->whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate);
        }

        return view('excel.all-purchase-report-excel', ['purchases' => $query->get()]);
    }
}
