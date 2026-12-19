<?php

namespace App\Exports;

use App\Models\Sale;
use App\Services\Reporting\SalesReportQueryService;
use Maatwebsite\Excel\Concerns\FromView;

class SaleReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $query = Sale::with(['saleItems', 'warehouse', 'customer', 'payments'])->latest('id');
        SalesReportQueryService::applyFilters($query, request());
        $sales = $query->get();

        return view('excel.all-sale-report-excel', ['sales' => $sales]);
    }
}
