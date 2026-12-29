<?php

namespace App\Console\Commands;

use App\Models\Credins;
use App\Services\CredinsService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CheckCredinsOrderStatus extends Command
{
    protected $signature = 'credins:check-pending {--hours=24 : Look back this many hours when selecting pending payments}';

    protected $description = 'Run ORDERSTATUS against SIA for recent Credins payments and retry voucher fulfilment when email delivery failed.';

    public function __construct(private readonly CredinsService $credinsService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $hours = (int)$this->option('hours');
        $hours = $hours > 0 ? $hours : 24;

        $now = Carbon::now();
        $cutoff = $now->copy()->subHours($hours);
        $upperBound = $now->copy()->subMinute();

        if ($cutoff->greaterThanOrEqualTo($upperBound)) {
            $this->info('Lookback window is less than one minute; adjust --hours to continue.');

            return self::SUCCESS;
        }

        $query = Credins::query()
            ->whereBetween('created_at', [$cutoff, $upperBound])
            ->where(function ($q) {
                $q->whereNull('source')
                    ->orWhere('source', '!=', 'bkt');
            })
            ->where(function ($q) {
                $q->whereNull('result')
                    ->orWhere('result', '!=', '00')
                    ->orWhere(function ($retry) {
                        $retry->where('status', 'success')
                            ->where('result', '00')
                            ->where('data', 'like', '%"manual_email_failed_at"%')
                            ->where('data', 'not like', '%"manual_email_sent_at"%');
                    });
            })
            ->orderBy('id');

        if (!$query->exists()) {
            $this->info('No pending Credins payments found for the selected time window.');

            return self::SUCCESS;
        }

        $processed = 0;

        $query->chunkById(50, function ($payments) use (&$processed) {
            foreach ($payments as $payment) {
                $processed++;
                $identifier = $payment->orderid ?? ('ID:' . $payment->id);

                if (
                    $payment->status === 'success' &&
                    $payment->result === '00' &&
                    $this->credinsService->needsVoucherFulfilment($payment)
                ) {
                    $finalize = $this->credinsService->finalizeSuccessfulPayment($payment);

                    if ($finalize['completed']) {
                        $this->info(sprintf('[%s] Voucher fulfilment retried for a successful payment.', $identifier));

                        if (!$finalize['mail_sent']) {
                            $this->warn(sprintf('[%s] %s', $identifier, $finalize['message'] ?? 'Email dispatch failed; check logs.'));
                        }
                    } elseif (!empty($finalize['message'])) {
                        $this->line(sprintf('[%s] %s', $identifier, $finalize['message']));
                    }

                    continue;
                }

                $previousStatus = $payment->status;
                $previousResult = $payment->result;

                $result = $this->credinsService->checkOrderStatus($payment);

                if (!$result['success']) {
                    $this->warn(sprintf(
                        '[%s] ORDERSTATUS check failed: %s',
                        $identifier,
                        $result['error'] ?? 'Unknown error'
                    ));

                    continue;
                }

                $fresh = $payment->fresh();
                $statusLabel = $fresh->status ?? 'null';
                $shouldFinalize = $this->credinsService->shouldFinalizeOrder(
                    $previousStatus,
                    $previousResult,
                    $fresh->status,
                    $fresh->result
                );
                $needsFulfilment = $this->credinsService->needsVoucherFulfilment($fresh);

                if (!empty($result['updated'])) {
                    if (($shouldFinalize || $needsFulfilment) && $statusLabel === 'success') {
                        $finalize = $this->credinsService->finalizeSuccessfulPayment($fresh);

                        if ($finalize['completed']) {
                            $this->info(sprintf('[%s] Payment finalised after manual check.', $identifier));

                            if (!$finalize['mail_sent']) {
                                $this->warn(sprintf('[%s] %s', $identifier, $finalize['message'] ?? 'Email dispatch failed; check logs.'));
                            }
                        } elseif (!empty($finalize['message'])) {
                            $this->line(sprintf('[%s] %s', $identifier, $finalize['message']));
                        }
                    }

                    $this->info(sprintf(
                        '[%s] Status updated to "%s"%s',
                        $identifier,
                        $statusLabel,
                        isset($fresh->result) ? " (result {$fresh->result})" : ''
                    ));
                } else {
                    if ($needsFulfilment && $statusLabel === 'success') {
                        $finalize = $this->credinsService->finalizeSuccessfulPayment($fresh);

                        if ($finalize['completed']) {
                            $this->info(sprintf('[%s] Payment finalised after manual check.', $identifier));

                            if (!$finalize['mail_sent']) {
                                $this->warn(sprintf('[%s] %s', $identifier, $finalize['message'] ?? 'Email dispatch failed; check logs.'));
                            }
                        } elseif (!empty($finalize['message'])) {
                            $this->line(sprintf('[%s] %s', $identifier, $finalize['message']));
                        }
                    }

                    $this->line(sprintf(
                        '[%s] No change (status is still "%s")',
                        $identifier,
                        $statusLabel
                    ));
                }
            }
        });

        $this->info(sprintf('Processed %d payment(s).', $processed));

        return self::SUCCESS;
    }
}
