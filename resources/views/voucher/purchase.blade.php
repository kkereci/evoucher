@extends('layouts.app')

@section('title', __('messages.purchase_your_voucher_page'))

@section('content')
    @php $currencies = config('currencies'); @endphp
    <div class="container mt-5 bg-white" style="padding:0px;">
        <div class="row g-0 shadow rounded-3 overflow-hidden" style="min-height: 620px;">
            <div class="col-md-4 d-none d-md-block" style="max-width: 292px;">
                <img src="{{ asset('images/sidebar.jpg') }}" alt="Voucher Image" class="img-fluid h-100 object-fit-none" style="padding:5px; border-radius: 15px;">
            </div>

            <div class="col-md-8 p-4 form-container">
                <h2 class="text-dark mb-3 heading" style="text-align: left; font-weight:900; font-size: 40px;">{{ __('messages.purchase_your_voucher') }}</h2>
                <h5 class="mb-2 subheading"><b>{{ __('messages.subheading_warning') }}</b>{{ __('messages.subheading_warning2') }}<br><b>{{ __('messages.subheading_warning3') }}</b>{{ __('messages.subheading_warning4') }}</h5>
                <!-- <h6 class="mb-4 subheading">{{ __('messages.subheading_note') }}</h6> -->

                @if (session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif

                @if (session('error'))
                    <div class="alert alert-danger">{{ session('error') }}</div>
                @endif

                <form id="purchase-form" action="{{ route('voucher.purchase') }}" method="POST" style="width: 100%;">
                    @csrf
                    <div id="hidden-input-container"></div>

                    <div class="select-container">
                        <select class="select-field" id="country" name="country" required>
                            <option value="">{{ __('messages.select_country') }}</option>
                            <option value="albania">{{ __('messages.albania') }}</option>
                            <option value="usa">{{ $countryNames['usa'] }}</option>
                            <option value="uk">{{ __('messages.uk') }}</option>
                            <optgroup label="{{ __('messages.eu') }}">
                                <option value="eu">{{ __('messages.belgium') }}</option>
                                <option value="eu">{{ __('messages.germany') }}</option>
                                <option value="eu">{{ __('messages.france') }}</option>
                                <option value="eu">{{ __('messages.sweden') }}</option>
                                <option value="eu">{{ __('messages.austria') }}</option>
                                <option value="eu">{{ __('messages.turkey') }}</option>
                            </optgroup>
                            <optgroup label="{{ __('messages.italy_greece') }}">
                                <option value="italy_greece">{{ __('messages.italy') }}</option>
                                <option value="italy_greece">{{ __('messages.greece') }}</option>
                            </optgroup>
                        </select>
                    </div>


                    <div id="sub-type-container" class="document-grid" style="padding-bottom: 20px;margin-top: 20px;"></div>

                    <div class="row mb-3">
                        <div class="col">
                            <input type="text" class="form-control input-field" id="name" name="name" placeholder="{{ __('messages.name') }}" required>
                        </div>
                        <div class="col">
                            <input type="text" class="form-control input-field" id="surname" name="surname" placeholder="{{ __('messages.surname') }}" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <input type="email" class="form-control input-field" id="email" name="email" placeholder="{{ __('messages.email') }}" required>
                    </div>

                    <div class="mb-3">
                        <input type="email" class="form-control input-field" id="confirm_email" name="confirm_email" placeholder="{{ __('messages.confirm_email') }}" required>
                    </div>

                    <div class="mb-3 form-check">
                        <label class="checkbox-container">
                            <input type="checkbox" name="terms" required>
                            <div class="checkbox-custom"></div>
                            <span>{{ __('messages.i_agree') }} <a href="{{ route('terms') }}" style="color: black; font-weight: 700; text-decoration: underline;">{{ __('messages.the_terms_of_service') }}</a></span>
                        </label>
                    </div>

                    <button type="button" id="review-purchase" class="btn btn-primary w-100">{{ __('messages.purchase') }}</button>


                </form>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
    <script>
        const documentTypes = @json($documentTypes);
        const currencyLabels = @json($currencies);

        const countryDropdown = document.getElementById('country');
        const subTypeContainer = document.getElementById('sub-type-container');
        const form = document.getElementById('purchase-form');
        const reviewButton = document.getElementById('review-purchase');
        const modal = document.getElementById('confirmation-modal');
        const modalDetails = document.getElementById('confirmation-details');
        const cancelButton = document.getElementById('cancel-confirmation');
        const confirmSubmit = document.getElementById('confirm-submit');

        document.addEventListener('click', function(e) {
            const card = e.target.closest('.selectable-card');
            if (!card) return;

            const button = card.querySelector('.select-btn');
            const input = card.querySelector('input[type="hidden"]');
            const isButtonClick = e.target === button;

            const isSelected = card.classList.toggle('selected');

            const translations = {
                selected: "{{ __('messages.selected') }}",
                select: "{{ __('messages.select') }}"
            };
            input.value = isSelected ? 1 : 0;
            button.textContent = isSelected ? translations.selected : translations.select;

        });
        const renderDocuments = (country) => {
            subTypeContainer.innerHTML = '';

            if (!documentTypes[country]) return;

            const docs = documentTypes[country];
            const showLogo = docs.length === 5;

            docs.forEach((doc, index) => {
                const card = document.createElement('div');
                card.className = 'card h-100 shadow-sm selectable-card';
                card.setAttribute('data-id', doc.id);

                const translations = {
                    selected: "{{ __('messages.selected') }}",
                    select: "{{ __('messages.select') }}"
                };

                card.innerHTML = `
                    <div class="card-body text-left">
                        <h5>${doc.title}</h5>
                        <p class="delivery-time">${doc.localized_estimate}</p>
                        <p class="price"><strong>${parseFloat(doc.price)} ${currencyLabels[doc.currency] || doc.currency}</strong></p>
                        <input type="hidden" name="documents[${doc.id}]" value="0"
                               data-title="${doc.title}" data-price="${doc.price}" data-currency="${doc.currency}">
                        <button type="button" class="select-btn" style="background: rgba(173, 173, 173, 1);">
                            ${translations.select}
                        </button>
                    </div>
                `;

                subTypeContainer.appendChild(card);

                if (showLogo && index === 3) {
                    const logoCol = document.createElement('div');
                    const logoCard = document.createElement('div');
                    logoCard.className = 'logo-placeholder-card';
                    logoCard.innerHTML = `<a href="https://identitek.al" target="_blank"><img src="{{ asset('images/logo1.svg') }}" alt="Logo" style="cursor: pointer;"></a>`;
                    logoCol.appendChild(logoCard);
                    subTypeContainer.appendChild(logoCol);
                }
            });

            subTypeContainer.classList.remove('two-items');
            if (docs.length === 2) {
                subTypeContainer.classList.add('two-items');
            }
        };



        const updateTotal = () => {
            const inputs = document.querySelectorAll('input[name^="documents"]');
            let total = 0;
            let currency = null;
            inputs.forEach(input => {
                const qty = parseInt(input.value);
                const price = parseFloat(input.dataset.price);
                if (qty > 0) {
                    total += qty * price;
                    currency = input.dataset.currency;
                }
            });
        };

        reviewButton.addEventListener('click', () => {
            const name = document.getElementById('name').value.trim();
            const surname = document.getElementById('surname').value.trim();
            const email = document.getElementById('email').value.trim();
            const confirmEmail = document.getElementById('confirm_email').value.trim();
            const termsChecked = document.querySelector('input[name="terms"]').checked;

            if (!name || !surname || !email || !confirmEmail) {
                alert("{{ __('messages.all_fields_required') }}");
                return;
            }

            if (email !== confirmEmail) {
                alert("{{ __('messages.emails_do_not_match') }}");
                return;
            }

            if (!termsChecked) {
                alert("{{ __('messages.accept_terms_first') }}");
                return;
            }

            const inputs = document.querySelectorAll('input[name^="documents"]');
            const selected = [];

            inputs.forEach(input => {
                const quantity = parseInt(input.value);
                if (quantity > 0) {
                    selected.push({
                        id: input.name.match(/\d+/)[0],
                        title: input.dataset.title,
                        quantity,
                        price: parseFloat(input.dataset.price),
                        currency: input.dataset.currency,
                        inputRef: input
                    });
                }
            });

            if (selected.length === 0) {
                alert("{{ __('messages.select_at_least_one_doc') }}");
                return;
            }

            const currency = selected[0].currency;
            const currencyLabel = currencyLabels[currency] || currency;
            const total = selected.reduce((sum, item) => sum + (item.price * item.quantity), 0);

            let html = '<div class="confirmation-list">';
            selected.forEach(item => {
                html += `
        <div class="mb-3 border-bottom pb-2">
            <div class="d-flex justify-content-between align-items-center">
                <strong>${item.title}</strong>
                <div class="d-flex align-items-center">
                    <button type="button" class="btn btn-sm btn-outline-secondary modal-minus me-2" data-id="${item.id}">-</button>
                    <span class="mx-1 modal-quantity" data-id="${item.id}">${item.quantity}</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary modal-plus ms-2" data-id="${item.id}">+</button>
                </div>
            </div>
            <small class="text-muted">${item.quantity} {{ __('messages.coupons') }} x ${item.price} ${currencyLabel} = <strong>${(item.price * item.quantity)} ${currencyLabel}</strong></small>
        </div>
    `;
            });
            html += `</div><div class="text-end mt-2"><strong>Total: ${total} ${currencyLabel}</strong></div>`;

            modalDetails.innerHTML = html;
            modal.style.display = 'flex';

            document.querySelectorAll('.modal-plus').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = btn.dataset.id;
                    const quantitySpan = document.querySelector(`.modal-quantity[data-id="${id}"]`);
                    const input = document.querySelector(`input[name="documents[${id}]"]`);
                    let val = parseInt(input.value);
                    if (val < 4) {
                        val++;
                        input.value = val;
                        quantitySpan.textContent = val;
                        updateTotal();
                        reviewButton.click();
                    }
                });
            });

            document.querySelectorAll('.modal-minus').forEach(btn => {
                btn.addEventListener('click', () => {
                    const id = btn.dataset.id;
                    const quantitySpan = document.querySelector(`.modal-quantity[data-id="${id}"]`);
                    const input = document.querySelector(`input[name="documents[${id}]"]`);
                    let val = parseInt(input.value);
                    if (val > 0) {
                        val--;
                        input.value = val;
                        quantitySpan.textContent = val;
                        updateTotal();
                        reviewButton.click();
                    }
                });
            });
        });

        const toggleSelection = (id, cardElement) => {
            const input = cardElement.querySelector(`input[name="documents[${id}]"]`);
            if (!input) return;

            if (parseInt(input.value) === 0) {
                input.value = 1;
                cardElement.classList.add('selected');
            } else {
                input.value = 0;
                cardElement.classList.remove('selected');
            }

            updateTotal();
        };

        cancelButton.addEventListener('click', () => modal.style.display = 'none');
        confirmSubmit.addEventListener('click', () => form.submit());

        countryDropdown.addEventListener('change', function () {
            renderDocuments(this.value);
        });

        form.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
            }
        });
        document.addEventListener('DOMContentLoaded', function () {
            countryDropdown.value = '';
        });
    </script>
