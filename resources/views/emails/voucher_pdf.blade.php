<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Vouchers</title>
    <style>
        @page {
            margin: 0;
            padding: 0;
        }
        body {
            margin-top:5%;
            padding: 0;
            font-family: 'obvia-bold', sans-serif;
        }

        .voucher {
            position: relative;
            width: 100%;
            height: 1600px;
            background-image: url('{{ public_path("images/pdf-bg.png") }}');
            background-size: 100% 100%;
            background-repeat: no-repeat;

            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }


        .barcode {
            width: 1100px;
            left: 50%;
            transform: translateX(-50%);
            text-align: center;
            position: absolute;
            bottom: 100px;
        }


        .barcode img {
            max-height: 250px;
            width: 100%;
            max-width: 900px;
        }

        .barcode h3 {
            margin-top: 15px;
            font-size: 32px;
            font-weight: bold;
            color: #000;
        }

        .purchaser {
            position: absolute;
            bottom: 330px;
            left: 50%;
            transform: translateX(-50%);
            font-size: 32px;
            font-weight: bold;
            color: #000;
        }
        .service {
            font-family: 'obvia-bold', sans-serif;
            position: absolute;
            top: 420px;
            left: 110px;
            font-size: 32px;
            color: #fff;
            text-align: left;
            font-weight: bold;
            width: 600px;
        }


.shortservice {
    font-family: 'obvia-bold', sans-serif;
    position: absolute;
    bottom: 460px;

    left: 50%;
    transform: translateX(calc(-50% + 5px));

    font-size: 28px;
    font-weight: bold;
    text-align: center;
    color: #fff;

    max-width: 650px;
}


    </style>
</head>
<body>

@foreach ($vouchersWithBarcodes as $item)
    <div class="voucher">
        <p class="purchaser">{{ $buyerName }}</p>
        <p class="service">{{ $item['voucher']->type_description }}</p>
        <p class="shortservice">{{ $item['voucher']->type_description }}</p>
        <div class="barcode">
            <img src="data:image/png;base64,{{ $item['barcodeBase64'] }}" alt="Barcode">
            <h3>{{ $item['voucher']->unique_identifier }}</h3>
        </div>
    </div>
@endforeach
</body>
</html>
