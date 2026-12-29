@extends('layouts.app')

@section('content')
    <div class="container d-flex flex-column justify-content-center align-items-center text-center" style="min-height: calc(100vh - 230px);">
        <h1>{{__('messages.payment_failed')}}</h1>
        <p style="margin-top: 10px;">{{__('messages.payment_failed_description')}}</p>
        <button class="btn btn-primary" style="margin-top: 20px;" href="{{ route('voucher.form') }}">{{__('messages.go_back')}}</button>
    </div>
@endsection
