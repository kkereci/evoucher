<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>E-Voucher</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            text-align: center;
            margin: 0;
            padding: 20px;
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

        .barcode-container {
            margin: 20px auto;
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
    </style>
</head>
<body>
<div style="text-align: center; margin-bottom: 20px;">
    <img src="{{ public_path('images/logo1.png') }}" alt="Logo" style="max-width: 170px;">
</div>
<p><strong>Aplikanti: {{ $voucher->buyername }} </strong></p>
<p><strong>Shërbimi: {{ $voucher->type_description }}</strong></p>

<div class="barcode-container">
    @if(isset($barcodeBase64) && !empty($barcodeBase64))
        <img src="data:image/png;base64,{{ $barcodeBase64 }}" alt="Barcode">
    @elseif(isset($barcodePath))
        <img src="{{ $barcodePath }}" alt="Barcode">
    @else
        <p>No barcode available</p>
    @endif
    <p class="serial-number">{{ $serial }}</p>
</div>

</body>
</html>
