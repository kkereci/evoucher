<?php

namespace App\Console\Commands;

use App\Models\Credins;
use App\Models\Purchase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReleaseExpiredBktReservations extends Command
{
    protected $signature = 'bkt:release-expired-reservations {--limit=500 : Maximum reservations to release per run}';

    protected $description = 'Release expired BKT S2S voucher reservations.';

    public function handle(): int
    {
        $limit = max(1, min(2000, (int) $this->option('limit')));

        $payments = Credins::where('source', 'bkt')
            ->where('status', 'pending')
            ->whereNotNull('reservation_expires_at')
            ->where('reservation_expires_at', '<=', now())
            ->orderBy('reservation_expires_at')
            ->limit($limit)
            ->get();

        if ($payments->isEmpty()) {
            $this->info('No expired BKT reservations found.');

            return self::SUCCESS;
        }

        $released = 0;

        foreach ($payments as $payment) {
            DB::transaction(function () use ($payment, &$released) {
                $lockedPayment = Credins::whereKey($payment->id)->lockForUpdate()->first();

                if (!$lockedPayment || $lockedPayment->status !== 'pending') {
                    return;
                }

                $purchase = Purchase::with('vouchers')->where('orderid', $lockedPayment->orderid)->first();

                if ($purchase) {
                    foreach ($purchase->vouchers as $voucher) {
                        if (!$voucher->is_sold) {
                            $voucher->update(['is_reserved' => false]);
                            $released++;
                        }
                    }

                    $purchase->vouchers()->detach();
                }

                $data = is_array($lockedPayment->data) ? $lockedPayment->data : [];
                $data['bkt_order_status'] = 'EXPIRED';
                $data['expired_at'] = now()->toIso8601String();

                $lockedPayment->update([
                    'status' => 'failed',
                    'result' => '410',
                    'data' => $data,
                ]);
            });
        }

        Log::channel('bkt')->info('Expired BKT reservations released.', [
            'reservations' => $payments->count(),
            'vouchers' => $released,
        ]);

        $this->info("Released {$released} voucher reservation(s) from {$payments->count()} BKT order(s).");

        return self::SUCCESS;
    }
}