@endpush



@push('styles')
    <style>
        .container {
            max-width: 990px;
            padding: 15px;
        }

        .card {
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
        }
        .card-body {
            margin-bottom: 15px;
            text-align: left;
            padding-right: 10px;
            padding-left: 10px;
        }

        .btn-primary {
            background-color: #288CE6;
            border: none;
            height: 40px;
            border-radius: 10px;
            transition: all 0.3s ease-in-out;
            display: inline-block;
            width: 100%;
            color: #FFF;
            text-align: center;
            font-family: "Kumbh Sans";
            font-size: 14px;
            font-weight: 700;
        }

        .btn-primary:hover {
            background-color: #1B6FBF;
            box-shadow: 0px 4px 10px rgba(40, 140, 230, 0.3);
        }

        .btn-primary:disabled {
            background-color: #AFB4BE;
            cursor: not-allowed;
        }

        .object-fit-cover {
            object-fit: cover;
            border-radius: 10px;
        }

        .input-field,
        .select-field {
            width: 100%;
            padding: 12px;
            font-size: 16px;
            font-family: 'Kumbh Sans', sans-serif;
            font-weight: 500;
            color: rgb(0, 0, 0);
            background-color: white;
            border: 1px solid #AFB4BE;
            border-radius: 10px;
            outline: none;
            transition: all 0.3s ease-in-out;
            text-align: center;
        }

        .input-field:focus,
        .select-field:focus {
            border-color: #288CE6;
            box-shadow: 0px 0px 10px rgba(40, 140, 230, 0.3);
        }

        .select-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
        }

        .select-wrapper::after {
            content: '▼';
            font-size: 14px;
            color: #AFB4BE;
            position: absolute;
            right: 15px;
            pointer-events: none;
        }

        .heading {
            font-size: 28px;
            font-family: 'Kumbh Sans', sans-serif;
            font-weight: 900;
            text-transform: uppercase;
            color: black;
            line-height: 33px;
            text-align: center;
        }

        .subheading {
            font-size: 16px;
            font-family: 'Kumbh Sans', sans-serif;
            font-weight: 500;
            color: #AFB4BE;
            text-align: left;
            margin-bottom: 20px!important;
        }

        .form-container {
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: left;
            justify-content: center;
            padding: 20px 19px !important
        }

        .checkbox-container {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            font-size: 14px;
            font-family: 'Kumbh Sans', sans-serif;
            font-weight: 400;
            color: black;
            justify-content: center;
        }

        .checkbox-container input {
            display: none;
        }

        .checkbox-custom {
            width: 20px;
            height: 20px;
            border-radius: 50%;
            border: 1px solid #AFB4BE;
            background-color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease-in-out;
        }

        .checkbox-container input:checked + .checkbox-custom {
            background-color: #288CE6;
            border: 1px solid #288CE6;
        }

        .checkbox-container input:checked + .checkbox-custom::after {
            content: '';
            color: white;
            font-size: 14px;
            font-weight: bold;
        }

        .selectable-card {
            background-color: #f2f2f2;
            border-radius: 16px;
            margin-bottom: 10px;
            text-align: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            transition: all 0.4s ease-in-out;
            cursor: pointer;
            color: black;
            position: relative;
            overflow: hidden;
            border: none;
            width:100%;
            min-width:190px;
        }

        .selectable-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
        }

        .selectable-card.selected {
            background-image: url('{{ asset('images/card-bg.jpg') }}');
            background-size: 500px 250px;
            background-position: 53% 54%;
            background-repeat: no-repeat;
            color: white;
            box-shadow: 0 0 20px rgba(40, 140, 230, 0.6);
        }



        .selectable-card.selected h5,
        .selectable-card.selected p,
        .selectable-card.selected strong {
            color: white;
        }

        .selectable-card img {
            max-width: 100%;
            border-radius: 8px;
            margin-bottom: 10px;
        }

        .selectable-card h5 {
            font-family: 'Kumbh Sans', sans-serif;
            font-weight: 900;
            font-size: 18px;
            margin-bottom: 6px;
            color: inherit;
        }

        .selectable-card p {
            font-family: 'Kumbh Sans', sans-serif;
            font-weight: 500;
            font-size: 14px;
            color: inherit;
            margin: 5px 0;
        }

        .selectable-card .delivery-time {
            font-size: 14px;
            font-weight: 400;
            color: inherit;
            margin-bottom: 10px;
        }

        .selectable-card .price {
            display: block;
            font-size: 16px;
            font-weight: 700;
            margin-top: 8px;
            color: inherit;
        }
        .select-btn {
            width: 100px;
            height: 25px;
            border-radius: 3px;
            background-color: #343a40;
            color: white;
            position: absolute;
            bottom: 10px;
            left: 10px;
            border: none;
            transition: all 0.3s ease-in-out;
            z-index: 2;
            font-family: "Kumbh Sans";
            font-weight: 500;
            font-size: 14px;
            line-height: 100%;
            letter-spacing: 0%;
            text-align: center;
            vertical-align: middle;

        }
        .selectable-card.selected .select-btn {
            background-color: white;
            color: black;
            font-family: "Kumbh Sans";
            font-weight: 500;
            font-size: 14px;
            line-height: 100%;
            letter-spacing: 0%;
            text-align: center;
            vertical-align: middle;

        }

        #confirmation-modal .btn {
            font-size: 14px;
            padding: 6px 16px;
            border-radius: 6px;
        }

        #confirmation-modal .btn:hover {
            opacity: 0.9;
        }
        .card-body h5 {
            text-transform: uppercase;
        }
        .form-check {
            padding-left: 0px!important;
        }
        .select-container {
            position: relative;
            width: 100%;
            height: 40px;
        }

        .select-field {
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;

            width: 100%;
            height: 100%;
            padding: 4px 120px 4px 12px;
            border: 1px solid #AFB4BE;
            border-radius: 6px;
            background-color: white;
            font-size: 16px;
            cursor: pointer;
            box-sizing: border-box;

            background-image: none !important;
        }

        /* Custom blue arrow box */
        .select-container::after {
            content: '';
            position: absolute;
            top: 50%;
            right: 4px;
            transform: translateY(-50%);
            width: 113px;
            height: 25px;
            background-color: #3399ff;
            border-radius: 3px;
            z-index: 2;
            pointer-events: none;
            margin-right: 2px;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%23000000' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: center;
            background-size: 1.5em 1.5em;
        }


        .selectable-card img {
            max-width: 100%;
            max-height: 60px;
            margin: auto;
            display: block;
            opacity: 0.7;
        }

        #sub-type-container {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .logo-placeholder-card {
            background-color: #f2f2f2;
            border-radius: 16px;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100%;
            pointer-events: none;
            box-shadow: 0 0 0 transparent;
        }

        .logo-placeholder-card img {
            width: 80px;
        }
        .document-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .document-grid > div {
            width: 100%;
        }
        .document-grid.two-items {
            grid-template-columns: 1fr 1fr !important;
        }


        @media (max-width: 768px) {
            .container {
                margin-top: 20px !important;
                padding: 10px;
            }

            .heading {
                font-size: 24px;
                text-align: center;
            }

            .subheading {
                font-size: 14px;
                text-align: center;
            }

            .form-container {
                padding: 10px !important;
                align-items: center;
            }

            .document-grid {
                grid-template-columns: repeat(2, 1fr) !important;
                gap: 12px;
            }

            .selectable-card {
                min-width: 0;
            }

            .select-btn {
                font-size: 12px;
                width: 80px;
                height: 22px;
            }

            .logo-placeholder-card img {
                width: 60px;
            }

            .select-container {
                height: auto;
            }

            .select-field {
                padding-right: 100px;
                font-size: 14px;
            }

            .select-container::after {
                width: 90px;
                height: 22px;
                background-size: 1.2em 1.2em;
            }

            .card-body {
                padding-left: 5px;
                padding-right: 5px;
            }
            .document-grid {
                grid-template-columns: repeat(2, 1fr) !important;
            }

            .document-grid > * {
                width: 100% !important;
                min-width: 0 !important;
            }

            .selectable-card,
            .logo-placeholder-card {
                min-width: 0 !important;
                width: 100% !important;
            }
            .selectable-card img,
            .logo-placeholder-card img {
                max-width: 100%;
                height: auto;
                object-fit: contain;
            }
        }

        @media (max-width: 480px) {
            .document-grid {
                grid-template-columns: 1fr !important;
            }

            .heading {
                font-size: 20px;
            }

            .select-btn {
                width: 100%;
                font-size: 13px;
            }
        }

	@media (min-width: 768px) {

            .subheading {
                margin-bottom: 50px !important;
            }
        }

    </style>
@endpush
