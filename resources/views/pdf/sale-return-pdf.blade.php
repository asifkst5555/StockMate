<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "//www.w3.org/TR/html4/strict.dtd">
<html lang="en">

<head>
    <meta http-equiv="Content-Type" content="text/html;charset=UTF-8">
    <title>{{ __('messages.sale_return_pdf') }}</title>
    <style>
        body {
            font-family: 'Arial-unicode-ms';
            font-size: 14px;
            color: #333;
            margin: 0px;
        }

        .icon-style {
            font-family: DejaVu Sans, sans-serif !important;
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

<body>
    <div>

        <table width="100%">
            <tr>
                <td width="35%" style="line-height: 1; vertical-align: top; padding: 0px;margin: 0px;">
                    <img src="{{ $companyLogo }}" alt="Company Logo" width="80px" style="margin: 0px;padding: 0px;">
                </td>
                <td align="center" style="vertical-align: top;">
                    <h2 style="color: dodgerblue; margin:0; padding:0; line-height:1.2;">
                        {{ $saleReturn->reference_code }}
                    </h2>
                </td>
                <td width="35%" style="line-height: 1; vertical-align: top;">
                    <table style="width: 100%; border-spacing: 0; border-collapse: collapse;">
                        <tr>
                            <td class="fw-bold vi-bold-text" style="font-weight: bold; padding: 0px;">
                                {{ __('messages.pdf.date') }}:
                            </td>
                            <td class="fw-light vi-light-text" style="padding: 0px;">
                                {{ \Carbon\Carbon::parse($saleReturn->created_at)->format('Y-m-d') }}
                            </td>
                        </tr>
                        <tr>
                            <td class="fw-bold vi-bold-text" style="font-weight: bold; padding:0px;">
                                {{ __('messages.pdf.number') }}:
                            </td>
                            <td class="fw-light vi-light-text" style="padding: 0px;">
                                {{ $saleReturn->reference_code }}
                            </td>
                        </tr>
                        <!-- <tr>
                            <td class="fw-bold vi-bold-text" style="font-weight: bold; padding:0px;">
                                {{ __('messages.pdf.payment_status') }}:
                            </td>
                            <td class="fw-light vi-light-text 
                                {{ $saleReturn->payment_status == \App\Models\Sale::PAID ? 'text-success' : 
                                ($saleReturn->payment_status == \App\Models\Sale::PARTIAL_PAID ? 'text-warning' : 'text-danger') }}"
                                style="padding: 0px;">

                                {{ $saleReturn->payment_status == \App\Models\Sale::PAID ? __('messages.pdf.paid') : 
                                ($saleReturn->payment_status == \App\Models\Sale::PARTIAL_PAID ? __('messages.pdf.partial') : __('messages.pdf.unpaid')) }}
                            </td>
                        </tr> -->
                    </table>
                </td>
            </tr>
        </table>

        <!-- Customer & Company Info -->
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
                                    <b>{{ __('messages.pdf.name') }}:</b>
                                    {{ $saleReturn->customer->name ?? 'N/A' }}<br>
                                    <b>{{ __('messages.pdf.phone') }}:</b>
                                    {{ $saleReturn->customer->phone ?? 'N/A' }}<br>
                                    <b>{{ __('messages.pdf.address') }}:</b>
                                    {{ $saleReturn->customer->address ?? '' }}
                                    {{ $saleReturn->customer->city ?? '' }}
                                    {{ $saleReturn->customer->country ?? '' }}<br>
                                    <b>{{ __('messages.pdf.email') }}:</b> {{ $saleReturn->customer->email ?? '' }}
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

        <!-- Returned Products Table -->
        <table class="table" style="width:100%; margin-top: 40px;">
            <thead>
                <tr>
                    <th style="text-align: left">{{ __('messages.pdf.product') }}</th>
                    <th class="text-center">{{ __('messages.pdf.unit_price') }}</th>
                    <th style="width:10%" class="text-center">{{ __('messages.pdf.quantity') }}</th>
                    <th style="width:12%" class="text-center">{{ __('messages.heading_discount') }}</th>
                    <th style="width:12%" class="text-center">{{ __('messages.pdf.tax') }}</th>
                    <th style="width:18%" class="number-align">{{ __('messages.heading_total') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($saleReturn->saleReturnItems as $returnItem)
                    <tr>
                        <td>{{ $returnItem->product->name }} ({{ $returnItem->product->code }})</td>
                        <td class="icon-style text-center">
                            {{ currencyAlignment(number_format((float) $returnItem->net_unit_price, 2)) }}</td>
                        <td class="text-center">{{ $returnItem->quantity }}</td>
                        <td class="icon-style text-center">
                            {{ currencyAlignment(number_format((float) $returnItem->discount_amount, 2)) }}</td>
                        <td class="icon-style text-center">
                            {{ currencyAlignment(number_format((float) $returnItem->tax_amount, 2)) }}
                        </td>
                        <td class="icon-style align-right">
                            {{ currencyAlignment(number_format((float) $returnItem->sub_total, 2)) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <!-- Summary -->
        @php
            $retPaid = (float) ($saleReturn->paid_amount ?? 0);
            if ($retPaid <= 0 && (int) ($saleReturn->payment_status ?? 0) === \App\Models\SaleReturn::PAID) {
                $retPaid = (float) ($saleReturn->grand_total ?? 0);
            }
            $retDue = max(0.0, (float) ($saleReturn->grand_total ?? 0) - $retPaid);
            $retMethod = $saleReturn->relationLoaded('refundPaymentMethod') && $saleReturn->refundPaymentMethod
                ? $saleReturn->refundPaymentMethod->name
                : (((int) $saleReturn->payment_type === \App\Models\SaleReturn::CASH || ! $saleReturn->payment_type) ? 'Cash' : 'Other');
        @endphp
        <table class="table" style="width: 40%;float: right;">
            <tbody>
                <tr class="border">
                    <td class="border"><strong>{{ __('messages.pdf.order_tax') }}:</strong></td>
                    <td class="number-align icon-style border">
                        {{ currencyAlignment(number_format((float) $saleReturn->tax_amount, 2)) }}
                    </td>
                </tr>
                <tr class="border">
                    <td class="border"><strong>{{ __('messages.pdf.discount') }}:</strong></td>
                    <td class="number-align icon-style border">
                        {{ currencyAlignment(number_format((float) $saleReturn->discount, 2)) }}
                    </td>
                </tr>
                <tr class="border">
                    <td class="border"><strong>{{ __('messages.pdf.shipping') }}:</strong></td>
                    <td class="number-align icon-style border">
                        {{ currencyAlignment(number_format((float) $saleReturn->shipping, 2)) }}
                    </td>
                </tr>
                <tr>
                    <td><strong>{{ __('messages.pdf.total') }}:</strong></td>
                    <td class="number-align icon-style">
                        <b>{{ currencyAlignment(number_format((float) $saleReturn->grand_total, 2)) }}</b>
                    </td>
                </tr>
                <tr class="border">
                    <td class="border"><strong>Refund Method:</strong></td>
                    <td class="number-align border">{{ $retMethod }}</td>
                </tr>
                <tr class="border">
                    <td class="border"><strong>Refund Paid:</strong></td>
                    <td class="number-align icon-style border">
                        {{ currencyAlignment(number_format($retPaid, 2)) }}
                    </td>
                </tr>
                @if($retDue > 0)
                <tr class="border">
                    <td class="border"><strong>Balance Due:</strong></td>
                    <td class="number-align icon-style border text-danger">
                        {{ currencyAlignment(number_format($retDue, 2)) }}
                    </td>
                </tr>
                @endif
            </tbody>
        </table>

        <!-- Notes -->
        @if ($saleReturn->note)
            <div
                style="clear: both; margin-top: 30px; padding: 10px 20px; border-left: 3px solid dodgerblue; background: #f8f8f8;">
                <b>{{ __('messages.pdf.notes') }}:</b><br>
                {{ $saleReturn->note }}
            </div>
        @endif

        <div style="clear: both;"></div>
    </div>
</body>

</html>
