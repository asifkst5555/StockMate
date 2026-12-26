<?php

namespace App\Exports;

use App\Models\Expense;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\FromView;

class ExpenseWarehouseReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $warehouseId = request()->get('warehouse_id');
        $user = Auth::user();
        $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($user);

        $query = Expense::lifecycleActive()->with('warehouse', 'expenseCategory', 'user');

        if ($warehouseId !== null && $warehouseId !== '' && $warehouseId !== 'null' && $warehouseId !== 'all' && $warehouseId !== 'undefined') {
            if (in_array((string) $warehouseId, ['store_level', 'none'], true)) {
                if ($allowedStoreIds !== null) {
                    $query->whereRaw('1 = 0');
                }
                $query->whereNull('warehouse_id');
            } elseif (is_numeric($warehouseId) && (int) $warehouseId > 0) {
                SalesReportQueryService::assertWarehouseStoreAccess($user, (int) $warehouseId);
                $query->whereWarehouseId((int) $warehouseId);
            }
        }

        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($query, $user);

        $expenses = $query->with([
            'warehouse',
            'expenseCategory',
            'user' => function ($query) {
                $query->withoutGlobalScope('tenant');
            }
        ])->get();

        return view('excel.expense-report-excel', ['expenses' => $expenses]);
    }
}
