<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @php
        $shouldTrackAnalytics = !request()->is('admin*') && !request()->is('operator*');
    @endphp
	<meta charset="utf-8">
	<!-- Google Tag Manager -->
    @if($shouldTrackAnalytics)
	    <!-- Google tag (gtag.js) --> <script async src="https://www.googletagmanager.com/gtag/js?id=G-DGC824KT06"></script> <script> window.dataLayer = window.dataLayer || []; function gtag(){dataLayer.push(arguments);} gtag('js', new Date()); gtag('config', 'G-DGC824KT06'); </script>

    @endif
	<!-- End Google Tag Manager -->

	
    
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <title>@yield('title', config('app.name', 'IdentiTek'))</title>
    <link rel="stylesheet" href="{{ asset('fonts/figtree.css') }}">
    <link rel="stylesheet" href="{{ asset('fonts/kumbh-sans.css') }}">
    <link rel="stylesheet" href="{{ asset('fontawesome/css/all.min.css') }}">
    <link href="{{ asset('css/bootstrap.min.css') }}" rel="stylesheet">
    <script src="{{ asset('js/bootstrap.bundle.min.js') }}"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
</head>
<body class="antialiased">
<!-- Google Tag Manager (noscript) -->
@if($shouldTrackAnalytics)
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GT-TNPWF8J7"
    height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
@endif
<!-- End Google Tag Manager (noscript) -->

