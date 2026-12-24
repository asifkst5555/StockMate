<?php

namespace App\Exports;

use App\Models\Expense;
use Maatwebsite\Excel\Concerns\FromView;

class ExpenseWarehouseReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $warehouseId = request()->get('warehouse_id');

        $query = Expense::lifecycleActive()->with('warehouse', 'expenseCategory', 'user');

        if ($warehouseId !== null && $warehouseId !== '' && $warehouseId !== 'null' && $warehouseId !== 'all') {
            if (in_array((string) $warehouseId, ['store_level', 'none'], true)) {
                $query->whereNull('warehouse_id');
            } elseif (is_numeric($warehouseId) && (int) $warehouseId > 0) {
                $query->whereWarehouseId((int) $warehouseId);
            }
        }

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
