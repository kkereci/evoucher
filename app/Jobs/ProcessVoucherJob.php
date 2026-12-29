<?php

namespace App\Jobs;

use App\Models\Voucher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessVoucherJob implements ShouldQueue
{

    use Queueable, Dispatchable, InteractsWithQueue, SerializesModels;
    protected $voucherSn;
    protected $type;


    /**
     * Create a new job instance.
     */
    public function __construct(string $voucherSn, string $type)
    {
        $this->voucherSn = $voucherSn;
        $this->type = $type;
    }


    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Log::info('Processing voucher', [
            'voucherSn' => $this->voucherSn,
            'type'      => $this->type,
        ]);

        try {
            Voucher::create([
                'serial' => $this->voucherSn,
                'type'   => $this->type,
                'status' => 'available',
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            Log::error('Failed to create voucher. Likely a duplicate or database error.', [
                'voucherSn' => $this->voucherSn,
                'type'      => $this->type,
                'error'     => $e->getMessage(),
            ]);

        }
    }
}
