<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "//www.w3.org/TR/html4/strict.dtd">
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html;charset=UTF-8">
    <title> Sale return report pdf</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon.ico') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <!-- Fonts -->
    <!-- General CSS Files -->
    <link href="{{ asset('assets/css/bootstrap.min.css') }}" rel="stylesheet" type="text/css"/>
</head>
<body>
@php
    $showCost = $canViewCost ?? \App\Models\Product::canViewProductCost(auth()->user());
@endphp
<table width="100%" cellspacing="0" cellpadding="10" style="margin-top: 40px;">
    <thead>
    <tr style="background-color: dodgerblue;">
        <th style="width: 200%">{{ __('messages.pdf.warehouse') }}</th>
        <th style="width: 200%">{{ __('messages.pdf.code') }}</th>
        <th style="width: 300%">{{ __('messages.pdf.name') }}</th>
        @if($showCost)
        <th style="width: 200%">{{ __('messages.pdf.cost') }}</th>
        @endif
        <th style="width: 200%">{{ __('messages.pdf.price') }}</th>
        <th style="width: 250%">{{ __('messages.pdf.current_stock') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach($stocks  as $stock)
        <tr align="center">
            <td>{{ \App\Exports\UniversalReportDataSheet::neutralizeFormula((string) ($stock->warehouse?->name ?? '')) }}</td>
            <td>{{ \App\Exports\UniversalReportDataSheet::neutralizeFormula((string) ($stock->product?->code ?? '')) }}</td>
            <td>{{ \App\Exports\UniversalReportDataSheet::neutralizeFormula((string) ($stock->product?->name ?? '')) }}</td>
            @if($showCost)
            <td>{{ round(floatval($stock->product?->product_cost ?? 0), 2) }}</td>
            @endif
            <td>{{ round(floatval($stock->product?->product_price ?? 0), 2) }}</td>
            <td>{{ $stock->quantity }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</body>
</html>
