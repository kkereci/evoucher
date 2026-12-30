@extends('layouts.app')
@section('title', 'Rimbursimi i kuponave')
@section('content')
<div class="container py-4">
    <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm mb-3">Kthehu te paneli</a>
    <h1 class="h4">Rimbursimi i kuponave</h1>
    <p>OrderID: <strong>{{ $purchase->orderid }}</strong></p>
    @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @php($payment = $purchase->credins)
    @if($payment)
    @php($currency = config('currencies')[$payment->currency] ?? $payment->currency)
    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="border rounded p-3">Pagesa origjinale<br><strong>{{ number_format($payment->amount / 100,2) }} {{ $currency }}</strong></div></div>
        <div class="col-md-4"><div class="border rounded p-3">Rimbursuar<br><strong>{{ number_format(($payment->status === 'refund' ? $payment->amount : $refunds->sum('amount_minor')) / 100,2) }} {{ $currency }}</strong></div></div>
        <div class="col-md-4"><div class="border rounded p-3">Shuma neto<br><strong>{{ number_format(($payment->status === 'refund' ? 0 : $remaining) / 100,2) }} {{ $currency }}</strong></div></div>
    </div>
    <div class="alert alert-info">Kryeni rimbursimin ne panelin e bankes fillimisht. Ky veprim VETEM regjistron rimbursimin dhe ndryshon barcode-in e kuponave te zgjedhur. Nuk dergon para nga sistemi.</div>
    <form method="POST" action="{{ route('admin.refunds.store', $purchase->id) }}">
        @csrf
        <div class="table-responsive">
        <table class="table table-bordered">
            <thead><tr><th>Zgjidh</th><th>Seriali</th><th>Lloji</th><th>Statusi</th><th>Tarifa aktuale (orientuese)</th></tr></thead>
            <tbody>
            @foreach($purchase->vouchers as $voucher)
                @php($eligible = \App\Services\VoucherRefundService::eligible($voucher) && strtolower($payment->status) === 'success' && $remaining > 0)
                <tr>
                    <td><input class="form-check-input refund-choice" type="checkbox" name="voucher_ids[]" value="{{ $voucher->id }}" data-price="{{ $voucher->documentType?->price ?? '' }}" @disabled(!$eligible) @checked($eligible && in_array($voucher->id, old('voucher_ids', [])))></td>
                    <td>{{ $voucher->serial }}</td><td>{{ $voucher->type_description }}</td>
                    <td>{{ $eligible ? 'I disponueshem per rimbursim' : 'Jo i disponueshem' }}</td>
                    <td>{{ $voucher->documentType?->price ?? '-' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @if($purchase->vouchers->contains(fn($v) => \App\Services\VoucherRefundService::eligible($v)) && strtolower($payment->status) === 'success' && $remaining > 0)
            <button type="button" id="select-unused" class="btn btn-outline-primary btn-sm mb-3">Zgjidh te gjithe kuponat e paperdorur</button>
            <div class="mb-3">
                <label for="amount" class="form-label">Shuma e rimbursuar ne banke ({{ $currency }})</label>
                <input id="amount" name="amount" class="form-control" type="number" min="0.01" step="0.01" max="{{ $remaining / 100 }}" value="{{ old('amount') }}" required>
                <div class="form-text">Verifikoni shumen reale ne banke; tarifa aktuale mund te ndryshoje nga tarifa e paguar.</div>
            </div>
            <div class="mb-3"><label for="bank_reference">Referenca e bankes (opsionale)</label><input maxlength="255" id="bank_reference" name="bank_reference" class="form-control" value="{{ old('bank_reference') }}"></div>
            <div class="mb-3"><label for="reason">Arsyeja</label><textarea id="reason" name="reason" class="form-control" maxlength="1000" required>{{ old('reason') }}</textarea></div>
            <div class="form-check mb-3"><input id="bank_confirmed" name="bank_confirmed" type="checkbox" value="1" class="form-check-input" required><label for="bank_confirmed" class="form-check-label">Konfirmoj qe rimbursimi eshte kryer ne banke per kuponat dhe shumen e zgjedhur.</label></div>
            <button class="btn btn-danger" type="submit" onclick="return confirm('Te regjistrohet rimbursimi dhe te anulohen barcode-et e zgjedhur?')">Regjistro rimbursimin</button>
        @endif
    </form>
    @else <div class="alert alert-warning">Nuk u gjet pagesa.</div> @endif
    <h2 class="h5 mt-5">Historiku i rimbursimeve</h2>
    @forelse($refunds as $refund)
        <div class="border rounded p-3 mb-2">
            <strong>{{ number_format($refund->amount_minor / 100, 2) }} {{ config('currencies')[$refund->currency] ?? $refund->currency }}</strong> &middot; {{ $refund->created_at }} &middot; Admin #{{ $refund->admin_id }}
            <p class="mb-1">{{ $refund->reason }} @if($refund->bank_reference) &middot; Ref: {{ $refund->bank_reference }} @endif</p>
            <ul class="mb-0">@foreach($refund->vouchers as $voucher)<li>{{ $voucher['serial'] }} ({{ $voucher['type'] }}) &middot; Barcode i anuluar: {{ $voucher['old_identifier'] }}</li>@endforeach</ul>
        </div>
    @empty <p class="text-muted">Nuk ka rimbursime te regjistruara me kete funksion.</p> @endforelse
</div>
<script>
(() => {
    const choices = [...document.querySelectorAll('.refund-choice')];
    const amount = document.getElementById('amount');
    if (!amount) return;
    const remaining = Number(amount.max);
    const suggest = () => {
        const selected = choices.filter(el => el.checked && !el.disabled);
        if (!selected.length) { amount.value = ''; return; }
        if (selected.length === choices.length) { amount.value = remaining.toFixed(2); return; }
        const pricesKnown = choices.every(el => el.dataset.price !== '' && Number.isFinite(Number(el.dataset.price)));
        const currentTotal = choices.reduce((sum, el) => sum + Number(el.dataset.price), 0);
        // Current prices are only a suggestion when they reconcile with the remaining balance.
        amount.value = pricesKnown && Math.abs(currentTotal - remaining) < .005
            ? selected.reduce((sum, el) => sum + Number(el.dataset.price), 0).toFixed(2) : '';
    };
    choices.forEach(el => el.addEventListener('change', suggest));
    document.getElementById('select-unused')?.addEventListener('click', () => {
        choices.filter(el => !el.disabled).forEach(el => el.checked = true);
        suggest();
    });
})();
</script>
@endsection
