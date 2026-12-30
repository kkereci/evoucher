<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use App\Models\VoucherRefund;
use App\Services\VoucherRefundService;
use Illuminate\Http\Request;

class VoucherRefundController extends Controller
{
    public function show(int $id)
    {
        $purchase = Purchase::with(['vouchers.documentType', 'credins'])->findOrFail($id);
        $refunds = VoucherRefund::where('purchase_id', $purchase->id)->latest('id')->get();
        $remaining = max(0, (int) round((float) $purchase->credins?->amount) - $refunds->sum('amount_minor'));
        return view('admin.refunds', compact('purchase', 'refunds', 'remaining'));
    }

    public function store(Request $request, int $id, VoucherRefundService $service)
    {
        $data = $request->validate([
            'voucher_ids' => ['required', 'array', 'min:1'],
            'voucher_ids.*' => ['required', 'integer', 'distinct'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:100000000'],
            'reason' => ['required', 'string', 'max:1000'],
            'bank_reference' => ['nullable', 'string', 'max:255'],
            'bank_confirmed' => ['accepted'],
        ]);
        $service->record($id, $data['voucher_ids'], (int) round((float) $data['amount'] * 100), $data['reason'], (int) auth()->id(), $data['bank_reference'] ?? null);
        return redirect()->route('admin.refunds.show', $id)->with('success', 'Rimbursimi u regjistrua. Kuponat e zgjedhur u kthyen ne gjendje me barcode te rinj.');
    }
}
