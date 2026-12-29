<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Jobs\ProcessVoucherJob;

class FetchVouchers extends Command
{
    protected $signature = 'vouchers:fetch';
    protected $description = 'Fetch vouchers from the external API';

    public function handle()
    {
        $url = env('FETCH_VOUCHERS_URL');
        $response = Http::get($url);
        Log::channel('vouchers')->info('Fetching vouchers from API', ['url' => $url]);

        if ($response->successful()) {
            $vouchers = $response->json();

            foreach (array_chunk($vouchers, 100) as $voucherChunk) {
                foreach ($voucherChunk as $data) {
                    ProcessVoucherJob::dispatch($data['voucherSn'], $data['type'])
                        ->onQueue('vouchers');
                }
            }

            Log::channel('vouchers')->info('Dispatched voucher jobs successfully.', ['count' => count($vouchers)]);
            $this->info('Vouchers queued for processing successfully.');
        } else {
            Log::channel('vouchers')->error('Failed to fetch vouchers.', ['response' => $response->body()]);
            $this->error('Failed to fetch vouchers.');
        }
    }
}
