<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>E-Voucher</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            text-align: left;
            margin: 0;
            padding: 0px;
        }

        h1 {
            color: #333;
            font-size: 24px;
            margin-bottom: 20px;
        }

        p {
            font-size: 18px;
            margin-bottom: 10px;
        }

        .info-small {
            font-size: 14px;
            margin-bottom: 8px;
        }

        .barcode-container {
            margin: 20px auto;
            text-align: left;
        }

        img {
            margin-top: 20px;
            max-width: 300px;
            height: auto;
        }

        .serial-number {
            margin-top: 10px;
            font-size: 18px;
            font-weight: bold;
            color: #333;
        }

        .footer {
            margin-top: 30px;
            font-size: 14px;
            color: #888;
        }
        .barcode-container {
            margin: 20px auto;
            text-align: left;
        }

        .barcode-inner {
            display: inline-block;
            text-align: center;
        }

    </style>
</head>
<body>

<p class="info-small"><strong>Blerësi:</strong> {{ $buyername }}</p>
<p class="info-small"><strong>ID Blerjes:</strong> {{ $orderid }}</p>
<p class="info-small"><strong>Shërbimi:</strong> {{ $voucher->type }}</p>

<div class="barcode-container">
    <div class="barcode-inner">
        @if(isset($barcodeBase64) && !empty($barcodeBase64))
            <img src="data:image/png;base64,{{ $barcodeBase64 }}" alt="Barcode">
        @else
            <p style="color:red;">Barcode not available</p>
        @endif
        <p class="serial-number">{{ $serial }}</p>
    </div>
</div>



</body>
</html>
