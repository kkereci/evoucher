@extends('layouts.app')

@push('styles')
    <style>
        .operator-scan-panel {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            height: 100%;
            padding: 24px;
        }

        .operator-scan-panel h3 {
            font-size: 1.15rem;
            font-weight: 700;
            margin-bottom: 18px;
        }

        .nid-preview,
        .serial-preview {
            min-height: 24px;
        }

        .special-coupon-popup {
            min-width: min(380px, calc(100vw - 32px));
            position: fixed;
            right: 24px;
            top: 120px;
            z-index: 1055;
        }

        @media (max-width: 767.98px) {
            .special-coupon-popup {
                left: 16px;
                min-width: auto;
                right: 16px;
                top: 16px;
            }
        }
    </style>
@endpush

@section('content')
    @if(session('special_success'))
        <div class="alert alert-success alert-dismissible fade show shadow special-coupon-popup" role="status">
            <strong>{{ session('special_success') }}</strong>
            <div class="small mt-1">
                {{ session('special_coupon_label') }} | {{ session('special_document_label') }} | Serial: {{ session('special_serial') }}
            </div>
            <div class="small">
                NID: {{ session('special_nid') }} | Datelindje: {{ session('special_birth_date') }} | Mosha: {{ session('special_age') }}
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="container">
        <h2 class="text-center mt-10 mb-5">Operator Panel</h2>

        <div class="row g-4 align-items-stretch">
            <div class="col-lg-8">
                <div class="operator-scan-panel">
                    <h3>Standard Voucher</h3>

                    @if(session('warning'))
                        <div class="alert alert-warning mt-3">
                            {{ session('warning') }}
                        </div>
                    @endif

                    @if(session('success'))
                        <div class="alert alert-success mt-3">
                            {{ session('success') }}
                            @if(session('serial'))
                                <button type="button" class="btn btn-sm btn-secondary ms-3"
                                        onclick="copyToClipboard('{{ session('serial') }}')">
                                    Copy Serial
                                </button>
                            @endif
                        </div>
                    @endif

                    @if(session('error'))
                        <div class="alert alert-danger mt-3">
                            {{ session('error') }}
                        </div>
                    @endif

                    @error('unique_identifier')
                    <div class="alert alert-danger mt-3">
                        {{ $message }}
                    </div>
                    @enderror

                    <form method="POST" action="{{ route('operator.verify') }}" class="text-center">
                        @csrf
                        <div class="mb-3">
                            <input type="text" id="unique_identifier" name="unique_identifier" placeholder="Insert voucher" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-lg btn-primary">Scan</button>
                    </form>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="operator-scan-panel">
                    <h3>Kupona Speciale</h3>

                    @if(session('special_warning'))
                        <div class="alert alert-warning mt-3">
                            {{ session('special_warning') }}
                        </div>
                    @endif

                    @if(session('special_error'))
                        <div class="alert alert-danger mt-3">
                            {{ session('special_error') }}
                        </div>
                    @endif

                    @if($errors->has('special_serial') || $errors->has('nid'))
                        <div class="alert alert-danger mt-3">
                            {{ $errors->first('special_serial') ?: $errors->first('nid') }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('operator.verifySpecial') }}">
                        @csrf
                        <div class="mb-3">
                            <label for="special_serial" class="form-label">Seriali i kuponit</label>
                            <input type="text" id="special_serial" name="special_serial" value="{{ old('special_serial') }}" placeholder="Skano serialin e kuponit" class="form-control" autocomplete="off" minlength="11" maxlength="11" required>
                            <div id="serialPreview" class="serial-preview small mt-2"></div>
                        </div>
                        <div class="mb-3">
                            <label for="special_nid" class="form-label">NID</label>
                            <input type="text" id="special_nid" name="nid" value="{{ old('nid') }}" placeholder="Vendos NID" class="form-control" autocomplete="off" required>
                            <div id="nidPreview" class="nid-preview small text-muted mt-2">Vendos NID per te pare moshen.</div>
                        </div>
                        <button type="submit" class="btn btn-lg btn-success w-100">Konfirmo kuponin special</button>
                    </form>
                </div>
            </div>
        </div>

        <h2 class="mt-5 text-center">Recent Scans</h2>
        <br>
        <div class="mb-5">
            <input type="text" id="searchQuery" class="form-control" placeholder="Search by Name, Surname, Email, Order ID">
        </div>
        <table class="table table-striped table-hover">
            <thead>
            <tr>
                <th>Order ID</th>
                <th>Identifier Number</th>
                <th>Serial</th>
                <th>Type</th>
                <th>Name</th>
                <th>Surname</th>
                <th>Email</th>
                <th>Purchase Date</th>
                <th>Scan Date</th>
                <th>Voucher</th>
            </tr>
            </thead>
            <tbody id="scansTable">
            @foreach($recentScans as $scan)
                @php $purchase = $scan->purchases->first(); @endphp
                <tr>
                    <td>{{ $purchase?->orderid ?? 'NA' }}</td>
                    <td>{{ $scan->unique_identifier ?? 'NA' }}</td>
                    <td>{{ $scan->serial ?? 'NA' }}</td>
                    <td>{{ $scan->type_description }}</td>
                    <td>{{ $purchase?->name ?? 'NA' }}</td>
                    <td>{{ $purchase?->surname ?? 'NA' }}</td>
                    <td>{{ $purchase?->email ?? 'NA' }}</td>
                    <td>{{ $purchase?->created_at ?? 'NA' }}</td>
                    <td>{{ $scan->scanned_at ?? 'N/A' }}</td>
                    <td>
                        <a href="{{ route('operator.generatePDF', $scan->id) }}" target="_blank" class="btn btn-sm btn-primary">
                            Generate PDF
                        </a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <script>
        var storageBaseUrl = "{{ asset('storage') }}";

        document.getElementById('searchQuery').addEventListener('input', function () {
            let query = this.value;

            fetch("{{ route('operator.search') }}?query=" + encodeURIComponent(query))
                .then(response => response.json())
                .then(data => {
                    let tbody = document.getElementById('scansTable');
                    tbody.innerHTML = '';

                    if (data.length > 0) {
                        data.forEach(function (scan) {
                            let purchase = scan.purchases?.[0] ?? {};
                            let pdfUrl = `{{ route('operator.generatePDF', ':id') }}`.replace(':id', scan.id);

                            let tr = document.createElement('tr');
                            tr.innerHTML = `
                        <td>${purchase.orderid ?? 'N/A'}</td>
                        <td>${scan.unique_identifier ?? 'N/A'}</td>
                        <td>${scan.serial ?? 'N/A'}</td>
                        <td>${scan.type_description ?? 'N/A'}</td>
                        <td>${purchase.name ?? 'N/A'}</td>
                        <td>${purchase.surname ?? 'N/A'}</td>
                        <td>${purchase.email ?? 'N/A'}</td>
                        <td>${purchase.formatted_created_at ?? 'N/A'}</td>
                        <td>${scan.scanned_at ?? 'N/A'}</td>
                        <td>
                            <a href="${pdfUrl}" target="_blank" class="btn btn-sm btn-primary">
                                Generate PDF
                            </a>
                        </td>
                    `;
                            tbody.appendChild(tr);
                        });
                    } else {
                        tbody.innerHTML = '<tr><td colspan="10" class="text-center">No results found.</td></tr>';
                    }
                })
                .catch(error => console.error('Error fetching search results:', error));
        });

        function copyToClipboard(text) {
            navigator.clipboard.writeText(text)
                .then(() => {
                    alert('Copied: ' + text);
                })
                .catch(err => {
                    console.error('Failed to copy', err);
                });
        }

        const nidInput = document.getElementById('special_nid');
        const serialInput = document.getElementById('special_serial');
        const nidPreview = document.getElementById('nidPreview');
        const serialPreview = document.getElementById('serialPreview');
        const today = new Date('{{ now(config('app.timezone'))->toDateString() }}T00:00:00');
        const specialSerialLength = 11;
        const invalidReducedPriceCouponMessage = 'kuponi nuk eshte i vlefshem per aplikim me cmim te reduktuar';

        function updateSerialPreview() {
            const serial = serialInput.value.trim().toUpperCase();

            serialPreview.classList.remove('text-danger', 'text-muted', 'text-success');

            if (serial.length < specialSerialLength) {
                serialPreview.classList.add('text-muted');
                serialPreview.textContent = '';
                return;
            }

            const result = parseSpecialSerial(serial);

            if (!result) {
                serialPreview.classList.add('text-danger');
                serialPreview.textContent = invalidReducedPriceCouponMessage;
                return;
            }

            serialPreview.classList.add('text-success');
            serialPreview.textContent = `Dokumenti: ${result.documentLabel}`;
        }

        function updateNidPreview() {
            const result = parseNid(nidInput.value);

            nidPreview.classList.remove('text-danger', 'text-muted', 'text-success');

            if (!nidInput.value.trim()) {
                nidPreview.classList.add('text-muted');
                nidPreview.textContent = 'Vendos NID per te pare moshen.';
                return;
            }

            if (!result) {
                nidPreview.classList.add('text-danger');
                nidPreview.textContent = 'NID nuk eshte i vlefshem ose datelindja nuk eshte e sakte.';
                return;
            }

            nidPreview.classList.add('text-success');
            nidPreview.textContent = `Datelindje: ${result.birthDate}, Mosha: ${result.age}, Gjinia: ${result.gender}, Rregulli: ${result.rule}`;
        }

        function parseSpecialSerial(value) {
            const serial = value.trim().toUpperCase();

            if (serial.length !== specialSerialLength) {
                return null;
            }

            if (serial.startsWith('009')) {
                return { documentType: 'id_card', documentLabel: 'Karte ID' };
            }

            if (serial.startsWith('109')) {
                return { documentType: 'passport', documentLabel: 'Pasaporte' };
            }

            return null;
        }

        function parseNid(value) {
            const nid = value.trim().toUpperCase();

            if (!/^[A-Z][0-9]{8}[A-Z]$/.test(nid)) {
                return null;
            }

            const year = 1900 + ((nid.charCodeAt(0) - 'A'.charCodeAt(0)) * 10) + Number(nid[1]);
            const monthCode = Number(nid.slice(2, 4));
            let month = monthCode;
            let gender = 'Mashkull';

            if (monthCode >= 51 && monthCode <= 62) {
                month = monthCode - 50;
                gender = 'Femer';
            } else if (monthCode < 1 || monthCode > 12) {
                return null;
            }

            const day = Number(nid.slice(4, 6));
            const birthDate = new Date(year, month - 1, day);

            if (
                birthDate.getFullYear() !== year ||
                birthDate.getMonth() !== month - 1 ||
                birthDate.getDate() !== day ||
                birthDate > today
            ) {
                return null;
            }

            let age = today.getFullYear() - year;
            const birthdayPassed = today.getMonth() > birthDate.getMonth()
                || (today.getMonth() === birthDate.getMonth() && today.getDate() >= birthDate.getDate());

            if (!birthdayPassed) {
                age--;
            }

            return {
                age,
                birthDate: `${String(day).padStart(2, '0')}/${String(month).padStart(2, '0')}/${year}`,
                gender,
                rule: age <= 15 ? 'Femije kerkon Pasaporte' : (age >= 65 ? 'Pensionist kerkon Karte ID' : 'Nuk ploteson kushtet'),
            };
        }

        serialInput.addEventListener('input', updateSerialPreview);
        nidInput.addEventListener('input', updateNidPreview);
        updateSerialPreview();
        updateNidPreview();

    </script>
@endsection
