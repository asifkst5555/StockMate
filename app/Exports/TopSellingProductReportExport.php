<?php

namespace App\Exports;

use App\Models\Product;
use App\Services\Reporting\SalesReportQueryService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromView;

class TopSellingProductReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $baseQuery = Product::leftJoin('sale_items', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('sales', 'sales.id', '=', 'sale_items.sale_id');
        SalesReportQueryService::applySaleStoreScopeToJoinedSales($baseQuery, Auth::user());

        if (\Illuminate\Support\Facades\Schema::hasColumn('sales', 'lifecycle_state')) {
            $baseQuery->where(function ($q) {
                $q->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('sales.lifecycle_state');
            });
        }

        if (request()->get('start_date') && request()->get('start_date') != 'null') {
            $startDate = Carbon::parse(request()->get('start_date'))->toDateTimeString();
            $endDate = Carbon::parse(request()->get('end_date'))->toDateTimeString();
            $baseQuery->whereDate('sale_items.created_at', '>=', $startDate)
                ->whereDate('sale_items.created_at', '<=', $endDate);
        }

        $topSelling = $baseQuery
            ->selectRaw('products.*, COALESCE(sum(sale_items.sub_total),0) grand_total')
            ->selectRaw('products.*, COALESCE(sum(sale_items.quantity),0) total_quantity')
            ->groupBy('products.id')
            ->orderBy('total_quantity', 'desc')
            ->latest()
            ->take(10)
            ->get();

        $topSellingProducts = [];
        foreach ($topSelling as $topSelling) {
            if ($topSelling->total_quantity != 0) {
                $topSellingProducts[] = $topSelling->prepareTopSellingReport();
            }
        }

        return view('excel.top-selling-product-report-excel', ['topSellingProducts' => $topSellingProducts]);
    }
}
