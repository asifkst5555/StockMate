<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "//www.w3.org/TR/html4/strict.dtd">
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html;charset=UTF-8">
    <title> Sale report pdf</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon.ico') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <!-- Fonts -->
    <!-- General CSS Files -->
    <link href="{{ asset('assets/css/bootstrap.min.css') }}" rel="stylesheet" type="text/css"/>
</head>
<body>
<table width="100%" cellspacing="0" cellpadding="10" style="margin-top: 40px;">
    <thead>
    <tr style="background-color: dodgerblue;">
        <th style="width: 200%">{{ __('messages.pdf.date') }}</th>
        <th style="width: 200%">{{ __('messages.pdf.reference') }}</th>
        <th style="width: 300%">{{ __('messages.pdf.customer') }}</th>
        <th style="width: 200%">{{ __('messages.pdf.warehouse') }}</th>
        <th style="width: 200%">Cashier</th>
        <th style="width: 200%">{{ __('messages.pdf.status') }}</th>
        <th style="width: 200%">{{ __('messages.pdf.total') }}</th>
        <th style="width: 300%">{{ __('messages.pdf.received_amount') }}</th>
        <th style="width: 200%">Cash Applied</th>
        <th style="width: 200%">Cash Tendered</th>
        <th style="width: 200%">Change Returned</th>
        <th style="width: 200%">Non-Cash Paid</th>
        <th style="width: 200%">Refunds</th>
        <th style="width: 300%">{{ __('messages.pdf.payment_status') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach($sales  as $sale)
        @php
            $cashApplied = 0;
            $cashTendered = 0;
            $changeReturned = 0;
            $nonCashPaid = 0;
            foreach ($sale->payments as $p) {
                if (($p->lifecycle_state ?? 'posted') === 'reversed' || ($p->entry_type ?? 'payment') === 'reversal') {
                    continue;
                }
                $isCash = $p->paymentMethod ? $p->paymentMethod->isCashMethod() : ((int) $p->payment_type === \App\Models\Sale::CASH);
                if ($isCash) {
                    $cashApplied += (float) ($p->amount ?? 0);
                    $cashTendered += (float) ($p->tendered_amount ?? $p->received_amount ?? $p->amount ?? 0);
                    $changeReturned += (float) ($p->change_amount ?? 0);
                } else {
                    $nonCashPaid += (float) ($p->amount ?? 0);
                }
            }
            $refundSum = 0;
            foreach (($sale->saleReturns ?? []) as $ret) {
                if (in_array((string) ($ret->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                    continue;
                }
                $refundSum += (float) (($ret->paid_amount ?? 0) > 0 ? $ret->paid_amount : ($ret->payment_status == \App\Models\SaleReturn::PAID ? $ret->grand_total : 0));
            }
        @endphp
        <tr align="center">
            <td>{{$sale->date->todatestring()}}</td>
            <td>{{$sale->reference_code}}</td>
            <td>{{$sale->customer ? $sale->customer->name : ''}}</td>
            <td>{{$sale->warehouse ? $sale->warehouse->name : ''}}</td>
            <td>{{$sale->user ? trim(($sale->user->first_name ?? '') . ' ' . ($sale->user->last_name ?? '')) : ''}}</td>
            @if($sale->status == \App\Models\Sale::COMPLETED)
                <td>Completed</td>
            @elseif($sale->status == \App\Models\Sale::PENDING)
                <td>Pending</td>
            @elseif($sale->status == \App\Models\Sale::ORDERED)
                <td>Ordered</td>
            @endif
            <td>{{ round(floatval($sale->grand_total), 2) }}</td>
            <td>{{ round(floatval($sale->payments->sum('amount')), 2) }}</td>
            <td>{{ round($cashApplied, 2) }}</td>
            <td>{{ round($cashTendered, 2) }}</td>
            <td>{{ round($changeReturned, 2) }}</td>
            <td>{{ round($nonCashPaid, 2) }}</td>
            <td>{{ round($refundSum, 2) }}</td>
            @if($sale->payment_status == \App\Models\Sale::PAID)
                <td>paid</td>
            @elseif($sale->payment_status == \App\Models\Sale::UNPAID)
                <td>unpaid</td>
            @elseif($sale->payment_status == \App\Models\Sale::PARTIAL_PAID)
                <td>partial</td>
            @endif
        </tr>
    @endforeach
    </tbody>
</table>
</body>
</html>
