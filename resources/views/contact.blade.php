@extends('layouts.app')

@section('title', __('messages.contact_us_page'))

@section('content')
    <div class="container">
        <h1 class="text-center">{{ __('messages.contact_us') }}</h1>
        <div class="contact-info mt-4 text-center">
            <p><strong>{{ __('messages.phone') }}:</strong> +355 123 456 789</p>
            <p><strong>{{ __('messages.email') }}</strong> <a href="mailto:support@voucher-system.com">support@voucher-system.com</a></p>
        </div>

        <div class="faq mt-5">
            <h2 class="text-center">{{ __('messages.faq') }}</h2>
            <br>
            <div class="accordion" id="faqAccordion">
                <div class="accordion-item">
                    <h3 class="accordion-header" id="faqHeading1">
                        <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#faqCollapse1" aria-expanded="true" aria-controls="faqCollapse1">
                            {{ __('messages.faq_question_1') }}
                        </button>
                    </h3>
                    <div id="faqCollapse1" class="accordion-collapse collapse show" aria-labelledby="faqHeading1" data-bs-parent="#faqAccordion">
                        <div class="accordion-body">
                            {{ __('messages.faq_answer_1') }}
                        </div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header" id="faqHeading2">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqCollapse2" aria-expanded="false" aria-controls="faqCollapse2">
                            {{ __('messages.faq_question_2') }}
                        </button>
                    </h3>
                    <div id="faqCollapse2" class="accordion-collapse collapse" aria-labelledby="faqHeading2" data-bs-parent="#faqAccordion">
                        <div class="accordion-body">
                            {{ __('messages.faq_answer_2') }}
                        </div>
                    </div>
                </div>
                <div class="accordion-item">
                    <h3 class="accordion-header" id="faqHeading3">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faqCollapse3" aria-expanded="false" aria-controls="faqCollapse3">
                            {{ __('messages.faq_question_3') }}
                        </button>
                    </h3>
                    <div id="faqCollapse3" class="accordion-collapse collapse" aria-labelledby="faqHeading3" data-bs-parent="#faqAccordion">
                        <div class="accordion-body">
                            {{ __('messages.faq_answer_3') }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
@push('styles')
    <style>
        .container {
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }

        .contact-info, .accordion-body {
            font-size: 18px;
        }

        .faq {
            margin-top: 30px;
        }

        .accordion-item {
            border: 1px solid #ccc;
            border-radius: 8px;
            margin-bottom: 10px;
        }

        .accordion-button {
            font-size: 16px;
            font-weight: bold;
        }

        .accordion-body {
            padding: 15px;
            background-color: #f9f9f9;
        }
    </style>
@endpush
