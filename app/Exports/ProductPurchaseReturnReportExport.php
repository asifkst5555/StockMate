<?php

namespace App\Exports;

use App\Models\PurchaseReturn;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromView;

class ProductPurchaseReturnReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $productId = request()->get('product_id');

        $query = PurchaseReturn::lifecycleActive()->whereHas('purchaseReturnItems', function ($q) use ($productId) {
            $q->where('product_id', '=', $productId);
        })->with(['purchaseReturnItems.product', 'supplier']);
        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($query, Auth::user());
        $purchaseReturns = $query->get();

        return view('excel.product-purchase-return-report-excel',
            ['purchaseReturns' => $purchaseReturns, 'productId' => $productId]);
    }
}
