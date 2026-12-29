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
        $query = Voucher::with(['purchases.credins'])->orderBy('created_at', 'desc');
        $lastSales = Voucher::select('vouchers.*')
            ->join('purchase_voucher', 'vouchers.id', '=', 'purchase_voucher.voucher_id')
            ->join('purchases', 'purchases.id', '=', 'purchase_voucher.purchase_id')
            ->where('vouchers.is_sold', true)
            ->orderBy('purchases.id', 'desc')
            ->with('purchases')
            ->take(10)
            ->get();
        $vouchers = $query->paginate(10)->appends($request->query());

        $types = Voucher::select('type')->distinct()->pluck('type');

        $voucherSummary = [];
        foreach ($types as $type) {
            $total = Voucher::where('type', $type)->count();
            $sold = Voucher::where('type', $type)->where('is_sold', true)->count();
            $used = Voucher::where('type', $type)->whereNotNull('scanned_at')->whereNot('status', 'closed')->count();
            $closed = Voucher::where('type', $type)->where('status', 'closed')->count();
            $unsold = $total - $sold;

            $voucherSummary[] = [
                'type'   => $type,
                'total'  => $total,
                'unsold' => $unsold,
                'sold'   => $sold,
                'used'   => $used,
                'closed' => $closed,
            ];
        }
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
        $query = trim((string) $request->input('query', ''));
        $perPage = (int) $request->input('per_page', 15);
        $perPage = max(5, min(50, $perPage));

        $vouchers = Voucher::with('purchases.credins')
            ->when($query !== '', function ($voucherQuery) use ($query) {
                $voucherQuery->where(function ($q) use ($query) {
                    $q->where('serial', 'like', "%{$query}%")
                        ->orWhere('unique_identifier', 'like', "%{$query}%")
                        ->orWhereHas('purchases', function ($purchaseQuery) use ($query) {
                            $purchaseQuery->where('email', 'like', "%{$query}%")
                                ->orWhere('name', 'like', "%{$query}%")
                                ->orWhere('surname', 'like', "%{$query}%")
                                ->orWhere('orderid', 'like', "%{$query}%");
                        });
                });
            })
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->appends($request->only('query', 'per_page'));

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
                'is_sold' => $voucher->is_sold,
                'status' => $voucher->status,
                'scanned_by' => $voucher->scanned_by,
                'scanned_at' => $voucher->scanned_at ? Carbon::parse($voucher->scanned_at)->format('Y-m-d H:i:s') : null,
                'purchase_count' => $voucher->purchases->count(),
                'purchase' => $purchase ? [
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
                'last_page' => $vouchers->lastPage(),
                'per_page' => $vouchers->perPage(),
                'total' => $vouchers->total(),
                'from' => $vouchers->firstItem(),
                'to' => $vouchers->lastItem(),
            ],
            'links' => [
                'first' => $vouchers->url(1),
                'last' => $vouchers->url($vouchers->lastPage()),
                'prev' => $vouchers->previousPageUrl(),
                'next' => $vouchers->nextPageUrl(),
            ],
        ]);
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
            'report' => ['required', Rule::in(['sales_uses', 'used_by_type', 'usage_details', 'voucher_transactions'])],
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
        };

        $filename = match ($reportType) {
            'sales_uses' => sprintf('raport_shitje_perdorime_%s_%s.xlsx', $from->format('Ymd'), $to->format('Ymd')),
            'used_by_type' => sprintf('raport_perdorur_sipas_llojit_%s_%s.xlsx', $from->format('Ymd'), $to->format('Ymd')),
            'usage_details' => sprintf('raport_vouchers_detajuar_%s_%s.xlsx', $from->format('Ymd'), $to->format('Ymd')),
            'voucher_transactions' => sprintf('raport_transaksione_vouchers_%s_%s.xlsx', $from->format('Ymd'), $to->format('Ymd')),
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

        $transactionsQuery = Credins::query();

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
            'amount' => $this->toMajorUnits($successfulTransactions->sum('amount')),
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

    public function refundVoucher($id)
    {
        try {
            $voucher = Voucher::with(['purchases.vouchers', 'purchases.credins'])->findOrFail($id);

            // Check if voucher is eligible for refund
            if (!$voucher->is_sold) {
                return redirect()->route('admin.dashboard')
                    ->with('error', 'Ky voucher nuk është shitur dhe nuk mund të kthehet.');
            }

            $relatedVouchers = $voucher->purchases
                ->flatMap(fn ($purchase) => $purchase->vouchers)
                ->push($voucher)
                ->unique('id')
                ->values();

            $usedOrArchived = $relatedVouchers->filter(function ($relatedVoucher) {
                return $relatedVoucher->scanned_by || $relatedVoucher->status === 'closed';
            });

            if ($usedOrArchived->isNotEmpty()) {
                $serials = $usedOrArchived->pluck('serial')->implode(', ');

                return redirect()->route('admin.dashboard')
                    ->with('error', 'Ky transaksion përmban voucher-a të përdorura ose të arkivuara: ' . $serials . '.');
            }

            $voucherChanges = [];
            $refundedOrderIds = [];

            DB::beginTransaction();

            try {
                foreach ($relatedVouchers as $voucherToRelease) {
                    $oldUniqueIdentifier = $voucherToRelease->unique_identifier;

                    // Generate new unique identifier to invalidate the old one
                    do {
                        $newUniqueIdentifier = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 9));
                    } while (
                        $newUniqueIdentifier === $oldUniqueIdentifier ||
                        Voucher::where('unique_identifier', $newUniqueIdentifier)->exists()
                    );

                    // Make voucher available again and change unique identifier
                    $voucherToRelease->is_sold = false;
                    $voucherToRelease->is_reserved = false;
                    $voucherToRelease->status = 'available';
                    $voucherToRelease->unique_identifier = $newUniqueIdentifier;
                    $voucherToRelease->save();

                    // Detach voucher from all purchases it was associated with
                    $voucherToRelease->purchases()->detach();

                    $voucherChanges[] = [
                        'voucher_id' => $voucherToRelease->id,
                        'serial' => $voucherToRelease->serial,
                        'old_identifier' => $oldUniqueIdentifier,
                        'new_identifier' => $newUniqueIdentifier,
                    ];
                }

                foreach ($voucher->purchases as $purchase) {
                    $refundedOrderIds[] = $purchase->orderid;

                    if ($purchase->credins) {
                        $purchase->credins->update([
                            'result' => '08',
                            'status' => 'refund',
                        ]);
                    } else {
                        Log::warning('Voucher refund missing associated Credins transaction.', [
                            'voucher_serial' => $voucher->serial,
                            'purchase_id' => $purchase->id,
                            'orderid' => $purchase->orderid,
                            'admin_user' => auth()->user()->id,
                        ]);
                    }
                }

                $refundedOrderIds = array_values(array_unique($refundedOrderIds));

                DB::commit();
            } catch (\Exception $transactionException) {
                DB::rollBack();
                throw $transactionException;
            }

            Log::info('Voucher refunded successfully.', [
                'trigger_voucher_serial' => $voucher->serial,
                'voucher_changes' => $voucherChanges,
                'refunded_voucher_serials' => collect($voucherChanges)->pluck('serial')->all(),
                'refunded_orderids' => $refundedOrderIds,
                'admin_user' => auth()->user()->id,
            ]);

            return redirect()->route('admin.dashboard')
                ->with('success', 'Voucheri u kthye me sukses. Të gjithë voucher-at e transaksionit tani janë të disponueshëm për shitje sërisht.');

        } catch (\Exception $e) {
            Log::error('Voucher refund failed.', [
                'voucher_id' => $id,
                'admin_user' => auth()->user()->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('admin.dashboard')
                ->with('error', 'Dështoi kthimi i voucherit. ' . $e->getMessage());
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
