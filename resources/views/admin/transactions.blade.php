@extends('layouts.app')

@section('title', 'Transaksionet')

@section('content')
    <div class="container-fluid py-5">
        <div class="bg-white p-4 p-md-5 rounded shadow-sm">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
                <div>
                    <h1 class="h4 mb-1">Transaksionet e Pagesave</h1>
                    <p class="text-muted mb-0">
                        Shfaq të gjitha transaksionet nga sistemi. Kërkoni sipas përdoruesit për të parë historikun përkatës.
                    </p>
                </div>
                <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">
                    &larr; Kthehu te Paneli
                </a>
            </div>

            <form action="{{ route('admin.transactions') }}" method="GET" class="row g-3 align-items-end mb-4">
                <div class="col-md-6 col-lg-4">
                    <label for="search" class="form-label">Kërko</label>
                    <input
                        type="text"
                        name="search"
                        id="search"
                        value="{{ $filters['search'] }}"
                        class="form-control"
                        placeholder="Emri, Mbiemri, Email ose OrderID">
                </div>
                <div class="col-md-3 col-lg-2">
                    <button type="submit" class="btn btn-primary w-100">Kërko</button>
                </div>
                <div class="col-md-3 col-lg-2">
                    <a href="{{ route('admin.transactions') }}" class="btn btn-outline-secondary w-100">Pastro</a>
                </div>
            </form>

          
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle">
                    <thead class="table-primary">
                    <tr>
                        <th>OrderID</th>
                        <th>Përdoruesi</th>
                        <th>Email</th>
                        <th class="text-end">Shuma origjinale</th><th class="text-end">Rimbursuar</th><th class="text-end">Neto</th>
                        <th>Valuta</th>
                        <th>Status</th>
                        <th>Burimi</th>
                        <th>Kanali</th>
                        <th>Rezultat</th>
                        <th>TransactionID</th><th>Rimbursimi</th>
                        <th>Krijuar më</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($transactions as $transaction)
                        @php
                            $statusBadge = match ($transaction->status) {
                                'success' => 'badge bg-success',
                                'failed' => 'badge bg-danger',
                                'refund' => 'badge bg-warning text-dark',
                                default => 'badge bg-secondary'
                            };
                        @endphp
                        <tr>
                            <td>{{ $transaction->orderid ?? '—' }}</td>
                            <td>{{ trim($transaction->first_name . ' ' . $transaction->last_name) ?: '—' }}</td>
                            <td>{{ $transaction->email ?? '—' }}</td>
                            <td class="text-end">
                                {{ $transaction->display_amount !== null ? number_format($transaction->display_amount, 2) : '—' }}
                            </td>
                            <td class="text-end">{{ number_format($transaction->display_refund, 2) }}</td>
                            <td class="text-end">{{ $transaction->display_net !== null ? number_format($transaction->display_net, 2) : '-' }}</td>
                            <td>{{ $transaction->formatted_currency ?? $transaction->currency ?? '—' }}</td>
                            <td><span class="{{ $statusBadge }}">{{ $transaction->display_refund > 0 && $transaction->status === 'success' ? 'partial refund' : ($transaction->status ?? 'N/A') }}</span></td>
                            <td>{{ strtoupper($transaction->source ?? 'credins') }}</td>
                            <td>{{ $transaction->channel ?? '—' }}</td>
                            <td>{{ $transaction->result ?? '—' }}</td>
                            <td>{{ $transaction->transactionid ?? '-' }}</td>
                            <td>@if($transaction->purchase_id && in_array(strtolower($transaction->status), ['success','refund']))<a href="{{ route('admin.refunds.show', $transaction->purchase_id) }}" class="btn btn-outline-danger btn-sm">Rimbursimi</a>@endif</td>
                            <td>{{ optional($transaction->created_at)->format('d.m.Y H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="14" class="text-center text-muted py-4">
                                Nuk u gjetën transaksione për kriteret e kërkimit.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-between align-items-center flex-column flex-md-row gap-3 mt-3">
                <div class="text-muted small">
                    Duke shfaqur {{ $transactions->count() }} nga {{ $transactions->total() }} transaksione.
                </div>
                <div>
                    {{ $transactions->links() }}
                </div>
            </div>
        </div>
    </div>
@endsection
