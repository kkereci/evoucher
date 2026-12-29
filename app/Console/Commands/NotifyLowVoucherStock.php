<?php

namespace App\Console\Commands;

use App\Models\DocumentType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Models\Voucher;
use App\Mail\LowVoucherStockNotification;

class NotifyLowVoucherStock extends Command
{
    protected $signature = 'vouchers:notify-low-stock {--emails= : Comma separated list of recipients to notify}';
    protected $description = 'Notify when any available voucher type falls below 100';

    public function handle()
    {
        $recipients = $this->resolveRecipients();

        if (empty($recipients)) {
            $this->warn('No recipients defined. Set ADMIN_EMAIL in .env or use --emails option.');
            Log::warning('Low stock notification skipped - no recipients configured.');
            return Command::SUCCESS;
        }

        $allTypes = DocumentType::pluck('value');

        $availableCounts = Voucher::query()
            ->where('is_sold', false)
            ->where('is_reserved', false)
            ->selectRaw('type, COUNT(*) as count')
            ->groupBy('type')
            ->pluck('count', 'type');

        $lowStockVouchers = $allTypes
            ->map(function ($type) use ($availableCounts) {
                $count = $availableCounts[$type] ?? 0;
                return ['type' => $type, 'count' => $count];
            })
            ->filter(fn ($item) => $item['count'] < 100)
            ->values();

        if ($lowStockVouchers->isNotEmpty()) {
            Mail::to($recipients)->send(new LowVoucherStockNotification($lowStockVouchers));
            Log::info('Low stock notification sent.', [
                'lowStockVouchers' => $lowStockVouchers,
                'recipients' => $recipients,
            ]);
            $this->info('Low stock notification sent.');
        } else {
            Log::info('Stock levels are sufficient. No notification sent.');
            $this->info('Stock levels are sufficient. No notification sent.');
        }
    }

    /**
     * Resolve email recipients combining CLI option and environment fallback.
     */
    protected function resolveRecipients(): array
    {
        $emailsOption = trim((string) $this->option('emails'));
        if (!empty($emailsOption)) {
            return collect(explode(',', $emailsOption))
                ->map(fn ($email) => trim($email))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $envEmails = env('ADMIN_EMAIL');
        if (!empty($envEmails)) {
            return collect(explode(',', $envEmails))
                ->map(fn ($email) => trim($email))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        return [];
    }
}
