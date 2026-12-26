<?php

namespace App\Exports;

use App\Models\Sale;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromView;

class ProductSaleReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $productId = request()->get('product_id');

        $query = Sale::lifecycleActive()->whereHas('saleItems', function ($q) use ($productId) {
            $q->where('product_id', '=', $productId);
        })->with(['saleItems.product', 'customer']);
        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($query, Auth::user());
        $sales = $query->get();

        return view('excel.product-sale-report-excel', ['sales' => $sales, 'productId' => $productId]);
    }
}
