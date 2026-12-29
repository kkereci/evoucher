@extends('layouts.app')

@section('content')
    <div class="container">
        <h1>Voucher Result</h1>
        @if ($is_success)
            <div class="alert alert-success">
                <p>Transaction successful! Your e-voucher is being sent via email.</p>
            </div>
        @else
            <div class="alert alert-danger">
                <p>Transaction failed: {{ $message }}</p>
            </div>
        @endif
    </div>
@endsection

