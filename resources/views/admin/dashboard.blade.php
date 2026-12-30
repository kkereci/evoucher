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
                                    <th>Rezervuar</th>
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
                                        <td>{{ $summary['reserved'] }}</td>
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
                <form id="voucherSearchForm" class="voucher-search-panel border rounded-3 p-3 p-md-4 mb-3" autocomplete="off">
                    <div class="d-flex align-items-start justify-content-between flex-wrap gap-2 mb-3">
                        <div>
                            <div class="fw-semibold">Kërko dhe filtro kuponat</div>
                            <div class="text-muted small">Për kërkim të shpejtë përdorni serialin, barcode-in ose OrderID. Kërkimi i përgjithshëm pranon edhe emrin dhe email-in.</div>
                        </div>
                        <span id="voucherSearchStatus" role="status" aria-live="polite" class="text-muted small"></span>
                    </div>
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-lg-3">
                            <label for="searchScope" class="form-label small fw-semibold">Fusha e kërkimit</label>
                            <select id="searchScope" class="form-select">
                                <option value="all">Të gjitha fushat</option>
                                <option value="serial">Seriali (nga fillimi)</option>
                                <option value="barcode">Barcode (nga fillimi)</option>
                                <option value="order">OrderID (nga fillimi)</option>
                                <option value="email">Email (nga fillimi)</option>
                                <option value="buyer">Emri / mbiemri</option>
                            </select>
                        </div>
                        <div class="col-12 col-lg-5">
                            <label for="ajaxSearch" class="form-label small fw-semibold">Kërko</label>
                            <input type="search" id="ajaxSearch" maxlength="255" class="form-control" placeholder="Serial, barcode, emër, email, OrderID">
                        </div>
                        <div class="col-6 col-lg-2">
                            <button id="voucherSearchSubmit" type="submit" class="btn btn-primary w-100">Kërko</button>
                        </div>
                        <div class="col-6 col-lg-2">
                            <button type="button" id="clearVoucherSearch" class="btn btn-outline-secondary w-100">Pastro</button>
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="voucherTypeFilter" class="form-label small fw-semibold">Lloji i kuponit</label>
                            <select id="voucherTypeFilter" class="form-select"><option value="">Të gjitha llojet</option>
                                @foreach($voucherSummary as $summary)
                                    <option value="{{ $summary['type'] }}">{{ $summary['type'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="voucherStatusFilter" class="form-label small fw-semibold">Gjendja</label>
                            <select id="voucherStatusFilter" class="form-select">
                                <option value="">Të gjitha gjendjet</option><option value="available">Disponueshëm</option>
                                <option value="reserved">Rezervuar</option><option value="sold">Shitur (gjithsej)</option>
                                <option value="used">Përdorur</option><option value="closed">Arkivuar</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="voucherPerPage" class="form-label small fw-semibold">Rezultate për faqe</label>
                            <select id="voucherPerPage" class="form-select"><option value="15">15</option><option value="25">25</option><option value="50">50</option></select>
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead class="table-primary">
                        <tr>
                            <th>Serial</th>
                            <th>Voucher</th>
                            <th>Lloji</th>
                            <th>Gjendja</th>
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
                                <td>
                                    @if($voucher->status === 'closed') <span class="badge bg-secondary">Arkivuar</span>
                                    @elseif($voucher->scanned_at) <span class="badge bg-success">Përdorur</span>
                                    @elseif($voucher->is_sold) <span class="badge bg-primary">Shitur</span>
                                    @elseif($voucher->is_reserved) <span class="badge bg-warning text-dark">Rezervuar</span>
                                    @else <span class="badge bg-light text-dark border">Disponueshëm</span> @endif
                                </td>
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
                                                <a href="{{ route('admin.refunds.show', $purchase->id) }}" class="btn btn-sm btn-danger mt-2">Menaxho rimbursimin</a>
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
                        <div class="d-flex flex-column align-items-center gap-2">
                            <span class="text-muted small">Duke shfaqur {{ $vouchers->firstItem() ?? 0 }}–{{ $vouchers->lastItem() ?? 0 }} · Faqja {{ $vouchers->currentPage() }}</span>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-primary" data-search-page="{{ $vouchers->currentPage() - 1 }}" @disabled($vouchers->onFirstPage())>Mbrapa</button>
                                <button type="button" class="btn btn-outline-primary" data-search-page="{{ $vouchers->currentPage() + 1 }}" @disabled(!$vouchers->hasMorePages())>Para</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let searchRequestSequence = 0;
        let pendingSearch = null;
        const searchInput = document.getElementById('ajaxSearch');
        const searchForm = document.getElementById('voucherSearchForm');
        const searchStatus = document.getElementById('voucherSearchStatus');
        const searchSubmit = document.getElementById('voucherSearchSubmit');
        const vouchersTableBody = document.getElementById('vouchersTableBody');
        const vouchersPagination = document.getElementById('vouchersPagination');
        window.csrfToken = '{{ csrf_token() }}';

        function readSearchFilters() {
            return {
                query: searchInput.value.trim(),
                scope: document.getElementById('searchScope').value,
                type: document.getElementById('voucherTypeFilter').value,
                status: document.getElementById('voucherStatusFilter').value,
                per_page: document.getElementById('voucherPerPage').value
            };
        }

        let activeFilters = readSearchFilters();
        searchForm.addEventListener('submit', function (event) {
            event.preventDefault();
            activeFilters = readSearchFilters();
            fetchVouchers(1);
        });

        document.getElementById('clearVoucherSearch').addEventListener('click', () => {
            searchForm.reset();
            activeFilters = readSearchFilters();
            fetchVouchers(1);
            searchInput.focus();
        });

        vouchersPagination.addEventListener('click', function (event) {
            const button = event.target.closest('[data-search-page]');
            if (!button || button.disabled) return;
            event.preventDefault();
            fetchVouchers(parseInt(button.dataset.searchPage, 10));
        });

        async function fetchVouchers(page) {
            const sequence = ++searchRequestSequence;
            pendingSearch?.abort();
            pendingSearch = new AbortController();
            const url = new URL(@json(route('admin.searchVouchers', [], false)), window.location.origin);
            Object.entries(activeFilters).forEach(([key, value]) => url.searchParams.set(key, value));
            url.searchParams.set('page', page);
            searchSubmit.disabled = true;
            searchStatus.textContent = 'Duke kërkuar…';
            vouchersTableBody.setAttribute('aria-busy', 'true');
            vouchersPagination.querySelectorAll('button').forEach(button => button.disabled = true);

            try {
                const response = await fetch(url, {
                    headers: {'Accept': 'application/json'},
                    signal: pendingSearch.signal,
                    cache: 'no-store'
                });
                if (!response.ok) throw new Error('HTTP ' + response.status);
                const payload = await response.json();
                if (sequence !== searchRequestSequence) return;
                renderVoucherRows(payload.data || []);
                renderSearchPagination(payload.meta || {});
                searchStatus.textContent = 'Kërkimi përfundoi';
            } catch (error) {
                if (sequence !== searchRequestSequence || error.name === 'AbortError') return;
                searchStatus.textContent = 'Kërkimi dështoi. Provoni përsëri.';
                vouchersTableBody.innerHTML = '<tr><td colspan="11" class="text-center text-danger">Kërkimi dështoi.</td></tr>';
                vouchersPagination.innerHTML = '';
            } finally {
                if (sequence === searchRequestSequence) {
                    searchSubmit.disabled = false;
                    vouchersTableBody.removeAttribute('aria-busy');
                }
            }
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
                <td>${isClosed ? '<span class="badge bg-secondary">Arkivuar</span>' : voucher.scanned_at ? '<span class="badge bg-success">Përdorur</span>' : isSold ? '<span class="badge bg-primary">Shitur</span>' : voucher.is_reserved ? '<span class="badge bg-warning text-dark">Rezervuar</span>' : '<span class="badge bg-light text-dark border">Disponueshëm</span>'}</td>
                <td>${escapeHtml(purchase.email ?? 'N/A')}${multipleWarning}</td>
                <td>${escapeHtml(purchase.name ?? 'N/A')}${multipleWarning}</td>
                <td>${escapeHtml(purchase.surname ?? 'N/A')}${multipleWarning}</td>
                <td>${escapeHtml(purchase.created_at ?? 'N/A')}</td>
                <td>${escapeHtml(credins.status ?? 'N/A')}</td>
                <td>${escapeHtml(purchase.orderid ?? 'N/A')}</td>
                <td>`;

            if (isSold && !isClosed && purchase.id) {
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

            if (isSold && !isClosed && purchase.id) {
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
                        <a href="/admin/purchase/${purchase.id}/refunds" class="btn btn-sm btn-danger mt-2">Menaxho rimbursimin</a>`;
                }

                row += `</div></td></tr>`;
            }

            return row;
        }

        function renderSearchPagination(meta) {
            const page = Number(meta.current_page || 1);
            const from = Number(meta.from || 0);
            const to = Number(meta.to || 0);
            vouchersPagination.innerHTML = `
                <div class="d-flex flex-column align-items-center gap-2">
                    <span class="text-muted small">${from ? 'Duke shfaqur ' + from + '–' + to : '0 rezultate'} · Faqja ${page}</span>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-primary" data-search-page="${page - 1}" ${page <= 1 ? 'disabled' : ''}>Mbrapa</button>
                        <button type="button" class="btn btn-outline-primary" data-search-page="${page + 1}" ${!meta.has_more ? 'disabled' : ''}>Para</button>
                    </div>
                </div>`;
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
            overflow-x: auto;
        }
        .voucher-search-panel { background: #f8fafc; }
        #voucherSearchStatus { min-height: 1.25rem; }
        #vouchersTableBody[aria-busy="true"] { opacity: .55; pointer-events: none; }
        .card-body {
            background-color: #f8f9fa;
        }
    </style>
@endpush
