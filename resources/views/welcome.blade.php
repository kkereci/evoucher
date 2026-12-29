@extends('layouts.app')

@section('title', __('messages.welcome_page'))

@section('content')
    <div class="container d-flex flex-column justify-content-center text-black align-items-center text-center" style="min-height:80vh;">
        <h1>{{__('messages.welcome_page_heading')}}</h1>
        <p>{{__('messages.welcome_page_text')}}</p>

        <div class="mt-4">
            <a href="{{ route('voucher.form') }}" class="btn-one">
                <span>{{ __('messages.purchase_voucher_button') }}</span>
            </a>
            <a href="{{ route('contact') }}" class="btn-one mx-2">
                <span>{{__('messages.contact_us_button')}}</span>
            </a>
        </div>
    </div>
@endsection
