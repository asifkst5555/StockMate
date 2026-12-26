<?php

namespace App\Exports;

use App\Services\Reporting\PaymentReportQueryService;
use Maatwebsite\Excel\Concerns\FromView;

class PaymentReportExport implements FromView
{
    public function view(): \Illuminate\Contracts\View\View
    {
        $query = PaymentReportQueryService::buildQuery(request());
        $rows = $query->get();
        $dueMap = PaymentReportQueryService::buildSaleDueMap($rows->pluck('sale_id')->unique()->filter()->all());
        $formatted = $rows->map(fn ($p) => PaymentReportQueryService::formatPaymentRow($p, $dueMap))->values()->all();

        return view('excel.payment-report-excel', ['payments' => $formatted]);
    }
}
