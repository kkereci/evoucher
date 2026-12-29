@extends('layouts.app')

@section('title', __('checkout.paused_title'))

@section('content')
    <div class="container my-5">
        <div class="alert alert-info" role="status">
            <h1 class="h4">{{ __('checkout.paused_title') }}</h1>
            <p>{{ __('checkout.paused_message') }}</p>
            <p class="mb-0">{{ __('checkout.existing_payments') }}</p>
        </div>
    </div>
@endsection
