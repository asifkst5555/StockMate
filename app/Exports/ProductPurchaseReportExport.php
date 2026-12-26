<?php

namespace App\Exports;

use App\Models\Purchase;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromView;

class ProductPurchaseReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $productId = request()->get('product_id');

        $query = Purchase::lifecycleActive()->whereHas('purchaseItems', function ($q) use ($productId) {
            $q->where('product_id', '=', $productId);
        })->with(['purchaseItems.product', 'supplier']);
        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($query, Auth::user());
        $purchases = $query->get();

        return view('excel.product-purchases-report-excel', ['purchases' => $purchases, 'productId' => $productId]);
    }
}
