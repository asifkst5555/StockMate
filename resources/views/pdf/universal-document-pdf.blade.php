<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html;charset=UTF-8">
    <title>{{ $doc['title'] ?? 'StockMate Document' }}</title>
    <style>
        body {
            font-family: 'Arial-unicode-ms', freeserif, sans-serif;
            font-size: {{ ($format ?? 'a4') === '58mm' ? '9px' : (($format ?? 'a4') === '80mm' ? '10.5px' : '12px') }};
            color: #17212b;
            margin: 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        thead {
            display: table-header-group;
        }
        tr {
            page-break-inside: avoid;
        }
        .header-bar {
            border-bottom: 2px solid #F97316;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .title-accent {
            color: #F97316;
            font-weight: bold;
            font-size: {{ ($format ?? 'a4') === 'a4' ? '16px' : '12px' }};
        }
        .tbl th, .tbl td {
            border-bottom: 1px solid #e2e8f0;
            padding: {{ ($format ?? 'a4') === 'a4' ? '7px 6px' : '4px 3px' }};
            text-align: left;
            vertical-align: top;
        }
        .tbl th {
            background-color: #f8fafc;
            color: #475569;
        }
        .text-right {
            text-align: right !important;
        }
        .summary-box {
            margin-top: 14px;
            width: {{ ($format ?? 'a4') === 'a4' ? '260px' : '100%' }};
            margin-left: auto;
        }
        .footer {
            margin-top: 18px;
            border-top: 1px dashed #cbd5e1;
            padding-top: 8px;
            font-size: 10px;
            color: #64748b;
        }
    </style>
</head>
<body>
@php
    $store = $doc['store'] ?? [];
    $currency = $store['currency'] ?? '৳';
    $isReport = !empty($doc['columns']) && is_array($doc['rows'] ?? null);
    $showLogo = !array_key_exists('show_logo', $store) || (bool) $store['show_logo'];
    $showAddress = !array_key_exists('show_address', $store) || (bool) $store['show_address'];
    $showContact = !array_key_exists('show_contact', $store) || (bool) $store['show_contact'];
@endphp

@if(!empty($store['header_text']))
    <div style="text-align:center;font-size:10px;color:#475569;margin-bottom:6px;">
        {{ $store['header_text'] }}
    </div>
@endif

<div class="header-bar">
    <table>
        <tr>
            <td>
                @if($showLogo && !empty($store['logo']))
                    <img src="{{ $store['logo'] }}" alt="Logo" style="max-width:72px;max-height:48px;" /><br />
                @endif
                <strong>{{ $store['name'] ?? 'Store' }}</strong><br />
                @if($showAddress && !empty($store['address']))
                    <span>{{ $store['address'] }}</span><br />
                @endif
                @if($showContact && (!empty($store['phone']) || !empty($store['email'])))
                    <span>{{ collect([$store['phone'] ?? null, $store['email'] ?? null])->filter()->implode(' · ') }}</span><br />
                @endif
                @if(!empty($store['website']) || !empty($store['tax_number']))
                    <span style="font-size:10px;color:#64748b;">
                        {{ collect([
                            $store['website'] ?? null,
                            !empty($store['tax_number']) ? ('Tax/VAT: ' . $store['tax_number']) : null,
                        ])->filter()->implode(' · ') }}
                    </span>
                @endif
            </td>
            <td class="text-right">
                <div class="title-accent">{{ $doc['title'] ?? 'DOCUMENT' }}</div>
                @if(!empty($doc['reference']))
                    <div>Ref: {{ $doc['reference'] }}</div>
                @endif
                @if(!empty($doc['date']))
                    <div>Date: {{ $doc['date'] }}</div>
                @endif
                @if(!empty($doc['status']))
                    <div>Status: {{ $doc['status'] }}</div>
                @endif
                @if(!empty($doc['cashier']))
                    <div>Cashier: {{ $doc['cashier'] }}</div>
                @endif
                @if(!empty($doc['register']))
                    <div>Register: {{ $doc['register'] }}</div>
                @endif
            </td>
        </tr>
    </table>
</div>

@if(!empty($doc['party']))
    <div style="background:#f8fafc;border:1px solid #e2e8f0;padding:8px 10px;margin-bottom:12px;">
        <strong>{{ $doc['party']['label'] ?? 'Party' }}:</strong> {{ $doc['party']['name'] ?? '' }}
        @if(!empty($doc['party']['phone'])) · {{ $doc['party']['phone'] }} @endif
        @if(!empty($doc['party']['address'])) <br />{{ $doc['party']['address'] }} @endif
    </div>
@endif

@if($isReport)
    <table class="tbl">
        <thead>
            <tr>
                @foreach($doc['columns'] as $col)
                    <th class="{{ ($col['align'] ?? 'left') === 'right' ? 'text-right' : '' }}">{{ $col['label'] ?? '' }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($doc['rows'] as $row)
                <tr>
                    @foreach($doc['columns'] as $col)
                        <td class="{{ ($col['align'] ?? 'left') === 'right' ? 'text-right' : '' }}">{{ $row[$col['key']] ?? '—' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($doc['columns']) }}" style="text-align:center;">No records found</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@else
    <table class="tbl">
        <thead>
            <tr>
                <th>#</th>
                <th>Item</th>
                <th class="text-right">Qty</th>
                <th class="text-right">Price</th>
                <th class="text-right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse(($doc['items'] ?? []) as $idx => $item)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td>
                        {{ $item['name'] ?? '' }}
                        @if(!empty($item['sku']))
                            <br /><small style="color:#64748b;">{{ $item['sku'] }}</small>
                        @endif
                    </td>
                    <td class="text-right">{{ $item['quantity'] ?? 0 }}</td>
                    <td class="text-right">{{ $currency }}{{ number_format((float)($item['unit_price'] ?? 0), 2) }}</td>
                    <td class="text-right">{{ $currency }}{{ number_format((float)($item['subtotal'] ?? 0), 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" style="text-align:center;">No line items found</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endif

@if(!empty($doc['summary']))
    <table class="summary-box">
        @if(isset($doc['summary']['subtotal']))
            <tr><td>Subtotal</td><td class="text-right">{{ $currency }}{{ number_format((float)$doc['summary']['subtotal'], 2) }}</td></tr>
        @endif
        @if(!empty($doc['summary']['discount']) && (float)$doc['summary']['discount'] > 0)
            <tr><td>Discount</td><td class="text-right">-{{ $currency }}{{ number_format((float)$doc['summary']['discount'], 2) }}</td></tr>
        @endif
        @if(!empty($doc['summary']['tax']) && (float)$doc['summary']['tax'] > 0)
            <tr><td>Tax</td><td class="text-right">{{ $currency }}{{ number_format((float)$doc['summary']['tax'], 2) }}</td></tr>
        @endif
        @if(!empty($doc['summary']['shipping']) && (float)$doc['summary']['shipping'] > 0)
            <tr><td>Shipping</td><td class="text-right">{{ $currency }}{{ number_format((float)$doc['summary']['shipping'], 2) }}</td></tr>
        @endif
        @if(isset($doc['summary']['grandTotal']))
            <tr>
                <td><strong>Grand Total</strong></td>
                <td class="text-right"><strong>{{ $currency }}{{ number_format((float)$doc['summary']['grandTotal'], 2) }}</strong></td>
            </tr>
        @endif
        @if(!empty($doc['payment']))
            @if(!empty($doc['payment']['method_summary']))
                <tr><td>Payment Method</td><td class="text-right">{{ $doc['payment']['method_summary'] }}</td></tr>
            @endif
            @if(isset($doc['payment']['paid']))
                <tr><td>Paid / Applied</td><td class="text-right">{{ $currency }}{{ number_format((float)$doc['payment']['paid'], 2) }}</td></tr>
            @endif
            @if(!empty($doc['payment']['tendered']) && (float)$doc['payment']['tendered'] > 0)
                <tr><td>Cash Received</td><td class="text-right">{{ $currency }}{{ number_format((float)$doc['payment']['tendered'], 2) }}</td></tr>
            @endif
            @if(!empty($doc['payment']['change']) && (float)$doc['payment']['change'] > 0)
                <tr><td>Change Returned</td><td class="text-right">{{ $currency }}{{ number_format((float)$doc['payment']['change'], 2) }}</td></tr>
            @endif
            @if(isset($doc['payment']['due']) && (float)$doc['payment']['due'] > 0)
                <tr><td><strong>Due Amount</strong></td><td class="text-right"><strong>{{ $currency }}{{ number_format((float)$doc['payment']['due'], 2) }}</strong></td></tr>
            @endif
        @endif
    </table>
@endif

@if(!empty($doc['payment']['allocations']) && count($doc['payment']['allocations']) > 1)
    <div style="clear:both; margin-top:12px;">
        <strong>Payment Allocations</strong>
        <table class="tbl" style="margin-top:4px;">
            <thead>
                <tr>
                    <th>Method</th>
                    <th class="text-right">Applied</th>
                    <th class="text-right">Cash Tendered</th>
                    <th class="text-right">Change</th>
                </tr>
            </thead>
            <tbody>
                @foreach($doc['payment']['allocations'] as $alloc)
                    <tr>
                        <td>{{ $alloc['method'] }}</td>
                        <td class="text-right">{{ $currency }}{{ number_format((float)$alloc['applied'], 2) }}</td>
                        <td class="text-right">{{ $alloc['tendered'] !== null ? $currency . number_format((float)$alloc['tendered'], 2) : '—' }}</td>
                        <td class="text-right">{{ $currency }}{{ number_format((float)($alloc['change'] ?? 0), 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

@if(!empty($doc['payment']['denominations']))
    <div style="clear:both; margin-top:10px;">
        <strong>Cash Denomination Breakdown</strong>
        @foreach($doc['payment']['denominations'] as $denomCount)
            @if(!empty($denomCount['items']))
                <table class="tbl" style="margin-top:4px;">
                    <thead>
                        <tr>
                            <th>Denomination</th>
                            <th class="text-right">Qty</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($denomCount['items'] as $dItem)
                            <tr>
                                <td>{{ $dItem['display_label'] ?? $dItem['label'] }}</td>
                                <td class="text-right">{{ $dItem['quantity'] }}</td>
                                <td class="text-right">{{ $currency }}{{ number_format((float)$dItem['subtotal'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @endforeach
    </div>
@endif

@if(!empty($doc['notes']))
    <div style="margin-top:12px;"><strong>Notes:</strong> {{ $doc['notes'] }}</div>
@endif

@if(!empty($store['footer_text']))
    <div style="margin-top:12px;text-align:center;font-size:11px;color:#334155;">{{ $store['footer_text'] }}</div>
@endif

<div class="footer">
    Generated by StockMate
</div>
</body>
</html>
