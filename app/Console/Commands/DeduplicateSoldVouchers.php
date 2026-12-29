<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DeduplicateSoldVouchers extends Command
{
    protected $signature = 'vouchers:dedupe-sold
        {--dry-run : Show what would be deleted without changing data}
        {--limit=200 : Max voucher_ids with duplicates to process}
		{--min-age=30 : Only process vouchers whose newest pivot row is older than N minutes}
        {--delete-orphans : Delete purchases that end up with zero vouchers}
        {--force : Do not prompt for confirmation}';

    protected $description = 'Clean up duplicate purchase_voucher rows, preferring successful payments.';

    public function handle(): int
    {
        $dryRun        = (bool) $this->option('dry-run');
        $limit         = max(1, (int) $this->option('limit'));
        $deleteOrphans = (bool) $this->option('delete-orphans');
        $force         = (bool) $this->option('force');
		$minAgeMinutes = max(0, (int) $this->option('min-age'));
		$cutoff = now()->subMinutes($minAgeMinutes);

        // Find voucher_ids that have more than one pivot row
        $duplicateVoucherIds = DB::table('purchase_voucher as pv')
            ->select('pv.voucher_id')
            ->groupBy('pv.voucher_id')
            ->havingRaw('COUNT(*) > 1')
			->havingRaw('MAX(pv.created_at) <= ?', [$cutoff])
            ->limit($limit)
            ->pluck('pv.voucher_id');

        if ($duplicateVoucherIds->isEmpty()) {
            $this->info('No sold vouchers with duplicate relations found.');
            return 0;
        }

        // Latest successful credins row per orderid
        $latestSuccessCredins = DB::table('credins')
            ->select('orderid', DB::raw('MAX(id) as max_id'))
            ->where('status', 'success')
            ->where('result', '00')
            ->groupBy('orderid');

        $rows = DB::table('purchase_voucher as pv')
            ->join('vouchers as v', 'v.id', '=', 'pv.voucher_id')
            ->join('purchases as p', 'p.id', '=', 'pv.purchase_id')
            ->leftJoinSub($latestSuccessCredins, 'cl', 'p.orderid', '=', 'cl.orderid')
            ->leftJoin('credins as c', 'c.id', '=', 'cl.max_id')
            ->whereIn('pv.voucher_id', $duplicateVoucherIds)
			->where('pv.created_at', '<=', $cutoff)
            ->orderBy('pv.voucher_id')
            ->orderByDesc('c.id')
            ->orderBy('pv.created_at')
            ->select([
                'pv.id as pivot_id',
                'pv.voucher_id',
                'pv.purchase_id',
                'pv.created_at as pivot_created_at',
                'p.orderid',
                'p.created_at as purchase_created_at',
                'c.id as credins_id',
                'c.status as credins_status',
                'c.result as credins_result',
            ])
            ->get()
            ->groupBy('voucher_id');

        [$keepMap, $deleteIds, $affectedPurchaseIds] = $this->decideDeletions($rows);

        if ($deleteIds->isEmpty()) {
            $this->info('No deletions needed after evaluation.');
            return 0;
        }

        $this->table(
            ['voucher_id', 'keep_pivot_id', 'delete_pivot_ids', 'has_success'],
            $keepMap->map(function ($data, $voucherId) {
                return [
                    $voucherId,
                    $data['keep'],
                    implode(',', $data['delete']),
                    $data['has_success'] ? 'yes' : 'no',
                ];
            })->values()->all()
        );

        $this->info("Will delete {$deleteIds->count()} pivot rows across {$keepMap->count()} vouchers.");

        if ($dryRun) {
            $this->comment('Dry run: no changes made.');
            return 0;
        }

        if (!$force && !$this->confirm('Proceed with deletion?')) {
            $this->info('Aborted by user.');
            return 0;
        }

        $deletedPivots = 0;
        $deletedPurchases = 0;

        DB::beginTransaction();
        try {
            $deletedPivots = DB::table('purchase_voucher')
                ->whereIn('id', $deleteIds)
                ->delete();

            if ($deleteOrphans && $affectedPurchaseIds->isNotEmpty()) {
                $purchasesToDelete = DB::table('purchases as p')
                    ->leftJoin('purchase_voucher as pv', 'pv.purchase_id', '=', 'p.id')
                    ->whereIn('p.id', $affectedPurchaseIds)
                    ->whereNull('pv.id')
                    ->pluck('p.id');

                if ($purchasesToDelete->isNotEmpty()) {
                    $deletedPurchases = DB::table('purchases')
                        ->whereIn('id', $purchasesToDelete)
                        ->delete();
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Failed to deduplicate: ' . $e->getMessage());
            Log::error('Deduplicate sold vouchers failed', ['error' => $e->getMessage()]);
            return 1;
        }

        $this->info("Deleted pivot rows: {$deletedPivots}");
        if ($deleteOrphans) {
            $this->info("Deleted orphan purchases: {$deletedPurchases}");
        }

        Log::info('Deduplicate sold vouchers complete', [
            'deleted_pivots' => $deletedPivots,
            'processed_vouchers' => $keepMap->count(),
            'deleted_purchases' => $deletedPurchases,
        ]);

        return 0;
    }

    /**
     * Decide which pivot rows to keep/delete per voucher.
     *
     * Preference: keep a row with successful credins (status=success, result=00).
     * If none, keep the oldest pivot row.
     */
    private function decideDeletions(Collection $groupedRows): array
    {
        $keepMap = collect();
        $deleteIds = collect();
        $affectedPurchaseIds = collect();

        foreach ($groupedRows as $voucherId => $rows) {
            /** @var \Illuminate\Support\Collection $rows */
            $successRows = $rows->filter(function ($r) {
                return ($r->credins_status === 'success') && ($r->credins_result === '00');
            });

            if ($successRows->isNotEmpty()) {
                $keep = $successRows->sortByDesc('credins_id')->first();
                $hasSuccess = true;
            } else {
                $keep = $rows->sortBy('pivot_created_at')->first();
                $hasSuccess = false;
            }

            $toDelete = $rows->where('pivot_id', '!=', $keep->pivot_id)->pluck('pivot_id')->values();

            if ($toDelete->isEmpty()) {
                continue;
            }

            $keepMap[$voucherId] = [
                'keep' => $keep->pivot_id,
                'delete' => $toDelete->all(),
                'has_success' => $hasSuccess,
            ];

            $deleteIds = $deleteIds->merge($toDelete);
            $affectedPurchaseIds = $affectedPurchaseIds->merge($rows->pluck('purchase_id'));
        }

        return [$keepMap, $deleteIds->unique()->values(), $affectedPurchaseIds->unique()->values()];
    }
}
