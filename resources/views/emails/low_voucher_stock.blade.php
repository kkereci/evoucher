<!DOCTYPE html>
<html>
<head>
    <title>Low Voucher Stock</title>
</head>
<body>
<h2>Low Stock Vouchers Alert</h2>
<p>The following voucher types are low in stock (below 100 available):</p>

<ul>
    @foreach ($lowStockVouchers as $voucher)
        <li><strong>{{ $voucher['type'] }}</strong>: {{ $voucher['count'] }} remaining</li>
    @endforeach
</ul>

</body>
</html>
