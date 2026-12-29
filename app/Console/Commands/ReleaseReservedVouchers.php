<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class ReleaseReservedVouchers extends Command
{
    protected $signature = 'vouchers:release-reserved-vouchers
        {--dry-run : Show what would be cleaned without making changes}
        {--hours=1 : Hours to wait before considering a reservation stale (ignored if --before is set)}
        {--before= : Fixed cutoff datetime (e.g. "2025-09-01 00:00:00")}
        {--batch-size=500 : Max rows to process per run (10-2000)}
        {--cutoff=pv : Which timestamp to use: pv (pivot), purchase, or voucher}
        {--include-no-payment : Also release reservations where there is no Credins row}
        {--delete-purchases : Also delete unsuccessful purchases after releasing/deleting pivot}
        {--force : Do not ask for interactive confirmation}';

    protected $description = 'Release vouchers from unsuccessful/abandoned payments and clean up purchase_voucher.';

    public function handle()
    {
        // Parse options
        $isDryRun          = (bool) $this->option('dry-run');
        $includeNoPayment  = (bool) $this->option('include-no-payment');
        $deletePurchases   = (bool) $this->option('delete-purchases');
        $force             = (bool) $this->option('force');

        $batchSize = (int) $this->option('batch-size');
        $batchSize = max(10, min(2000, $batchSize));

        $cutoffChoice = strtolower($this->option('cutoff') ?? 'pv');
        if (!in_array($cutoffChoice, ['pv', 'purchase', 'voucher'], true)) {
            $this->error('Invalid --cutoff. Use pv, purchase, or voucher.');
            return 1;
        }

        // Establish cutoff datetime
        $before = $this->option('before');
        if ($before) {
            try {
                $cutoffTime = Carbon::parse($before);
            } catch (\Throwable $e) {
                $this->error('Invalid --before datetime: ' . $e->getMessage());
                return 1;
            }
        } else {
            $hours = max(1, (int) $this->option('hours'));
            $cutoffTime = now()->subHours($hours);
        }

        $this->info('Starting vouchers release cleanup…');
        $this->line('- Mode: ' . ($isDryRun ? 'DRY RUN' : 'LIVE'));
        $this->line('- Cutoff: ' . $cutoffTime->format('Y-m-d H:i:s') . " (using {$cutoffChoice}.created_at)");
        $this->line('- Batch size: ' . $batchSize);
        $this->line('- Include purchases with NO Credins: ' . ($includeNoPayment ? 'YES' : 'NO'));
        $this->line('- Delete purchases after cleanup: ' . ($deletePurchases ? 'YES' : 'NO'));
        $this->newLine();

        try {
            $candidates = $this->findCandidates($cutoffTime, $cutoffChoice, $includeNoPayment, $batchSize);

            if ($candidates->isEmpty()) {
                $this->info('No releasable reservations found for the provided cutoff/conditions.');
                return 0;
            }

            if ($isDryRun) {
                $this->renderDryRun($candidates);
                return 0;
            }

            if (!$force && !$this->confirm("Proceed to release {$candidates->count()} reservations and clean related rows?")) {
                $this->info('Aborted by user.');
                return 0;
            }

            [$releasedVouchers, $deletedPivots, $deletedPurchases] = $this->releaseAndCleanup(
                $candidates,
                $deletePurchases
            );

            $this->info('Cleanup complete:');
            $this->line("- Vouchers released: {$releasedVouchers}");
            $this->line("- Pivot rows deleted: {$deletedPivots}");
            if ($deletePurchases) {
                $this->line("- Purchases deleted: {$deletedPurchases}");
            }

            Log::info('Reserved vouchers cleanup completed', [
                'released_vouchers' => $releasedVouchers,
                'deleted_pivots'    => $deletedPivots,
                'deleted_purchases' => $deletePurchases ? $deletedPurchases : 0,
            ]);

            return 0;
        } catch (\Throwable $e) {
            $this->error('Cleanup failed: ' . $e->getMessage());
            Log::error('Reserved vouchers cleanup failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return 1;
        }
    }

    /**
     * Query matching your SQL intent:
     * - v.is_reserved=1 and v.is_sold=0
     * - latest Credins row per orderid
     * - unsuccessful (status!=success OR result!=00 OR NULLs)
     * - optionally include purchases with NO Credins row at all
     * - cutoff on pv/purchase/voucher created_at (choose via --cutoff)
     */
    protected function findCandidates(Carbon $cutoffTime, string $cutoffChoice, bool $includeNoPayment, int $limit)
    {
        $cutoffColumn = match ($cutoffChoice) {
            'pv'       => 'pv.created_at',
            'purchase' => 'p.created_at',
            'voucher'  => 'v.created_at',
        };

        // Subquery: latest credins row per orderid
        $latestCredinsSub = DB::table('credins')
            ->select('orderid', DB::raw('MAX(id) as max_id'))
            ->groupBy('orderid');

        $q = DB::table('vouchers as v')
            ->join('purchase_voucher as pv', 'v.id', '=', 'pv.voucher_id')
            ->join('purchases as p', 'pv.purchase_id', '=', 'p.id')
            // join latest credins per orderid
            ->leftJoinSub($latestCredinsSub, 'cl', 'p.orderid', '=', 'cl.orderid')
            ->leftJoin('credins as c', 'c.id', '=', 'cl.max_id')
            ->where('v.is_reserved', 1)
            ->where('v.is_sold', 0)
            ->where($cutoffColumn, '<', $cutoffTime)
            ->where(function ($q) {
                $q->whereNull('c.source')
                    ->orWhere('c.source', '!=', 'bkt');
            })
            ->select([
                'v.id as voucher_id',
                'pv.id as pivot_id',
                'pv.purchase_id',
                'p.id as purchase_id',
                'p.orderid',
                'v.created_at as voucher_created_at',
                'pv.created_at as pivot_created_at',
                'p.created_at as purchase_created_at',
                'c.status as c_status',
                'c.result as c_result',
                'c.source as c_source',
                'c.id as credins_id',
            ])
            ->limit($limit)
			->orderby($cutoffColumn, 'asc')
			->orderby('v.id', 'asc');

        // Unsuccessful condition:
        $q->where(function ($q2) use ($includeNoPayment) {
            if ($includeNoPayment) {
                // include rows without ANY credins row
                $q2->whereNull('credins_id');
            }
            // or include unsuccessful payments
            $q2->orWhere(function ($q3) {
                $q3->where(function ($q4) {
                    $q4->where('c.status', '!=', 'success')
                        ->orWhereNull('c.status');
                })
                    ->orWhere(function ($q4) {
                        $q4->where('c.result', '!=', '00')
                            ->orWhereNull('c.result');
                    });
            });
        });

        return $q->get();
    }

    protected function renderDryRun($rows): void
    {
        $this->info('DRY RUN — the following reservations would be released:');
        $this->newLine();

        $headers = ['voucher_id', 'pivot_id', 'purchase_id', 'orderid', 'status', 'result', 'pv_created', 'p_created'];
        $data = $rows->take(50)->map(function ($r) {
            return [
                $r->voucher_id,
                $r->pivot_id,
                $r->purchase_id,
                $r->orderid,
                $r->c_status ?? '(null)',
                $r->c_result ?? '(null)',
                (string) $r->pivot_created_at,
                (string) $r->purchase_created_at,
            ];
        })->all();

        $this->table($headers, $data);
        if ($rows->count() > 50) {
            $this->line('… ' . ($rows->count() - 50) . ' more rows omitted');
        }

        // Totals
        $uniqueVouchers = $rows->pluck('voucher_id')->unique()->count();
        $uniquePivots   = $rows->pluck('pivot_id')->unique()->count();
        $uniquePurch    = $rows->pluck('purchase_id')->unique()->count();

        $this->newLine();
        $this->info('SUMMARY');
        $this->line("- Vouchers to release: {$uniqueVouchers}");
        $this->line("- Pivot rows to delete: {$uniquePivots}");
        $this->line("- Purchases affected: {$uniquePurch}");
    }

    /**
     * Do the release + cleanup in a transaction.
     * Order:
     *  1) release vouchers
     *  2) delete pivot rows
     *  3) optionally delete purchases (only those with no remaining pivot rows)
     */
    protected function releaseAndCleanup($rows, bool $deletePurchases): array
    {
        $voucherIds = $rows->pluck('voucher_id')->unique()->values();
        $pivotIds   = $rows->pluck('pivot_id')->unique()->values();
        $purchaseIds= $rows->pluck('purchase_id')->unique()->values();

        $releasedVouchers = 0;
        $deletedPivots    = 0;
        $deletedPurchases = 0;

        DB::beginTransaction();
        try {
            // 1) Release vouchers (only those still reserved & not sold)
            if ($voucherIds->isNotEmpty()) {
                $releasedVouchers = DB::table('vouchers')
                    ->whereIn('id', $voucherIds)
                    ->where('is_reserved', 1)
                    ->where('is_sold', 0)
                    ->update(['is_reserved' => 0]);
            }

            // 2) Delete pivot rows
            if ($pivotIds->isNotEmpty()) {
                $deletedPivots = DB::table('purchase_voucher')
                    ->whereIn('id', $pivotIds)
                    ->delete();
            }

            // 3) Optionally delete purchases that have no remaining pivot rows
            if ($deletePurchases && $purchaseIds->isNotEmpty()) {
                $stillReferenced = DB::table('purchase_voucher')
                    ->whereIn('purchase_id', $purchaseIds)
                    ->distinct()
                    ->pluck('purchase_id');

                $deletablePurchases = $purchaseIds->diff($stillReferenced);

                if ($deletablePurchases->isNotEmpty()) {
                    $deletedPurchases = DB::table('purchases')
                        ->whereIn('id', $deletablePurchases)
                        ->delete();
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return [$releasedVouchers, $deletedPivots, $deletedPurchases];
    }
}
