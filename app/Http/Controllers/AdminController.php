<?php

namespace App\Http\Controllers;

use App\Exports\SalesReportExport;
use App\Exports\StatisticsSalesAndUsesExport;
use App\Exports\UsedVouchersByTypeExport;
use App\Exports\VoucherUsageDetailExport;
use App\Exports\VoucherTransactionsExport;
use App\Imports\VouchersImport;
use App\Mail\VoucherMail;
use App\Models\Credins;
use App\Models\Purchase;
use App\Models\Voucher;
use App\Services\CredinsService;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Collection;

class AdminController extends Controller
{
    protected CredinsService $credinsService;

    public function __construct(CredinsService $credinsService)
    {
        $this->credinsService = $credinsService;
    }

    public function index(Request $request)
    {
        $query = $this->voucherListQuery();
        $lastSales = Voucher::select('vouchers.*')
            ->join('purchase_voucher', 'vouchers.id', '=', 'purchase_voucher.voucher_id')
            ->join('purchases', 'purchases.id', '=', 'purchase_voucher.purchase_id')
            ->where('vouchers.is_sold', true)
            ->orderBy('purchases.id', 'desc')
            ->with('purchases.credins')
            ->take(10)
            ->get();
        $vouchers = $query->simplePaginate(15)->appends($request->query());

        // Compute all stock counters in one grouped query, not four queries per type.
        $voucherSummary = DB::table('vouchers')
            ->select('type')
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN is_sold = 1 THEN 1 ELSE 0 END) as sold,
                SUM(CASE WHEN is_sold = 0 AND is_reserved = 0 THEN 1 ELSE 0 END) as unsold,
                SUM(CASE WHEN is_sold = 0 AND is_reserved = 1 THEN 1 ELSE 0 END) as reserved,
                SUM(CASE WHEN scanned_at IS NOT NULL AND status <> 'closed' THEN 1 ELSE 0 END) as used,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as closed")
            ->groupBy('type')->orderBy('type')->get()
            ->map(fn ($row) => (array) $row)->all();
        return view('admin.dashboard', compact('vouchers', 'lastSales', 'voucherSummary'));
    }

    public function manualOrderStatus(Request $request)
    {
        $validated = $request->validate([
            'orderid' => 'required|string',
        ]);

        $orderId = trim($validated['orderid']);

        $payment = Credins::where('orderid', $orderId)->first();

        if (!$payment) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'Nuk u gjet asnjë pagesë me këtë ORDERID.')
                ->with('manual_status_details', [
                    'orderid' => $orderId,
                ])
                ->withInput($request->only('orderid'));
        }

        $previousStatus = $payment->status;
        $previousResult = $payment->result;

        $response = $this->credinsService->checkOrderStatus($payment);

        if (!$response['success']) {
            return redirect()->route('admin.dashboard')
                ->with('error', 'Kontrolli ORDERSTATUS dështoi: ' . ($response['error'] ?? 'Gabim i panjohur'))
                ->with('manual_status_details', [
                    'orderid' => $orderId,
                    'status' => $payment->status,
                    'result' => $payment->result,
                    'sia_result' => $response['data']['RESULT'] ?? null,
                ])
                ->withInput($request->only('orderid'));
        }

        $fresh = $payment->fresh();
        $details = [
            'orderid' => $fresh->orderid,
            'status' => $fresh->status,
            'result' => $fresh->result,
            'sia_result' => $response['data']['RESULT'] ?? null,
            'http_status' => $response['http_status'] ?? null,
        ];

        $shouldFinalize = $this->credinsService->shouldFinalizeOrder(
            $previousStatus,
            $previousResult,
            $fresh->status,
            $fresh->result,
            true
        );

        $message = sprintf(
            'ORDERSTATUS u ekzekutua. Statusi aktual: %s%s.',
            $fresh->status ?? 'null',
            $fresh->result ? " ({$fresh->result})" : ''
        );

        if ($shouldFinalize && $fresh->status === 'success') {
            $finalize = $this->credinsService->finalizeSuccessfulPayment($fresh, true);

            $details['mail_sent'] = $finalize['mail_sent'] ?? false;

            if ($finalize['completed']) {
                $message = 'Pagesa u azhurnua dhe e-mail-i me voucher u dërgua.';
                if (!$finalize['mail_sent'] && !empty($finalize['message'])) {
                    $message .= ' ' . $finalize['message'];
                }
            } else {
                $message = $finalize['message'] ?? 'Pagesa u azhurnua, por voucherët nuk u trajtuan.';
            }
        }

        $details['mail_sent'] = $details['mail_sent'] ?? false;

        return redirect()->route('admin.dashboard')
            ->with('success', $message)
            ->with('manual_status_details', $details)
            ->withInput($request->only('orderid'));
    }
    public function searchVouchers(Request $request)
    {
        $data = $request->validate([
            'query' => ['nullable', 'string', 'max:255'],
            'scope' => ['nullable', Rule::in(['all', 'serial', 'barcode', 'order', 'email', 'buyer'])],
            'type' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', Rule::in(['available', 'reserved', 'sold', 'used', 'closed'])],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $term = trim((string) ($data['query'] ?? ''));
        $scope = $data['scope'] ?? 'all';
        $perPage = (int) ($data['per_page'] ?? 15);
        $list = $this->voucherListQuery();
        if (!empty($data['type'])) {
            $list->where('vouchers.type', $data['type']);
        }
        match ($data['status'] ?? null) {
            'available' => $list->where('vouchers.is_sold', false)->where('vouchers.is_reserved', false),
            'reserved' => $list->where('vouchers.is_sold', false)->where('vouchers.is_reserved', true),
            'sold' => $list->where('vouchers.is_sold', true),
            'used' => $list->whereNotNull('vouchers.scanned_at')->where('vouchers.status', '<>', 'closed'),
            'closed' => $list->where('vouchers.status', 'closed'),
            default => null,
        };

        if ($term !== '') {
            // Escape wildcard literals. Code, order and email modes use indexed prefix lookups.
            $prefix = $this->literalLike($term) . '%';
            $contains = '%' . $this->literalLike($term) . '%';
            if ($scope === 'serial' || $scope === 'barcode') {
                $column = $scope === 'serial' ? 'vouchers.serial' : 'vouchers.unique_identifier';
                $list->whereRaw("$column LIKE ? ESCAPE '!'", [$prefix]);
            } else {
                $matchedPurchases = DB::table('purchases')->select('purchases.id');
                if ($scope === 'order' || $scope === 'email') {
                    $column = $scope === 'order' ? 'purchases.orderid' : 'purchases.email';
                    $matchedPurchases->whereRaw("$column LIKE ? ESCAPE '!'", [$prefix]);
                } else {
                    $matchedPurchases->where(function ($buyer) use ($contains, $term, $scope) {
                        if ($scope === 'all') {
                            $buyer->whereRaw("purchases.email LIKE ? ESCAPE '!'", [$contains])
                                  ->orWhereRaw("purchases.orderid LIKE ? ESCAPE '!'", [$contains]);
                        }
                        $buyer->orWhere(function ($names) use ($term) {
                            foreach (preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) as $part) {
                                $pattern = '%' . $this->literalLike($part) . '%';
                                $names->where(function ($name) use ($pattern) {
                                    $name->whereRaw("purchases.name LIKE ? ESCAPE '!'", [$pattern])
                                         ->orWhereRaw("purchases.surname LIKE ? ESCAPE '!'", [$pattern]);
                                });
                            }
                        });
                    });
                }
                // Materialize matching purchase IDs once; avoid a correlated buyer lookup per voucher.
                $matchingVoucherIds = DB::table('purchase_voucher')->select('voucher_id')
                    ->whereIn('purchase_id', $matchedPurchases);
                if ($scope === 'all') {
                    $list->where(function ($match) use ($contains, $matchingVoucherIds) {
                        $match->whereRaw("vouchers.serial LIKE ? ESCAPE '!'", [$contains])
                            ->orWhereRaw("vouchers.unique_identifier LIKE ? ESCAPE '!'", [$contains])
                            ->orWhereIn('vouchers.id', $matchingVoucherIds);
                    });
                } else {
                    $list->whereIn('vouchers.id', $matchingVoucherIds);
                }
            }
        }
        // No exact COUNT(*) on every search; only fetch one extra row for Next.
        $vouchers = $list->simplePaginate($perPage)->appends($request->only('query', 'scope', 'type', 'status', 'per_page'));

        $vouchers->getCollection()->transform(function ($voucher) {
            $purchase = $voucher->purchases->first();

            // Log warning if voucher has multiple purchases
            if ($voucher->purchases->count() > 1) {
                Log::warning('Voucher has multiple purchases - data integrity issue', [
                    'voucher_id' => $voucher->id,
                    'purchase_count' => $voucher->purchases->count(),
                    'purchase_ids' => $voucher->purchases->pluck('id')->toArray()
                ]);
            }

            return [
                'id' => $voucher->id,
                'serial' => $voucher->serial,
                'unique_identifier' => $voucher->unique_identifier,
                'type_description' => $voucher->type_description,
                'is_sold' => (bool) $voucher->is_sold,
                'is_reserved' => (bool) $voucher->is_reserved,
                'status' => $voucher->status,
                'scanned_by' => $voucher->scanned_by,
                'scanned_at' => $voucher->scanned_at ? Carbon::parse($voucher->scanned_at)->format('Y-m-d H:i:s') : null,
                'purchase_count' => $voucher->purchases->count(),
                'purchase' => $purchase ? [
                    'id' => $purchase->id,
                    'email' => $purchase->email,
                    'name' => $purchase->name,
                    'surname' => $purchase->surname,
                    'created_at' => optional($purchase->created_at)->format('Y-m-d H:i:s'),
                    'orderid' => $purchase->orderid,
                    'credins' => $purchase->credins ? [
                        'status' => $purchase->credins->status,
                    ] : null,
                ] : null
            ];
        });

        return response()->json([
            'data' => $vouchers->items(),
            'meta' => [
                'current_page' => $vouchers->currentPage(),
                'has_more' => $vouchers->hasMorePages(),
                'per_page' => $vouchers->perPage(),
                'from' => $vouchers->firstItem(),
                'to' => $vouchers->lastItem(),
            ],
            'links' => [
                'first' => $vouchers->url(1),
                'prev' => $vouchers->previousPageUrl(),
                'next' => $vouchers->nextPageUrl(),
            ],
        ]);
    }

    private function voucherListQuery()
    {
        return Voucher::query()->select('vouchers.id', 'vouchers.serial', 'vouchers.unique_identifier',
                'vouchers.type', 'vouchers.is_sold', 'vouchers.is_reserved', 'vouchers.status',
                'vouchers.scanned_at', 'vouchers.scanned_by', 'vouchers.created_at')
            ->with(['purchases:id,orderid,email,name,surname,created_at', 'purchases.credins:id,orderid,status,source'])
            ->orderByDesc('vouchers.created_at')->orderByDesc('vouchers.id');
    }

    private function literalLike(string $term): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
    }

    public function statistics(Request $request)
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $fromInput = $request->input('from');
        $toInput = $request->input('to');

        $fromDate = $fromInput
            ? Carbon::parse($fromInput)->startOfDay()
            : Carbon::now()->subDays(6)->startOfDay();

        $toDate = $toInput
            ? Carbon::parse($toInput)->endOfDay()
            : Carbon::now()->endOfDay();

        $purchasesByDate = Purchase::join('credins', 'credins.orderid', '=', 'purchases.orderid')
            ->whereBetween('purchases.created_at', [$fromDate, $toDate])
            ->whereIn('credins.status', ['success', 'SUCCESS'])
            ->selectRaw('DATE(purchases.created_at) as date, COUNT(DISTINCT purchases.id) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('total', 'date');

        $scansByDate = Voucher::selectRaw('DATE(scanned_at) as date, COUNT(*) as total')
            ->whereNotNull('scanned_at')
            ->whereBetween('scanned_at', [$fromDate, $toDate])
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('total', 'date');

        $archivedByDate = Voucher::selectRaw('DATE(updated_at) as date, COUNT(*) as total')
            ->where('status', 'closed')
            ->whereBetween('updated_at', [$fromDate, $toDate])
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('total', 'date');

        $dailyStats = collect($purchasesByDate->keys())
            ->merge($scansByDate->keys())
            ->merge($archivedByDate->keys())
            ->unique()
            ->sortDesc()
            ->map(function ($date) use ($purchasesByDate, $scansByDate, $archivedByDate) {
                return [
                    'date' => $date,
                    'formatted_date' => Carbon::parse($date)->format('d.m.Y'),
                    'purchases' => (int) $purchasesByDate->get($date, 0),
                    'scans' => (int) $scansByDate->get($date, 0),
                    'archived' => (int) $archivedByDate->get($date, 0),
                ];
            });

        $totals = [
            'purchases' => (int) $purchasesByDate->sum(),
            'scans' => (int) $scansByDate->sum(),
            'archived' => (int) $archivedByDate->sum(),
        ];

        $filters = [
            'from' => $fromDate->toDateString(),
            'to' => $toDate->toDateString(),
        ];

        return view('admin.statistics', compact('dailyStats', 'totals', 'filters'));
    }

    public function exportStatisticsReport(Request $request)
    {
        $request->validate([
            'report' => ['required', Rule::in(['sales_uses', 'used_by_type', 'usage_details', 'voucher_transactions', 'voucher_refunds'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $from = $request->input('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : Carbon::now()->subDays(6)->startOfDay();

        $to = $request->input('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : Carbon::now()->endOfDay();

        $reportType = $request->input('report');

        $export = match ($reportType) {
            'sales_uses' => new StatisticsSalesAndUsesExport($from, $to),
            'used_by_type' => new UsedVouchersByTypeExport($from, $to),
            'usage_details' => new VoucherUsageDetailExport($from, $to),
            'voucher_transactions' => new VoucherTransactionsExport($from, $to),
            'voucher_refunds' => new \App\Exports\VoucherRefundsExport($from, $to),
        };

        $filename = match ($reportType) {
            'sales_uses' => sprintf('raport_shitje_perdorime_%s_%s.xlsx', $from->format('Ymd'), $to->format('Ymd')),
            'used_by_type' => sprintf('raport_perdorur_sipas_llojit_%s_%s.xlsx', $from->format('Ymd'), $to->format('Ymd')),
            'usage_details' => sprintf('raport_vouchers_detajuar_%s_%s.xlsx', $from->format('Ymd'), $to->format('Ymd')),
            'voucher_transactions' => sprintf('raport_transaksione_vouchers_%s_%s.xlsx', $from->format('Ymd'), $to->format('Ymd')),
            'voucher_refunds' => sprintf('raport_rimbursime_%s_%s.xlsx', $from->format('Ymd'), $to->format('Ymd')),
        };

        return Excel::download($export, $filename);
    }

    public function transactions(Request $request)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $search = trim((string) $request->input('search', ''));
        $search = $search === '' ? null : $search;

        $transactionsQuery = Credins::query()
            ->select('credins.*')
            ->addSelect(['purchase_id' => Purchase::select('id')->whereColumn('purchases.orderid', 'credins.orderid')->limit(1)])
            ->withSum('refunds', 'amount_minor');

        if ($search) {
            $transactionsQuery->where(function ($query) use ($search) {
                $query->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$search}%"])
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('orderid', 'like', "%{$search}%")
                    ->orWhere('source', 'like', "%{$search}%")
                    ->orWhere('channel', 'like', "%{$search}%");
            });
        }

        $successfulTransactions = (clone $transactionsQuery)->whereIn('status', ['success', 'SUCCESS']);

        $totals = [
            'count' => $successfulTransactions->count(),
            'amount' => $this->toMajorUnits((clone $successfulTransactions)->sum(DB::raw('credins.amount - COALESCE((SELECT SUM(amount_minor) FROM voucher_refunds WHERE payment_id = credins.id), 0)'))),
            'currency' => $this->resolveCurrencyLabel(
                (clone $successfulTransactions)
                    ->select('currency')
                    ->whereNotNull('currency')
                    ->distinct()
                    ->pluck('currency')
            ),
        ];

        $transactions = $transactionsQuery
            ->orderByDesc('created_at')
            ->paginate(25)
            ->appends($request->only('search'));

        $transactions->getCollection()->transform(function ($item) {
            $item->formatted_currency = $this->resolveCurrencyLabel(collect([$item->currency]));
            $item->display_amount = $this->toMajorUnits($item->amount);
            $item->display_refund = $this->toMajorUnits(strtolower($item->status) === 'refund' ? $item->amount : ($item->refunds_sum_amount_minor ?? 0));
            $item->display_net = $item->display_amount === null || !in_array(strtolower($item->status), ['success', 'refund'], true) ? null : max(0, $item->display_amount - $item->display_refund);
            return $item;
        });

        $filters = [
            'search' => $search,
        ];

        return view('admin.transactions', compact('transactions', 'filters', 'totals'));
    }
    
    protected function resolveCurrencyLabel($currencies)
    {
        $map = [
            '008' => 'ALL',
            'ALL' => 'ALL',
            'LEK' => 'ALL',
            'LEKE' => 'ALL',
            '978' => 'EUR',
            'EUR' => 'EUR',
            '840' => 'USD',
            'USD' => 'USD',
        ];

        $values = collect($currencies instanceof Collection ? $currencies->all() : (is_array($currencies) ? $currencies : [$currencies]))
            ->filter()
            ->map(fn ($currency) => strtoupper(trim((string) $currency)))
            ->unique()
            ->values();

        if ($values->isEmpty()) {
            return null;
        }

        if ($values->count() > 1) {
            return 'Multiple';
        }

        $currency = $values->first();

        return $map[$currency] ?? $currency;
    }

    protected function toMajorUnits($amount): ?float
    {
        if ($amount === null) {
            return null;
        }

        return round(((float) $amount) / 100, 2);
    }

    public function removeScan($id)
    {
        try {
            $voucher = Voucher::findOrFail($id);
            $voucher->scanned_at = null;
            $voucher->scanned_by = null;
            $voucher->save();

            Log::info('Removed scan by from voucher.', [
                'voucher' => $voucher->serial,
                'user' => auth()->user()->id,
            ]);

            return redirect()->route('admin.dashboard')
                ->with('success', 'Voucheri tani mund te ri-skanohet.');
        } catch (\Exception $e) {
            Log::error('Voucher attempt to mark as unscanned failed.', [
                'voucher_id' => $id,
                'user'       => auth()->user()->id,
                'error'      => $e->getMessage(),
            ]);

            return redirect()->route('admin.dashboard')
                ->with('error', 'Failed to mark as unscanned. ' . $e->getMessage());
        }
    }

    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:csv,txt|max:2048',
        ]);

        try {
            $file = $request->file('file');
            Excel::import(new VouchersImport, $file);

            Log::info('Vouchers import successfully processed.', [
                'file' => $file->getClientOriginalName(),
                'user' => auth()->user(),
            ]);

            return back()->with('success', 'Serialet u ngarkuan me sukses!');
        } catch (\Exception $e) {
            Log::error('Vouchers import failed.', [
                'file'  => $request->file('file')->getClientOriginalName(),
                'user'  => auth()->user(),
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Import error: ' . $e->getMessage());
        }
    }


    public function resendEmail(Request $request, $id)
    {
        $voucher = Voucher::with('purchases')->findOrFail($id);

        if (!$voucher->is_sold || $voucher->purchases->isEmpty()) {
            Log::warning('Resend email failed: voucher unsold or missing purchase info.', [
                'voucher_id' => $id,
            ]);

            return redirect()->route('admin.dashboard')
                ->with('error', 'Cannot resend email for unsold vouchers.');
        }

        $request->validate([
            'custom_email' => 'nullable|email'
        ]);

        $purchase = $voucher->purchases->first();
        $vouchers = $purchase->vouchers;
        $buyerName = trim($purchase->name . ' ' . $purchase->surname);

        $recipientEmail = $request->input('custom_email') ?: $purchase->email;

        try {
            $payment = Credins::where('orderid', $purchase->orderid)->first();

            if ($payment) {
                $mailResult = $this->credinsService->sendVoucherEmail(
                    $payment,
                    $purchase,
                    $vouchers,
                    $recipientEmail,
                    'admin-resend'
                );

                if (!$mailResult['sent']) {
                    throw new \RuntimeException($mailResult['error'] ?? 'Voucher email failed to send.');
                }
            } else {
                Mail::to($recipientEmail)->send(new VoucherMail($vouchers, $buyerName));
            }

            Log::info('Voucher email resent successfully.', [
                'voucher_id' => $id,
                'email'      => $recipientEmail,
                'buyer_name' => $buyerName,
                'user'       => auth()->user(),
            ]);

            return redirect()->route('admin.dashboard')
                ->with('success', 'Email u ridërgua me sukses!');
        } catch (\Exception $e) {
            Log::error('Failed to resend voucher email.', [
                'voucher_id' => $id,
                'user'       => auth()->user(),
                'error'      => $e->getMessage(),
            ]);

            return redirect()->route('admin.dashboard')
                ->with('error', 'Dështoi ridërgimi i emailit. ' . $e->getMessage());
        }
    }



    public function downloadUndownloaded()
    {
        $undownloadedFiles = Voucher::where('is_sold', true)
            ->where('is_downloaded', false)
            ->get();

        $csv = "Serial,Type\n";
        foreach ($undownloadedFiles as $file) {
            $csv .= "{$file->serial},{$file->type_description}\n";
        }

        Voucher::whereIn('id', $undownloadedFiles->pluck('id'))->update(['is_downloaded' => true]);

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, "evoucher_sales_" . date('y-m-d h:i:s') . ".csv");
    }

    public function export(Request $request)
    {
        $request->validate([
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);

        return Excel::download(
            new \App\Exports\SalesReportExport($request->from, $request->to),
            "e-kupon_report_" . $request->from . "-" . $request->to . ".xlsx"
        );
    }
}