<x-banner />
<div class="flex flex-col min-h-screen">
    <header class="text-white" style="background-color: #288CE6;">
        <div class="container py-4 d-flex justify-content-between align-items-center" style="height:100px;">
            <h1 class="text-lg font-semibold">
                <a href="https://identitek.al" class="text-white text-decoration-none">
                    <img src="{{ asset('images/logo1-inverted.svg') }}" alt="IdentiTek Logo" style="height: 60px; vertical-align: middle;">
                </a>
            </h1>
            <div class="text-center flex-grow-1 d-md-block d-sm-block">
                <span style="font-family: 'Kumbh Sans', sans-serif; font-size: 30px; color: white;">
                    {!! __('messages.e_coupon_title') !!}
                </span>
            </div>
            <nav class="d-none d-md-flex">
                <ul class="nav">
                    @auth
                        @unless(auth()->user()->isOperator())
                            <li class="nav-item">
                                <a href="{{ route('voucher.form', ['lang' => app()->getLocale()]) }}"
                                   class="nav-link {{ Request::routeIs('voucher.form') ? 'active text-white fw-bold' : 'text-white' }}">
                                    {{ __('messages.menu_purchase_voucher') }}
                                </a>
                            </li>
                        @endunless
                    @endauth

                    @guest
                        <li class="nav-item">
                            <a href="{{ route('voucher.form', ['lang' => app()->getLocale()]) }}"
                               class="nav-link {{ Request::routeIs('voucher.form') ? 'active text-white fw-bold' : 'text-white' }}">
                                {{ __('messages.menu_purchase_voucher') }}
                            </a>
                        </li>
                    @endguest

                    <li class="nav-item">
                        <a href="{{ url()->current() }}?lang={{ app()->getLocale() === 'en' ? 'sq' : 'en' }}" class="btn btn-sm btn-outline-light">
                            {{ app()->getLocale() === 'en' ? 'AL' : 'EN' }}
                        </a>
                    </li>

                    @auth
                        <div class="dropdown">
                            <button class="btn btn-light text-dark dropdown-toggle" type="button" id="adminPanelDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                {{ auth()->user()->name }}
                            </button>
                            <ul class="dropdown-menu">
                                @if (auth()->user()->isAdmin())
                                    <li><a class="dropdown-item" href="{{ route('admin.dashboard') }}">Admin Panel</a></li>
                                    <li><a class="dropdown-item" href="{{ route('admin.statistics') }}">Statistika</a></li>
                                    <li><a class="dropdown-item" href="{{ route('admin.transactions') }}">Transaksione</a></li>
                                    <li><a class="dropdown-item" href="{{ route('operator.panel') }}">Operator Panel</a></li>
                                @else
                                    <li><a class="dropdown-item" href="{{ route('operator.panel') }}">Operator Panel</a></li>
                                @endif
                                <li>
                                    <form method="POST" action="{{ route('logout') }}" class="mb-0">
                                        @csrf
                                        <button type="submit" class="dropdown-item">
                                            <i class="bi bi-box-arrow-right"></i> Logout
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    @endauth
                </ul>
            </nav>

            <button id="mobile-menu-toggle" class="d-md-none btn btn-link text-white p-0" style="text-decoration: none;">
                &#9776;
            </button>
        </div>

        <nav id="mobile-menu" class="hidden-menu position-absolute w-100" style="background-color: #288CE6;">
            <ul class="nav flex-column text-center py-3">
                @auth
                    @unless(auth()->user()->isOperator())
                        <li class="nav-item">
                            <a href="{{ route('voucher.form') }}"
                               class="nav-link {{ Request::routeIs('voucher.form') ? 'active text-white fw-bold' : 'text-white' }}">
                                {{ __('messages.menu_purchase_voucher') }}
                            </a>
                        </li>
                    @endunless
                @else
                    <li class="nav-item">
                        <a href="{{ route('voucher.form') }}"
                           class="nav-link {{ Request::routeIs('voucher.form') ? 'active text-white fw-bold' : 'text-white' }}">
                            {{ __('messages.menu_purchase_voucher') }}
                        </a>
                    </li>
                @endauth

                <li class="nav-item mt-3">
                    <form method="GET" action="{{ url()->current() }}">
                        <button type="submit" name="lang" value="{{ app()->getLocale() === 'en' ? 'sq' : 'en' }}"
                                class="btn btn-sm btn-light w-100">
                            {{ app()->getLocale() === 'en' ? 'AL' : 'EN' }}
                        </button>
                    </form>
                </li>
            </ul>
        </nav>
    </header>

    <main class="flex-grow">
        @yield('content')
    </main>
    <section class="quote-wrapper">
        <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center gap-4">
            <div class="quote-text">
                <h5><i class="fa fa-envelope me-2"></i> {{ __('messages.contact') }}</h5>
                <h2>{{ __('messages.quote_text_line1') }}<br>{{ __('messages.quote_text_line2') }}</h2>
            </div>
            <a href="mailto:kujdesi.klientit@identitek.al" class="quote-button">
                {{ __('messages.contact_us') }}
            </a>
        </div>
    </section>
        <footer class="footer-two-area secondary-bg" style="background:#0f0d1d;">
            <div class="footer__shape-regular-left">
                <img src="{{ asset('images/identitek/footer-regular-left.png') }}" alt="shape">
            </div>
            <div class="footer__shape-solid-right">
                <img class="sway_Y__animation" src="{{ asset('images/identitek/footer-regular-right.png') }}" alt="shape">
            </div>
            <div class="footer__shadow-shape">
                <img src="{{ asset('images/identitek/footer-shadow-shape.png') }}" alt="shadow">
            </div>

            <div class="container" style="max-width:1020px;">
                <div class="footer__wrp pt-100 pb-100">
                    <div class="footer__item item-big">
                        <a href="#" class="logo mb-30">
                            <img src="{{ asset('images/identitek/identitek-logo.svg') }}" alt="logo" style="width:180px;">
                        </a>
                    </div>

                    <div class="footer__item item-sm">
                        <h3 class="footer-title">{{ __('messages.footer_section_1_title') }}</h3>
                        <ul>
                            <li><a href="https://identitek.al"><i class="fa fa-angles-right me-1"></i> {{ __('messages.footer_home') }}</a></li>
                            <li><a href="https://identitek.al/identitek"><i class="fa fa-angles-right me-1"></i> {{ __('messages.footer_about') }}</a></li>
                            <li><a href="https://identitek.al/dokumente-biometrike"><i class="fa fa-angles-right me-1"></i> {{ __('messages.footer_documents') }}</a></li>
                            <li><a href="https://identitek.al/aplikimet"><i class="fa fa-angles-right me-1"></i> {{ __('messages.footer_applications') }}</a></li>
                            <li><a href="https://identitek.al/njoftime"><i class="fa fa-angles-right me-1"></i> {{ __('messages.footer_news') }}</a></li>
                        </ul>
                    </div>

                    <div class="footer__item item-sm">
                        <h3 class="footer-title">{{ __('messages.footer_section_2_title') }}</h3>
                        <ul>
                            <li><a href="https://identitek.al/legjislacion"><i class="fa fa-angles-right me-1"></i> {{ __('messages.footer_law') }}</a></li>
                            <li><a href="https://identitek.al/programi-i-transparences"><i class="fa fa-angles-right me-1"></i> {{ __('messages.footer_transparency') }}</a></li>
                            <li><a href="https://identitek.al/karriera"><i class="fa fa-angles-right me-1"></i> {{ __('messages.footer_career') }}</a></li>
                            <li><a href="https://identitek.al/faq"><i class="fa fa-angles-right me-1"></i> {{ __('messages.footer_faq') }}</a></li>
                            <li><a href="https://identitek.al/sherbime"><i class="fa fa-angles-right me-1"></i> {{ __('messages.footer_services') }}</a></li>
                        </ul>
                    </div>

                    <div class="footer__item item-big">
                        <h3 class="footer-title">{{ __('messages.footer_contact_title') }}</h3>
                        <ul class="footer-contact">
                            <li>
                                <i class="fa fa-duotone fa-map-pin"></i>
                                <div class="info"><p style="color:white;">{!! __('messages.footer_address') !!}</p></div>
                            </li>
                            <li>
                                <i class="fa fa-duotone fa-phone"></i>
                                <div class="info">
                                    <a href="tel:+35544519999" style="color: white; text-decoration: none;">+355 44 519 999</a>
                                </div>
                            </li>

                            <li>
                                <i class="fa fa-duotone fa-envelope"></i>
                                <div class="info"><a href="mailto:kujdesi.klientit@identitek.al" style="color: white; text-decoration: none;">kujdesi.klientit@identitek.al</a></div>
                            </li>
                            <li><a href="https://www.instagram.com/identitek_sh.a" target="_blank"><i class="fa-brands fa-instagram"></i></a></li>
                            <li><a href="https://www.linkedin.com/company/identitek-albania/mycompany/" target="_blank"><i class="fa-brands fa-linkedin-in"></i></a></li>
                            <li><a href="https://www.facebook.com/IdentiTekAlbania" target="_blank"><i class="fa-brands fa-facebook"></i></a></li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="footer__copyright">
                <div class="container">
                    <div class="d-flex gap-1 flex-wrap align-items-center justify-content-md-between justify-content-center">
                        <p style="color:white;">&copy; {{ __('messages.footer_copyright') }} <a href="https://identitek.al">identiTek sh.a</a></p>
                        <ul class="d-flex align-items-center gap-4">
                            <li><a  href="{{ route('privacy') }}">{{ __('messages.footer_privacy') }}</a></li>
                        </ul>
                    </div>
                </div>
            </div>
    </footer>
