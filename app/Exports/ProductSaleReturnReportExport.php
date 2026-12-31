<?php

namespace App\Exports;

use App\Models\SaleReturn;
use App\Services\Reporting\SalesReportQueryService;
use Maatwebsite\Excel\Concerns\FromView;
use Illuminate\Support\Facades\Auth;

class ProductSaleReturnReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $productId = request()->get('product_id');

        $saleReturns = SaleReturn::lifecycleActive()->whereHas('saleReturnItems', function ($q) use ($productId) {
            $q->where('product_id', '=', $productId);
        })->with(['saleReturnItems.product', 'customer']);
        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($saleReturns, Auth::user());

        return view('excel.product-sale-returns-report-excel',
            ['saleReturns' => $saleReturns->get(), 'productId' => $productId]);
    }
}
