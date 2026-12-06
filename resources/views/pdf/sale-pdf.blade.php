<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "//www.w3.org/TR/html4/strict.dtd">
<html lang="en">

<head>
    <meta http-equiv="Content-Type" content="text/html;charset=UTF-8">
    <title>{{ __('messages.sale_pdf') }}</title>
    <style>
        body {
            font-family: 'Arial-unicode-ms';
            font-size: 14px;
            color: #333;
            margin: 0px;
        }

        .icon-style {
            font-family: 'Arial-unicode-ms', freeserif, sans-serif !important;
        }

        body.bn-pdf,
        body.bn-pdf th,
        body.bn-pdf td,
        body.bn-pdf b,
        body.bn-pdf strong {
            font-family: freeserif, sans-serif !important;
            font-weight: normal !important;
        }

        .text-center {
            text-align: center;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .table th,
        .table td {
            border-bottom: 1px solid #ccc;
            border-top: 1px solid #ccc;
            border-left: none;
            border-right: none;
            padding: 8px;
            vertical-align: top;
        }

        .table th {
            background: #f3f4f6;
        }

        .logo img {
            max-width: 120px;
            max-height: 70px;
        }

        .mt-20 {
            margin-top: 20px;
        }

        .number-align {
            text-align: right;
        }

        .align-right {
            text-align: right;
        }

        .border {
            border: 0px solid black !important;
        }

        .text-success {
            color: green;
        }

        .text-danger {
            color: red;
        }

        .text-warning {
            color: purple;
        }
    </style>
</head>

<body class="{{ app()->getLocale() === 'bn' ? 'bn-pdf' : '' }}">
    <div>

        <table width="100%">
            <tr>
                <td width="35%" style="line-height: 1; vertical-align: top; padding: 0px;margin: 0px;">
                    @if (!empty($companyLogo))
                        <img src="{{ $companyLogo }}" alt="Company Logo" width="80px" style="margin: 0px;padding: 0px;">
                    @endif
                </td>
                <td align="center" style="vertical-align: top;">
                    <h2 style="color: dodgerblue; margin:0; padding:0; line-height:1.2;">
                        {{ $sale->reference_code }}
                    </h2>
                </td>
                <td width="35%" style="line-height: 1; vertical-align: top;">
                    <table style="width: 100%; border-spacing: 0; border-collapse: collapse;">
                        <tr>
                            <td class="fw-bold vi-bold-text" style="font-weight: bold; padding: 0px;">
                                {{ __('messages.pdf.date') }}:
                            </td>
                            <td class="fw-light vi-light-text" style="padding: 0px;">
                                {{ \Carbon\Carbon::parse($sale->created_at)->format('Y-m-d') }}
                            </td>
                        </tr>
                        <tr>
                            <td class="fw-bold vi-bold-text" style="font-weight: bold; padding:0px;">
                                {{ __('messages.pdf.number') }}:
                            </td>
                            <td class="fw-light vi-light-text" style="padding: 0px;">
                                {{ $sale->reference_code }}
                            </td>
                        </tr>
                        <tr>
                            <td class="fw-bold vi-bold-text" style="font-weight: bold; padding:0px;">
                                {{ __('messages.pdf.payment_status') }}:
                            </td>
                            <td class="fw-light vi-light-text 
                                {{ $sale->payment_status == \App\Models\Sale::PAID ? 'text-success' : 
                                ($sale->payment_status == \App\Models\Sale::PARTIAL_PAID ? 'text-warning' : 'text-danger') }}"
                                style="padding: 0px;">

                                {{ $sale->payment_status == \App\Models\Sale::PAID ? __('messages.pdf.paid') : 
                                ($sale->payment_status == \App\Models\Sale::PARTIAL_PAID ? __('messages.pdf.partial') : __('messages.pdf.unpaid')) }}
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- From / To / Quote Info -->
        <table style="width:100%; margin-top:20px; border-collapse: collapse;">
            <tr>
                <!-- Customer Info -->
                <td style="width:48%; vertical-align: top;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('messages.pdf.customer_info') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <b>{{ __('messages.pdf.name') }}:</b> {{ $sale->customer->name ?? 'N/A' }}<br>
                                    <b>{{ __('messages.pdf.phone') }}:</b> {{ $sale->customer->phone ?? 'N/A' }}<br>
                                    <b>{{ __('messages.pdf.address') }}:</b>
                                    {{ $sale->customer->address ?? '' }}
                                    {{ $sale->customer->city ?? '' }}
                                    {{ $sale->customer->country ?? '' }}<br>
                                    <b>{{ __('messages.pdf.email') }}:</b> {{ $sale->customer->email ?? '' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </td>

                <td style="width:4%"></td> <!-- gap -->

                <!-- Company Info -->
                <td style="width:48%; vertical-align: top;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('messages.pdf.company_info') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <b>{{ getActiveStoreName() }}</b><br>
                                    @if ($taxes->count() > 0)
                                    @foreach ($taxes as $tax)
                                    <p style="margin: 0; padding: 0;">
                                        <b>{{ $tax->name }}</b>
                                        <b>:</b>
                                        <span style="color: grey; padding: 0;">{{ $tax->number }}</span>
                                    </p>
                                    @endforeach
                                    @endif
                                    <b>{{ __('messages.pdf.address') }}:</b>
                                    {{ getSettingValue('store_address') ?? "N/A" }}<br>
                                    <b>{{ __('messages.pdf.phone') }}:</b> {{ getSettingValue('store_phone') ?? "N/A" }}<br>
                                    <b>{{ __('messages.pdf.email') }}:</b> {{ getSettingValue('store_email') ?? "N/A" }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>


        <!-- Products Table -->
        <table class="table" style="width:100%; margin-top: 40px;">
            <thead>
                <tr>
                    <th style="text-align: left">{{ __('messages.pdf.product') }}</th>
                    <th style="width:15%" class="text-center">{{ __('messages.pdf.unit_price') }}</th>
                    <th style="width:8%" class="text-center">{{ __('messages.pdf.quantity') }}</th>
                    <th style="width:15%" class="text-center">{{ __('messages.heading_discount') }}</th>
                    <th style="width:15%" class="text-center">{{ __('messages.pdf.tax') }}</th>
                    <th style="width:15%" class="number-align">{{ __('messages.heading_total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sale->saleItems as $saleItem)
                @php
                    $varName = $saleItem->product?->variationProduct?->variationType?->name;
                    $packVal = $saleItem->product?->pack_size ?? $saleItem->product?->pack_size_value;
                    $packUnit = $saleItem->product?->pack_size_unit;
                    $packLabel = ($packVal !== null && $packVal !== '' && $packUnit)
                        ? rtrim(rtrim(number_format((float) $packVal, 4, '.', ''), '0'), '.') . ' ' . $packUnit
                        : null;
                @endphp
                <tr>
                    <td>
                        <div>{{ $saleItem->product->name }} ({{ $saleItem->product->code }})</div>
                        @if($varName)
                            <div style="font-size: 12px; color: #555;">{{ __('messages.pdf.variation') }}: {{ $varName }}</div>
                        @endif
                        @if($packLabel)
                            <div style="font-size: 11px; color: #777;">{{ $packLabel }}</div>
                        @endif
                    </td>
                    <td class="icon-style text-center">
                        {{ currencyAlignment(number_format((float) $saleItem->net_unit_price, 2)) }}
                    </td>
                    <td class="text-center">{{ $saleItem->quantity }}</td>
                    <td class="icon-style text-center">
                        {{ currencyAlignment(number_format((float) $saleItem->discount_amount, 2)) }}
                    </td>
                    <td class="icon-style text-center">
                        {{ currencyAlignment(number_format((float) $saleItem->tax_amount, 2)) }}
                    </td>
                    <td class="icon-style align-right">
                        {{ currencyAlignment(number_format((float) $saleItem->sub_total, 2)) }}
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>

        <!-- Summary -->
        <table class="table" align="right" style="width: 45%; float:right;">
            <tbody>
                <tr class="border">
                    <td class="border"><strong>{{ __('messages.pdf.order_tax') }}:</strong></td>
                    <td class="number-align icon-style border">
                        {{ currencyAlignment(number_format((float) $sale->tax_amount, 2)) }}
                    </td>
                </tr>
                <tr class="border">
                    <td class="border"><strong>{{ __('messages.pdf.discount') }}:</strong></td>
                    <td class="number-align icon-style border">
                        {{ currencyAlignment(number_format((float) $sale->discount, 2)) }}
                    </td>
                </tr>
                <tr class="border">
                    <td class="border"><strong>{{ __('messages.pdf.shipping') }}:</strong></td>
                    <td class="number-align icon-style border">
                        {{ currencyAlignment(number_format((float) $sale->shipping, 2)) }}
                    </td>
                </tr>
                @if ($sale->payment_status == \App\Models\Sale::PAID)
                <tr class="border">
                    <td class="border"><strong>{{ __('messages.pdf.paid_amount') }}:</strong></td>
                    <td class="number-align icon-style border">
                        {{ currencyAlignment(number_format((float) $sale->payments->sum('amount'), 2)) }}
                    </td>
                </tr>
                @endif
                <tr>
                    <td><strong>{{ __('messages.pdf.total') }}:</strong></td>
                    <td class="number-align icon-style" style="font-size: 15px;">
                        {{ currencyAlignment(number_format((float) $sale->grand_total, 2)) }}
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- Notes -->
        @if ($sale->note)
        <div
            style="clear: both; margin-top: 30px; padding: 10px 20px; border-left: 3px solid dodgerblue; background: #f8f8f8;">
            <b>{{ __('messages.pdf.notes') }}:</b><br>
            {{ $sale->note }}
        </div>
        @endif

        <div style="clear: both;"></div>
    </div>
</body>

</html>