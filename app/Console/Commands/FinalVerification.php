<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use App\Models\Voucher;
use Illuminate\Support\Facades\Log;

class FinalVerification extends Command
{
    protected $signature = 'vouchers:verify';
    protected $description = 'Verify used vouchers with the external system';

    public function handle()
    {
        $usedVouchers = Voucher::where('status', 'used')->pluck('serial')->toArray();
        Log::info('Sending used vouchers for verification.', ['vouchers' => $usedVouchers]);

        $response = Http::post(env('FINAL_VERIFICATION_URL'), $usedVouchers);

        if ($response->successful()) {
            $verifiedCodes = collect($response->json())->pluck('voucherSn')->toArray();
            Voucher::whereIn('serial', $verifiedCodes)->update(['status' => 'closed']);
            Log::info(count($verifiedCodes) . ' vouchers verified and closed.', ['verifiedVouchers' => $verifiedCodes]);
            $this->info(count($verifiedCodes) . ' vouchers verified and closed.');
        } else {
            Log::error('Failed to verify vouchers.', ['response' => $response->body()]);
            $this->error('Failed to verify vouchers. API Response: ' . $response->body());
        }
    }
}
