@extends('layouts.app')

@section('content')
    <div class="container text-center">
        @if(!empty($isSuccessful))
            <h1 class="text-success">Pagesa është kryer me sukses!</h1>
			<p>Pagesa juaj është kryer me sukses. Më poshtë do të gjeni e-Kuponin tuaj i cili do të dërgohet edhe me e-mail.</p>

            @isset($pdfUrl)
                <iframe src="{{ $pdfUrl }}" width="100%" height="600px"></iframe>

                <p class="mt-4">
                    <a href="{{ $pdfUrl }}" class="btn btn-primary" download>Shkarko E-Voucher</a>
                </p>
            @endisset
        @else
            <h1 class="text-danger">Pagesa nuk u konfirmua.</h1>
            @if(!empty($resultMessage))
                <p>{{ $resultMessage }}</p>
            @else
                <p>Pagesa nuk u konfirmua ende. Ju lutem provoni pas pak minutash.</p>
            @endif


            <p class="mt-4">
                <a href="{{ route('voucher.form') }}" class="btn btn-secondary">Kthehu te formulari</a>
            </p>
        @endif
    </div>
@endsection