</div>

@stack('modals')
<!-- Confirmation Modal -->
                    <div id="confirmation-modal" style="display:none; position: fixed; z-index: 9999; backdrop-filter: blur(6px); background-color: rgba(0,0,0,0.3); top:0; left:0; width:100%; height:100%; justify-content:center; align-items:center;">
                        <div style="background: white; padding: 2rem; border-radius: 16px; max-width: 520px; width: 100%; box-shadow: 0 10px 25px rgba(0,0,0,0.2);">
                            <h4 class="mb-3">{{ __('messages.confirm_purchase') }}</h4>
                            <div id="confirmation-details" class="mb-4"></div>
                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" id="cancel-confirmation" class="btn btn-outline-dark">{{ __('messages.cancel') }}</button>
                                <button type="submit" id="confirm-submit" class="btn btn-primary">{{ __('messages.confirm') }}</button>
                            </div>
                        </div>
                    </div>
@stack('scripts')
@livewireScripts

<script>
    document.getElementById('mobile-menu-toggle').addEventListener('click', function () {
        const mobileMenu = document.getElementById('mobile-menu');
        if (mobileMenu.classList.contains('hidden-menu')) {
            mobileMenu.classList.remove('hidden-menu');
            mobileMenu.classList.add('visible-menu');
        } else {
            mobileMenu.classList.remove('visible-menu');
            mobileMenu.classList.add('hidden-menu');
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        const dropdownButton = document.querySelector('#adminPanelDropdown');
        if (dropdownButton) {
            dropdownButton.addEventListener('click', function () {
                const menu = document.querySelector('.dropdown-menu');
                menu.classList.toggle('show');
            });
        }
    });
</script>
@yield('modals')
</body>
</html>
<style>
    .footer-two-area {
        position: relative;
        overflow: hidden;
        padding-top: 120px;
        background-color: #003366;
        color: white;
        z-index: 0;
    }

    .footer__wrp {
        display: flex;
        flex-wrap: wrap;
        gap: 30px;
        padding-top: 140px;
    }

    .footer__item {
        flex-shrink: 0;
        width: 100%;
        max-width: 280px;
    }

    .footer__item.item-sm {
        max-width: 170px;
    }

    .footer__item .footer-title {
        margin-bottom: 30px;
        font-size: 18px;
        font-weight: bold;
        color: white;
    }

    .footer__item ul li {
        margin-bottom: 15px;
    }

    .footer__item ul li a {
        color: white;
        opacity: 0.8;
        text-decoration: none;
        transition: all 0.3s ease-in-out;
    }

    .footer__item ul li a:hover {
        color: #3399ff;
        padding-left: 5px;
    }

    .footer__item .footer-contact {
        display: flex;
        flex-direction: column;
        gap: 15px;
    }

    .footer__item .footer-contact li {
        display: flex;
        align-items: center;
        gap: 15px;
        font-size: 14px;
    }

    .footer__item .footer-contact i {
        font-size: 24px;
    }

    .footer__shape-regular-left,
    .footer__shape-regular-right,
    .footer__shape-solid-left,
    .footer__shape-solid-right{
        position: absolute;
        z-index: 1;
    }
    .footer__shadow-shape {
        position: absolute;
        z-index: -1;
    }

    .footer__shape-regular-left,
    .footer__shape-solid-left {
        left: 0;
        top: 0;
    }

    .footer__shape-regular-right,
    .footer__shape-solid-right {
        right: 0;
        top: 0;
    }

    .footer__shadow-shape {
        bottom: 0;
        left: 50%;
        transform: translateX(-50%);
        animation: footer__shadow 10s linear infinite alternate;
    }

    .footer__copyright {
        padding: 20px;
        border-top: 1px solid rgba(255, 255, 255, 0.2);
        font-size: 14px;
        color: white;
        opacity: 0.8;
    }

    .footer__copyright a {
        color: white;
        opacity: 0.8;
        text-decoration: none;
    }

    .footer__copyright a:hover {
        color: #3399ff;
    }

    @media (max-width: 767.98px) {
        .footer__wrp {
            flex-direction: column;
            align-items: flex-start;
        }
    }
    .gradient-bg {
        background: linear-gradient(90deg, #1b1a2e 0%, #0f0d1d 100%);
    }
    .quote__wrp {
        position: relative;
        overflow: hidden;
    }
    .quote__shape img,
    .counter__shape img {
        opacity: 0.3;
    }
    .btn-one {
        background: #0f0d1d;
        color: white;
        border: none;
        font-weight: 600;
        border-radius: 50px;
        padding: 10px 30px;
        text-decoration: none;
    }
    .btn-one:hover {
        background: #232144;
        color: white;
    }

    .quote-text h5 {
        font-size: 16px;
        font-weight: 500;
        color:white;
        margin-bottom: 10px;
        text-transform: uppercase;
    }

    .quote-text h2 {
        font-size: 32px;
        font-weight: 800;
        margin: 0;
        color:white;
        line-height: 1.3;
    }

    .quote-button {
        background-color: #0F0D1D;
        color: white;
        padding: 14px 36px;
        font-weight: 600;
        font-size: 16px;
        border-radius: 4px;
        text-align: center;
        text-decoration: none;
        transition: all 0.3s ease-in-out;
    }

    .quote-button:hover {
        background-color: #1A1830;
    }
    @media (max-width: 768px) {
        .quote-text h2 {
            font-size: 24px;
            text-align: center;
        }
        .quote-button {
            width: 100%;
            text-align: center;
        }
    }

    .quote-wrapper h5 {
        font-size: 16px;
        text-transform: uppercase;
        margin-bottom: 10px;
        font-weight: 600;
    }

    .quote-wrapper h2 {
        font-size: 32px;
        font-weight: 800;
        line-height: 1.4;
        margin: 0;
    }

    .quote-wrapper .quote-button:hover {
        background-color: #1A1830;
    }

    @media (max-width: 768px) {
        .quote-wrapper h2 {
            font-size: 22px;
            text-align: center;
        }

        .quote-wrapper .quote-button {
            width: 100%;
            text-align: center;
        }
        .quote-wrapper {
            transform: translateY(0%);
            margin-bottom: 20px;
            padding: 40px 20px;
        }
    }

    .quote-wrapper {
        position: relative;
        z-index: 10;
        background: #0A6EFF;
        background-image: url('/images/bg/quote-shape2.png');
        background-repeat: no-repeat;
        background-position: left top;
        background-size: cover;
        padding: 60px 40px;
        max-width: 910px;
        margin: 0 auto 0px auto;
        transform: translateY(40%);
        border-radius: 6px;
        width:100%;
    }

    .quote-wrapper .container {
        max-width: 1020px;
        margin: 0 auto;
        padding: 0 30px;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .quote-text {
        padding-right: 40px;
    }

    .quote-button {
        background-color: #0F0D1D;
        color: white;
        padding: 18px 48px;
        font-weight: 600;
        font-size: 16px;
        border-radius: 0px;
        text-align: center;
        text-decoration: none;
        transition: all 0.3s ease-in-out;
        min-width: 220px;
    }


</style>
