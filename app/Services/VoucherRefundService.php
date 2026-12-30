<?php

namespace App\Services;

use App\Models\Credins;
use App\Models\History;
use App\Models\Purchase;
use App\Models\Voucher;
use App\Models\VoucherRefund;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VoucherRefundService
{
    public static function eligible(Voucher $voucher): bool
    {
        return $voucher->is_sold && !$voucher->is_reserved
            && !$voucher->scanned_at && !$voucher->scanned_by
            && !in_array(strtolower((string) $voucher->status), ['used', 'closed'], true);
    }

    public function record(int $purchaseId, array $voucherIds, int $amountMinor, string $reason, int $adminId, ?string $bankReference): VoucherRefund
    {
        $order = Purchase::findOrFail($purchaseId);
        return DB::transaction(function () use ($order, $voucherIds, $amountMinor, $reason, $adminId, $bankReference) {
            // Payment, purchase, then vouchers: serialize refund requests and payment confirmation.
            $payments = Credins::where('orderid', $order->orderid)->lockForUpdate()->get();
            $purchase = Purchase::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (!$purchase->orderid || $payments->count() !== 1 || Purchase::where('orderid', $purchase->orderid)->count() !== 1) {
                $this->reject('Transaksioni nuk ka nje pagese dhe blerje unike.');
            }
            $payment = $payments->first();
            if (strtolower($payment->status) !== 'success' || $payment->result !== '00' || !$payment->currency) {
                $this->reject('Vetem pagesat e konfirmuara me sukses mund te rimbursohen.');
            }

            $activeIds = $purchase->vouchers()->pluck('vouchers.id')->map(fn ($id) => (int) $id);
            $voucherIds = array_values(array_unique(array_map('intval', $voucherIds)));
            if (!$voucherIds || count(array_diff($voucherIds, $activeIds->all()))) {
                $this->reject('Kuponat e zgjedhur nuk i perkasin me kesaj blerjeje.');
            }
            $selected = Voucher::whereIn('id', $voucherIds)->orderBy('id')->lockForUpdate()->get();
            if ($selected->count() !== count($voucherIds)) {
                $this->reject('Kuponat e zgjedhur nuk u gjeten.');
            }
            foreach ($selected as $voucher) {
                if (!self::eligible($voucher) || $voucher->purchases()->count() !== 1) {
                    $this->reject('Kuponi '.$voucher->serial.' eshte perdorur, rezervuar ose ka lidhje te paqarta me blerjet.');
                }
            }

            $previous = (int) VoucherRefund::where('payment_id', $payment->id)->sum('amount_minor');
            $gross = (int) round((float) $payment->amount);
            $remaining = $gross - $previous;
            $full = $activeIds->count() === count($voucherIds);
            if ($amountMinor <= 0 || $amountMinor > $remaining || ($full && $amountMinor !== $remaining) || (!$full && $amountMinor >= $remaining)) {
                $this->reject('Shuma e rimbursimit nuk perputhet me shumen e mbetur dhe kuponat e zgjedhur.');
            }

            $snapshots = [];
            foreach ($selected as $voucher) {
                $old = $voucher->unique_identifier;
                do {
                    $code = Str::upper(Str::random(9));
                } while ($code === $old || Voucher::where('unique_identifier', $code)->exists()
                    || History::where('table_name', 'vouchers')->where('field_name', 'unique_identifier')->where('old_value', $code)->exists());

                $snapshots[] = ['id' => $voucher->id, 'serial' => $voucher->serial, 'type' => $voucher->type, 'old_identifier' => $old, 'new_identifier' => $code];
                $voucher->forceFill(['is_sold' => false, 'is_reserved' => false, 'status' => 'available', 'unique_identifier' => $code])->save();
                $purchase->vouchers()->detach($voucher->id);
            }

            $refund = VoucherRefund::create([
                'purchase_id' => $purchase->id, 'payment_id' => $payment->id, 'orderid' => $payment->orderid,
                'amount_minor' => $amountMinor, 'currency' => $payment->currency, 'admin_id' => $adminId,
                'bank_reference' => $bankReference, 'reason' => $reason, 'vouchers' => $snapshots,
            ]);
            if ($full) {
                // Keep the original gateway result and amounts; full refunds retain legacy status.
                $payment->update(['status' => 'refund']);
            }
            return $refund;
        }, 3);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['refund' => $message]);
    }
}
