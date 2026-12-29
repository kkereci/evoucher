@extends('layouts.app')

@section('title', __('messages.admin_dashboard'))

@section('content')
    <div class="container-fluid py-5">
        <div class="bg-white p-5 rounded shadow-sm">

            @if (session('success'))
                <div class="alert alert-success">
                    {{ session('success') }}
                </div>
            @endif

            <div class="mt-4">
                <h2 class="h4 mb-3">Kontroll manual i pagesës</h2>
                <form action="{{ route('admin.payments.order-status') }}" method="POST" class="row g-3 align-items-end">
                    @csrf
                    <div class="col-md-6 col-lg-4">
                        <label for="orderid" class="form-label">ORDERID</label>
                        <input type="text" name="orderid" id="orderid" class="form-control @error('orderid') is-invalid @enderror" value="{{ old('orderid') }}" placeholder="Vendos ORDERID">
                        @error('orderid')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-3 col-lg-2">
                        <button type="submit" class="btn btn-primary w-100">Kontrollo</button>
                    </div>
                </form>

                @php $details = session('manual_status_details'); @endphp
                @if ($details)
                    <div class="alert alert-info mt-3">
                        <p class="mb-1"><strong>ORDERID:</strong> {{ $details['orderid'] ?? 'N/A' }}</p>
                        <p class="mb-1"><strong>Status:</strong> {{ $details['status'] ?? 'N/A' }} {{ isset($details['result']) ? '(' . $details['result'] . ')' : '' }}</p>
                        @if (!empty($details['sia_result']))
                            <p class="mb-1"><strong>Rezultati nga SIA:</strong> {{ $details['sia_result'] }}</p>
                        @endif
                        @if (!empty($details['http_status']))
                            <p class="mb-1"><strong>Kodi HTTP:</strong> {{ $details['http_status'] }}</p>
                        @endif
                        <p class="mb-0"><strong>Email i dërguar:</strong> {{ !empty($details['mail_sent']) ? 'Po' : 'Jo' }}</p>
                    </div>
                @endif
            </div>

            @if (session('error'))
                <div class="alert alert-danger">
                    {{ session('error') }}
                </div>
            @endif

            @if ($errors->has('import_errors'))
                <div class="alert alert-danger">
                    <ul>
                        @foreach ($errors->get('import_errors') as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="mt-2 text-center">
            <h2>Raporti shitjeve</h2>
                <form action="{{ route('admin.reports.export') }}" method="GET" class="mb-4">
                    <div class="row mb-4">
                        <div class="form-group text-center col-md-4">
                            <input type="date" name="from" class="form-control" required>
                            <label for="from" class="form-label">Nga</label>
                        </div>
                        <div class="form-group text-center col-md-4">
                            <input type="date" name="to" class="form-control" required>
                            <label for="to" class="form-label">Deri</label>
                        </div>
                        <div class="form-group text-center col-md-4">
                            <button type="submit" class="btn btn-primary w-100">Export</button>
                            <label class="form-label invisible">Export</label>
                        </div>
                    </div>
                </form>
            </div>
            <div class="mt-5">
                <h2 class="text-black text-md-center mb-4">10 Shitjet e fundit</h2>
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead class="table-primary">
                        <tr>
                            <th>Serial</th>
                            <th>Voucher</th>
                            <th>Email</th>
                            <th>Emer</th>
                            <th>Mbiemer</th>
							<th>Kanali</th>
                            <th>Dt e shitjes</th>
                            <th>Dt Skanimi</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($lastSales as $sale)
                            <tr class="{{ $sale->scanned_at ? 'table-success' : '' }}">
                                <td>{{ $sale->serial }}</td>
                                <td>{{ $sale->unique_identifier }}</td>
                                @php 
                                    $purchase = $sale->purchases->first(); 
                                    $multipleWarning = $sale->purchases->count() > 1 ? ' ⚠️' : '';
                                @endphp
                                <td>{{ $purchase?->email ?? 'N/A' }}{{ $multipleWarning }}</td>
                                <td>{{ $purchase?->name ?? 'N/A' }}{{ $multipleWarning }}</td>
                                <td>{{ $purchase?->surname ?? 'N/A' }}{{ $multipleWarning }}</td>
								<td>{{ $sale->purchases->first()?->credins?->source ?? 'N/A' }}{{ $multipleWarning }}</td>
                                <td>{{ $purchase?->created_at ?? 'N/A' }}{{ $multipleWarning }}</td>
                                <td>{{ $sale->scanned_at ?? ' -- ' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center">Nuk ka shitje</td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if(!empty($voucherSummary))
                <div class="mt-5">
                    <div class="mt-5">
                        <h2 class="text-black text-md-center mb-4">Gjëndja e Kuponave</h2>
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="table-primary">
                                <tr>
                                    <th>Lloji</th>
                                    <th>Disponueshëm</th>
                                    <th>Shitur</th>
                                    <th>Përdorur</th>
                                    <th>Arkivuar</th>
                                    <th>Total</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($voucherSummary as $summary)
                                    <tr class="{{ $summary['unsold'] < 50 ? 'table-danger' : '' }}">
                                        <td>{{ $summary['type'] }}</td>
                                        <td>{{ $summary['unsold'] }}</td>
                                        <td>{{ $summary['sold'] }}</td>
                                        <td>{{ $summary['used'] }}</td>
                                        <td>{{ $summary['closed'] }}</td>
                                        <td>{{ $summary['total'] }}</td>
                                    </tr>
                                @endforeach

                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Ajax Search Section -->
            <div class="mt-5">
                <h2 class="text-black text-md-center mb-4">E-Kupona</h2>
                <div class="mb-4">
                    <input type="text" id="ajaxSearch" class="form-control" placeholder="Kërko...">
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead class="table-primary">
                        <tr>
                            <th>Serial</th>
                            <th>Voucher</th>
                            <th>Lloji</th>
                            <th>Shitur</th>
                            <th>Email</th>
                            <th>Emer</th>
                            <th>Mbiemer</th>
                            <th>Data shitjes</th>
                            <th>Bank status</th>
                            <th>ID blerjes</th>
                            <th>Veprime</th>
                        </tr>
                        </thead>
                        <tbody id="vouchersTableBody">
                        @forelse($vouchers as $voucher)
                            @php 
                                $purchase = $voucher->purchases->first(); 
                                $multipleWarning = $voucher->purchases->count() > 1 ? ' ⚠️' : '';
                            @endphp

                            <tr class="{{ $voucher->is_sold ? 'table-success' : '' }}">
                                <td>{{ $voucher->serial }}</td>
                                <td>{{ $voucher->unique_identifier }}</td>
                                <td>{{ $voucher->type_description }}</td>
                                <td>{{ $voucher->is_sold ? 'Po' : 'Jo' }}</td>
                                <td>{{ $purchase?->email ?? 'N/A' }}{{ $multipleWarning }}</td>
                                <td>{{ $purchase?->name ?? 'N/A' }}{{ $multipleWarning }}</td>
                                <td>{{ $purchase?->surname ?? 'N/A' }}{{ $multipleWarning }}</td>
                                <td>{{ $purchase?->created_at ?? 'N/A' }}</td>
                                <td>{{ $purchase?->credins?->status ?? 'N/A' }}</td>
                                <td>{{ $purchase?->orderid ?? 'N/A' }}</td>
                                <td>
                                    @if($voucher->is_sold && $purchase && $voucher->status !== 'closed')
                                        <button class="btn btn-sm btn-primary" type="button" onclick="toggleCollapse({{ $voucher->id }})">
                                            Menaxho Voucher
                                        </button>
                                    @elseif($voucher->status === 'closed')
                                        <span class="badge bg-secondary">Arkivuar</span>
                                    @else
                                        <span class="text-muted">Jo shitur</span>
                                    @endif
                                </td>
                            </tr>

                            @if($voucher->is_sold && $purchase && $voucher->status !== 'closed')
                                <tr id="collapseRow{{ $voucher->id }}" class="d-none">
                                    <td colspan="11">
                                        <div class="card card-body border border-primary mt-2">
                                            <form action="{{ route('admin.resendEmail', $voucher->id) }}" method="POST" class="mb-2">
                                                @csrf
                                                <div class="mb-2">
                                                    <label for="customEmail{{ $voucher->id }}" class="small">
                                                        Vendos email vetem nese ka ndryshim email qytetari
                                                    </label>
                                                    <input type="email" name="custom_email" id="customEmail{{ $voucher->id }}" class="form-control" placeholder="email@example.com">
                                                </div>
                                                <button type="submit" class="btn btn-sm btn-primary">Ridërgo Email</button>
                                            </form>

                                            @if($voucher->scanned_by)
                                                <form action="{{ route('admin.removeScan', $voucher->id) }}" method="POST">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-warning">Hiq Skanimin</button>
                                                </form>
                                            @else
                                                <form action="{{ route('admin.refundVoucher', $voucher->id) }}" method="POST" class="mt-2" onsubmit="return confirm('A jeni i sigurt që dëshironi të ktheni këtë voucher? Ky veprim nuk mund të anullohet.')">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-danger">Kthe Voucher (Refund)</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endif

                        @empty
                            <tr>
                                <td colspan="11" class="text-center">Nuk ka E-Vouchers gjëndje</td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                    <div id="vouchersPagination" class="d-flex justify-content-center mt-4">
                        {{ $vouchers->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let debounceTimeout;
        let searchRequestSequence = 0;
        const searchInput = document.getElementById('ajaxSearch');
        const vouchersTableBody = document.getElementById('vouchersTableBody');
        const vouchersPagination = document.getElementById('vouchersPagination');
        window.csrfToken = '{{ csrf_token() }}';

        searchInput.addEventListener('input', function () {
            clearTimeout(debounceTimeout);

            debounceTimeout = setTimeout(() => {
                fetchVouchers(1);
            }, 500);
        });

        vouchersPagination.addEventListener('click', function (event) {
            const button = event.target.closest('[data-search-page]');
            if (!button || button.disabled) return;

            event.preventDefault();
            fetchVouchers(parseInt(button.dataset.searchPage, 10));
        });

        function fetchVouchers(page) {
            const sequence = ++searchRequestSequence;
            const url = new URL(@json(route('admin.searchVouchers', [], false)), window.location.origin);
            url.searchParams.set('query', searchInput.value);
            url.searchParams.set('page', page);
            url.searchParams.set('per_page', 15);

            vouchersTableBody.innerHTML = '<tr><td colspan="11" class="text-center text-muted">Duke kërkuar...</td></tr>';

            fetch(url, {
                headers: {
                    'Accept': 'application/json'
                }
            })
                .then(response => response.json())
                .then(payload => {
                    if (sequence !== searchRequestSequence) return;

                    renderVoucherRows(payload.data || []);
                    renderSearchPagination(payload.meta || {});
                })
                .catch(error => {
                    console.error('Error fetching search results:', error);
                    vouchersTableBody.innerHTML = '<tr><td colspan="11" class="text-center text-danger">Kërkimi dështoi.</td></tr>';
                });
        }

        function renderVoucherRows(vouchers) {
            if (vouchers.length === 0) {
                vouchersTableBody.innerHTML = '<tr><td colspan="11" class="text-center">Nuk ka E-Kupona gjëndje</td></tr>';
                return;
            }

            vouchersTableBody.innerHTML = vouchers.map(renderVoucherRow).join('');
        }

        function renderVoucherRow(voucher) {
            const purchase = voucher.purchase || {};
            const credins = purchase.credins || {};
            const isSold = Boolean(voucher.is_sold);
            const isClosed = voucher.status === 'closed';
            const multipleWarning = (voucher.purchase_count && voucher.purchase_count > 1) ? ' ⚠️' : '';

            let row = `<tr class="${isSold ? 'table-success' : ''}">
                <td>${escapeHtml(voucher.serial)}</td>
                <td>${escapeHtml(voucher.unique_identifier)}</td>
                <td>${escapeHtml(voucher.type_description)}</td>
                <td>${isSold ? 'Po' : 'Jo'}</td>
                <td>${escapeHtml(purchase.email ?? 'N/A')}${multipleWarning}</td>
                <td>${escapeHtml(purchase.name ?? 'N/A')}${multipleWarning}</td>
                <td>${escapeHtml(purchase.surname ?? 'N/A')}${multipleWarning}</td>
                <td>${escapeHtml(purchase.created_at ?? 'N/A')}</td>
                <td>${escapeHtml(credins.status ?? 'N/A')}</td>
                <td>${escapeHtml(purchase.orderid ?? 'N/A')}</td>
                <td>`;

            if (isSold && !isClosed) {
                row += `
                    <button class="btn btn-sm btn-primary" type="button" onclick="toggleCollapse(${voucher.id})">
                        Menaxho Voucher
                    </button>`;
            } else if (isClosed) {
                row += `<span class="badge bg-secondary">Arkivuar</span>`;
            } else {
                row += `<span class="text-muted">Jo shitur</span>`;
            }

            row += `</td></tr>`;

            if (isSold && !isClosed) {
                row += `
                    <tr id="collapseRow${voucher.id}" class="d-none">
                        <td colspan="11">
                            <div class="card card-body border border-primary mt-2">
                                <form action="/admin/voucher/${voucher.id}/resend-email" method="POST" class="mb-2">
                                    <input type="hidden" name="_token" value="${window.csrfToken}">
                                    <div class="mb-2">
                                        <label for="customEmail${voucher.id}" class="small">
                                            Vendos email vetem nese ka ndryshim email qytetari
                                        </label>
                                        <input type="email" name="custom_email" id="customEmail${voucher.id}" class="form-control" placeholder="email@example.com">
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-primary">Ridërgo Email</button>
                                </form>`;

                if (voucher.scanned_by) {
                    row += `
                        <form action="/admin/voucher/${voucher.id}/removeScan" method="POST">
                            <input type="hidden" name="_token" value="${window.csrfToken}">
                            <button type="submit" class="btn btn-sm btn-warning">Hiq Skanimin</button>
                        </form>`;
                } else {
                    row += `
                        <form action="/admin/voucher/${voucher.id}/refund" method="POST" class="mt-2" onsubmit="return confirm('A jeni i sigurt që dëshironi të ktheni këtë voucher? Ky veprim nuk mund të anullohet.')">
                            <input type="hidden" name="_token" value="${window.csrfToken}">
                            <button type="submit" class="btn btn-sm btn-danger">Kthe Voucher (Refund)</button>
                        </form>`;
                }

                row += `</div></td></tr>`;
            }

            return row;
        }

        function renderSearchPagination(meta) {
            const total = parseInt(meta.total || 0, 10);
            const currentPage = parseInt(meta.current_page || 1, 10);
            const lastPage = parseInt(meta.last_page || 1, 10);

            if (total === 0) {
                vouchersPagination.innerHTML = '<span class="text-muted small">0 rezultate</span>';
                return;
            }

            let html = `<div class="d-flex flex-column align-items-center gap-2">
                <div class="text-muted small">Duke shfaqur ${meta.from ?? 0}-${meta.to ?? 0} nga ${total} rezultate</div>
                <div class="btn-group btn-group-sm" role="group">`;

            html += paginationButton('Mbrapa', currentPage - 1, currentPage <= 1);

            const start = Math.max(1, currentPage - 2);
            const end = Math.min(lastPage, currentPage + 2);

            if (start > 1) {
                html += paginationButton('1', 1, false, currentPage === 1);
                if (start > 2) {
                    html += '<button type="button" class="btn btn-outline-secondary" disabled>...</button>';
                }
            }

            for (let page = start; page <= end; page++) {
                html += paginationButton(String(page), page, false, currentPage === page);
            }

            if (end < lastPage) {
                if (end < lastPage - 1) {
                    html += '<button type="button" class="btn btn-outline-secondary" disabled>...</button>';
                }
                html += paginationButton(String(lastPage), lastPage, false, currentPage === lastPage);
            }

            html += paginationButton('Para', currentPage + 1, currentPage >= lastPage);
            html += '</div></div>';

            vouchersPagination.innerHTML = html;
        }

        function paginationButton(label, page, disabled, active = false) {
            return `<button type="button"
                class="btn ${active ? 'btn-primary' : 'btn-outline-primary'}"
                data-search-page="${page}"
                ${disabled ? 'disabled' : ''}>${label}</button>`;
        }

        function escapeHtml(value) {
            return String(value ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');
        }

        function toggleCollapse(id) {
            const row = document.getElementById(`collapseRow${id}`);
            if (row) {
                row.classList.toggle('d-none');
            }
        }
    </script>

@endsection

@push('styles')
    <style>
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        .bg-white {
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .table thead {
            background-color: #007bff;
            color: #ffffff;
        }
        .table-responsive {
            overflow: visible !important;
        }
        .card-body {
            background-color: #f8f9fa;
        }
    </style>
@endpush
