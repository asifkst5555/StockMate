<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "//www.w3.org/TR/html4/strict.dtd">
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html;charset=UTF-8">
    <title>Payment Report</title>
</head>
<body>
<table width="100%" cellspacing="0" cellpadding="8" border="1">
    <thead>
    <tr style="background-color: #f97316; color: #ffffff;">
        <th>Payment Ref</th>
        <th>Sale Ref</th>
        <th>Customer</th>
        <th>Warehouse</th>
        <th>Method</th>
        <th>Amount Applied</th>
        <th>Cash Tendered</th>
        <th>Change Returned</th>
        <th>Outstanding Due</th>
        <th>Status</th>
        <th>Cashier</th>
        <th>Register</th>
        <th>Shift</th>
        <th>Date</th>
    </tr>
    </thead>
    <tbody>
    @foreach($payments as $row)
        <tr>
            <td>{{ $row['payment_reference'] }}</td>
            <td>{{ $row['sale_reference'] }}</td>
            <td>{{ $row['customer_name'] }}</td>
            <td>{{ $row['warehouse_name'] }}</td>
            <td>{{ $row['payment_method_name'] }}</td>
            <td>{{ number_format((float) $row['amount_applied'], 2) }}</td>
            <td>{{ $row['cash_tendered'] !== null ? number_format((float) $row['cash_tendered'], 2) : '—' }}</td>
            <td>{{ number_format((float) $row['change_returned'], 2) }}</td>
            <td>{{ number_format((float) $row['outstanding_due'], 2) }}</td>
            <td>{{ $row['payment_status_label'] }}</td>
            <td>{{ $row['cashier_name'] }}</td>
            <td>{{ $row['register_name'] }}</td>
            <td>{{ $row['shift_reference'] ?? '—' }}</td>
            <td>{{ $row['payment_date'] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</body>
</html>
