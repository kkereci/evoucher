@extends('layouts.app')

@section('title', 'Statistika')

@section('content')
    <div class="container-fluid py-5">
        <div class="bg-white p-4 p-md-5 rounded shadow-sm">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
                <div>
                    <h1 class="h4 mb-1">Statistika e Blerjeve &amp; Skanimeve</h1>
                    <p class="text-muted mb-0">
                        Përmbledhje e blerjeve, skanimeve dhe voucherëve të arkivuar për periudhën e zgjedhur.
                    </p>
                </div>
                <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">
                    &larr; Kthehu te Paneli
                </a>
            </div>

            <form action="{{ route('admin.statistics') }}" method="GET" class="row g-3 align-items-end">
                <div class="col-md-4 col-lg-3">
                    <label for="from" class="form-label">Nga data</label>
                    <input type="date" name="from" id="from" value="{{ $filters['from'] }}" class="form-control">
                </div>
                <div class="col-md-4 col-lg-3">
                    <label for="to" class="form-label">Deri më</label>
                    <input type="date" name="to" id="to" value="{{ $filters['to'] }}" class="form-control">
                </div>
                <div class="col-md-4 col-lg-2">
                    <button type="submit" class="btn btn-primary w-100">Filtro</button>
                </div>
                <div class="col-md-4 col-lg-2">
                    <a href="{{ route('admin.statistics') }}" class="btn btn-outline-secondary w-100">Pastro</a>
                </div>
            </form>

            <div class="mt-4">
                <h2 class="h6 text-uppercase text-muted mb-3">Shkarko raporte</h2>
                <div class="row g-3">
                    <div class="col-md-4">
                        <form action="{{ route('admin.statistics.export') }}" method="GET">
                            <input type="hidden" name="report" value="sales_uses">
                            <input type="hidden" name="from" value="{{ $filters['from'] }}">
                            <input type="hidden" name="to" value="{{ $filters['to'] }}">
                            <button type="submit" class="btn btn-success w-100">
                                Shitje &amp; Përdorime (Excel)
                            </button>
                        </form>
                    </div>
                    <div class="col-md-4">
                        <form action="{{ route('admin.statistics.export') }}" method="GET">
                            <input type="hidden" name="report" value="used_by_type">
                            <input type="hidden" name="from" value="{{ $filters['from'] }}">
                            <input type="hidden" name="to" value="{{ $filters['to'] }}">
                            <button type="submit" class="btn btn-outline-primary w-100">
                                Përdorur sipas llojit
                            </button>
                        </form>
                    </div>
                    <div class="col-md-4">
                        <form action="{{ route('admin.statistics.export') }}" method="GET">
                            <input type="hidden" name="report" value="usage_details">
                            <input type="hidden" name="from" value="{{ $filters['from'] }}">
                            <input type="hidden" name="to" value="{{ $filters['to'] }}">
                            <button type="submit" class="btn btn-outline-secondary w-100">
                                Lista e serialeve të arkivuara
                            </button>
                        </form>
                    </div>
                    <div class="col-md-4">
                        <form action="{{ route('admin.statistics.export') }}" method="GET">
                            <input type="hidden" name="report" value="voucher_transactions">
                            <input type="hidden" name="from" value="{{ $filters['from'] }}">
                            <input type="hidden" name="to" value="{{ $filters['to'] }}">
                            <button type="submit" class="btn btn-outline-dark w-100">
                                Transaksionet + Vouchers (Finance)
                            </button>
                        </form>
                    </div>
                    <div class="col-md-4">
                        <form action="{{ route('admin.statistics.export') }}" method="GET">
                            <input type="hidden" name="report" value="voucher_refunds">
                            <input type="hidden" name="from" value="{{ $filters['from'] }}">
                            <input type="hidden" name="to" value="{{ $filters['to'] }}">
                            <button type="submit" class="btn btn-outline-dark w-100">Rimbursimet (Finance)</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="row g-3 mt-4">
                <div class="col-md-4">
                    <div class="border rounded p-4 text-center h-100">
                        <p class="text-uppercase text-muted small mb-1">Blerje në periudhë</p>
                        <span class="display-6 fw-bold">{{ number_format($totals['purchases']) }}</span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded p-4 text-center h-100">
                        <p class="text-uppercase text-muted small mb-1">Skanime</p>
                        <span class="display-6 fw-bold">{{ number_format($totals['scans']) }}</span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="border rounded p-4 text-center h-100">
                        <p class="text-uppercase text-muted small mb-1">Arkivime (status <em>closed</em>)</p>
                        <span class="display-6 fw-bold">{{ number_format($totals['archived']) }}</span>
                    </div>
                </div>
            </div>

            <div class="table-responsive mt-5">
                <table class="table table-bordered table-striped align-middle">
                    <thead class="table-primary">
                    <tr>
                        <th>Data</th>
                        <th class="text-center">Blerje</th>
                        <th class="text-center">Skanime</th>
                        <th class="text-center">Arkivime</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($dailyStats as $stat)
                        <tr>
                            <td>{{ $stat['formatted_date'] }}</td>
                            <td class="text-center">{{ number_format($stat['purchases']) }}</td>
                            <td class="text-center">{{ number_format($stat['scans']) }}</td>
                            <td class="text-center">{{ number_format($stat['archived']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">
                                Nuk u gjetën të dhëna për periudhën e zgjedhur.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <p class="text-muted small mt-3 mb-0">
                * Voucherët e arkivuar janë ata me status <strong>closed</strong>, duke treguar se janë shfrytëzuar plotësisht.
            </p>
        </div>
    </div>
@endsection
