<?php

namespace App\Http\Controllers;

use App\Models\Credins;
use App\Models\DocumentType;
use App\Services\CredinsService;
use App\Imports\VouchersImport;
use App\Mail\VoucherMail;
use App\Models\Purchase;
use App\Models\Voucher;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Picqer\Barcode\BarcodeGeneratorPNG;

class VoucherController extends Controller
{
    protected $credinsService;

    public function __construct(CredinsService $credinsService)
    {
        $this->credinsService = $credinsService;
    }
    public function initiatePayment(Request $request)
    {
        $type = $request->input('type');
        $response = $this->credinsService->generatePaymentLink($type);

        if ($response['e']) {
            return back()->withErrors(['error' => $response['m']]);
        }

        return redirect($response['m']);
    }

    public function handleResponse(Request $request)
    {
        Log::info('URLMS Response:', ['response' => $request]);

        $response = $this->credinsService->registerResponse($request->all());
        if (!empty($response['refunded'])) {
            return response()->json(['message' => 'Refund recorded; payment unchanged.']);
        }
        Log::info('Received payment response', ['response' => $response]);

        $responseData = $request->query();

        $purchase = Purchase::where('orderid', $responseData['ORDERID'])->first();
        if (!$purchase) {
            Log::warning('Purchase record not found for order ID: ' . $responseData['ORDERID']);
            return redirect()->route('voucher.form')->with('error', 'Purchase record not found.');
        }

        $vouchers = $purchase->vouchers()->get();
        if ($vouchers->isEmpty()) {
            Log::error('Voucher query failed. No vouchers linked to purchase!', [
                'purchase_id' => $purchase->id,
                'expected_types' => $purchase->vouchers()->pluck('id')->toArray(),
            ]);
            return redirect()->route('voucher.form')->with('error', 'No vouchers found for this purchase.');
        }

        $resultDetails = $this->credinsService->analyzeResult($responseData['RESULT']);
        $locale = request()->getPreferredLanguage(['en', 'al']);
        app()->setLocale($locale);
        $message = $resultDetails[$locale] ?? $resultDetails['al'];

        if ($response['is_success']) {
            DB::beginTransaction();

            try {
                $lockedPayment = Credins::where('orderid', $purchase->orderid)->lockForUpdate()->firstOrFail();
                if ($lockedPayment->hasRecordedRefund()) {
                    DB::commit();
                    return response()->json(['message' => 'Refund recorded; payment unchanged.']);
                }
                $vouchers = $purchase->vouchers()->lockForUpdate()->get();
                Log::info('Vouchers before updating', [
                    'purchase_id' => $purchase->id,
                    'vouchers' => json_encode($vouchers->toArray())
                ]);

                $updatedVouchers = collect();

                foreach ($vouchers as $voucher) {
                    Log::info('Marking voucher as sold', ['voucher_id' => $voucher->id]);

                    $voucher->update([
                        'is_sold' => true,
                        'is_reserved' => false,
                    ]);

                    $voucher = $voucher->fresh();
                    $updatedVouchers->push($voucher);

                    Log::info('Voucher updated successfully', [
                        'voucher_id' => $voucher->id,
                        'is_sold' => $voucher->is_sold,
                        'unique_identifier' => $voucher->unique_identifier
                    ]);
                }

                DB::commit();

            } catch (\Exception $e) {
                DB::rollBack();
                Log::error('Failed to mark vouchers as sold', [
                    'error' => $e->getMessage(),
                    'purchase_id' => $purchase->id,
                    'vouchers_fetched' => $vouchers->pluck('id')->toArray()
                ]);
                return back()->with('error', 'Failed to process payment.');
            }

            try {
                $payment = Credins::where('orderid', $purchase->orderid)->first();

                if ($payment) {
                    $mailResult = $this->credinsService->sendVoucherEmail(
                        $payment,
                        $purchase,
                        $updatedVouchers,
                        null,
                        'payment-callback'
                    );

                    if (!$mailResult['sent']) {
                        throw new \RuntimeException($mailResult['error'] ?? 'Voucher email failed to send.');
                    }
                } else {
                    Mail::to($purchase->email)->send(new VoucherMail($updatedVouchers, $purchase->name));
                }

                foreach ($updatedVouchers as $voucher) {
                    Log::channel('vouchers')->info('Payment successful by ' . $purchase->email . ' for voucher ' . $voucher->unique_identifier . ' with order ID ' . $purchase->orderid);
                }
            } catch (\Throwable $mailException) {
                Log::error('Failed to send voucher email', [
                    'error' => $mailException->getMessage(),
                    'purchase_id' => $purchase->id,
                    'email' => $purchase->email,
                ]);
            }

            Log::info('Debugging Vouchers Before PDF', [
                'purchase_id' => $purchase->id,
                'vouchers_count' => $updatedVouchers->count(),
                'vouchers_data' => json_encode($updatedVouchers->toArray()),
            ]);

            // Generate barcodes for each voucher (like in downloadVoucher method)
            $barcodes = [];

            foreach ($updatedVouchers as $voucher) {
                $barcodeGenerator = new BarcodeGeneratorPNG();
                $barcodeBinary = $barcodeGenerator->getBarcode(
                    $voucher->unique_identifier,
                    $barcodeGenerator::TYPE_CODE_128
                );

                $barcodes[] = [
                    'voucher' => $voucher,
                    'barcodeBase64' => base64_encode($barcodeBinary),
                ];
            }

            $purchaseDate = $purchase->created_at;
            $pdf = PDF::loadView('emails.voucher_pdf', [
                'vouchersWithBarcodes' => $barcodes,
                'buyerName' => $purchase->name,
                'purchaseDate' => $purchaseDate,
            ])->setPaper('a4');

            // Generate PDF output first (this is when files are actually accessed)
            $pdfOutput = $pdf->output();

            return new Response($pdfOutput, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="voucher.pdf"',
            ]);
        }

        return response()->json(['message' => 'Order updated'], 200);
    }

    public function result(Request $request)
    {
        $orderid = $request->query('orderid');
        $purchase = Purchase::where('orderid', $orderid)->first();

        if (!$purchase) {
            return redirect()->route('voucher.form')->with('error', 'Purchase not found.');
        }

        return view('voucher.result', [
            'voucher' => $purchase->vouchers->first()?->unique_identifier ?? 'ERROR-MULTIPLE-VOUCHERS',
            'status' => $request->session()->get('status'),
            'message' => $request->session()->get('message'),
            'is_success' => $request->session()->get('status') === 'success',
        ]);
    }
    public function handleSuccess(Request $request)
    {
        $response = $request->query();
        $payment = Credins::where('uid', $response['uid'])
            ->where('status', 'success')
            ->where('result', '00')
            ->first();

        if (!$payment) {
            return redirect()->route('voucher.form')->with('error', 'Pagesa nuk është konfirmuar ende. Në disa raste do pak kohë të azhornohet. Ju do të njoftoheni me e-mail sapo pagesa të jetë kryer me sukses.');
        }
        Log::channel('vouchers')->info('Success handled for voucher with UID ' . $response['uid']);
        return redirect()->route('payment.success', ['uid' => $response['uid']]);
    }

    public function handleFail(Request $request)
    {
        $uid = $request->query('uid');

        if (!$uid) {
            Log::warning('Payment failed: UID not provided.');
            return redirect()->route('voucher.form')->with('error', 'Pagesa dështoi. Ju lutem provoni përsëri.');
        }
        return DB::transaction(function () use ($uid) {
        $credins = Credins::where('uid', $uid)->whereNotNull('result')->lockForUpdate()->first();

        if (!$credins) {
            Log::warning("Payment failed: No Credins record found for UID {$uid}");
            return redirect()->route('voucher.form')->with('error', 'Pagesa dështoi. Ju lutem provoni përsëri.');
        }

        // A browser failure return must never detach successful or refunded vouchers.
        if (strtolower((string) $credins->status) === 'success' || $credins->hasRecordedRefund()) {
            return redirect()->route('voucher.form')->with('error', 'Payment already completed or refunded.');
        }
        $resultCode = $credins->result;
        $message = app(CredinsService::class)->analyzeResult($resultCode)['al'] ?? 'Pagesa dështoi.';

        if ($credins->orderid) {
            $purchase = Purchase::where('orderid', $credins->orderid)->first();

            if ($purchase) {
                $voucherIds = $purchase->vouchers()->pluck('vouchers.id');

                Voucher::whereIn('id', $voucherIds)->update(['is_reserved' => 0]);

                $purchase->vouchers()->detach();
                Log::info("Payment failed", [
                    'uid' => $uid,
                    'user_id' => optional(auth()->user())->id,
                    'orderid' => $credins->orderid,
                    'result_code' => $credins->result,
                    'result_message' => $message,
                    'released_vouchers' => $voucherIds->toArray(),
                    'timestamp' => now()->toDateTimeString(),
                ]);
            }
        }

        return redirect()->route('voucher.form')->with('error', $message);
        });
    }

    public function purchase(Request $request)
    {
        Log::info('Initiating voucher purchase', [
            'documents' => $request->input('documents'),
            'name' => $request->input('name'),
            'email' => $request->input('email'),
        ]);

        $request->validate([
            'country' => 'required|string',
            'documents' => 'required|array|min:1',
            'documents.*' => 'integer|min:0|max:4',
            'name' => 'required|string|max:255',
            'surname' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'confirm_email' => 'required|same:email',
            'terms' => 'accepted',
        ]);

        $documentIds = array_keys($request->documents);
        $documentTypes = DocumentType::enabled()->whereIn('id', $documentIds)->get();

        if (count($documentTypes) !== count($documentIds)) {
            Log::warning('Invalid document types selected', [
                'types' => $documentIds,
            ]);
            return back()->with('error', 'One or more selected document types are invalid.');
        }

        DB::beginTransaction();

        try {
            $vouchers = collect();
            $currency = null;
            $totalPrice = 0;

            $sessionId = session()->getId();

            foreach ($documentTypes as $docType) {
                $count = (int) $request->documents[$docType->id];

                // ATOMIC VOUCHER RESERVATION - RACE CONDITION FIX
                $reservationTimestamp = now();
                $reservedCount = DB::table('vouchers')
                    ->where('type', $docType->value)
                    ->where('is_sold', false)
                    ->where('is_reserved', false)
                    ->limit($count)
                    ->update([
                        'is_reserved' => true,
                        'updated_at' => $reservationTimestamp
                    ]);

                if ($reservedCount < $count) {
                    DB::rollBack();
                    Log::warning('Insufficient vouchers for type - atomic reservation failed', [
                        'type' => $docType->value,
                        'requested' => $count,
                        'reserved' => $reservedCount,
                        'session' => $sessionId
                    ]);
                    return back()->with('error', "Not enough vouchers available for {$docType->value}. Only {$reservedCount} available.");
                }

                // Get the vouchers we just reserved using the exact timestamp
                $reservedVouchers = Voucher::where('type', $docType->value)
                    ->where('is_reserved', true)
                    ->where('is_sold', false)
                    ->where('updated_at', $reservationTimestamp)
                    ->limit($count)
                    ->get();

                if ($reservedVouchers->count() !== $count) {
                    DB::rollBack();
                    Log::error('Mismatch in reserved vouchers count', [
                        'expected' => $count,
                        'actual' => $reservedVouchers->count(),
                        'type' => $docType->value,
                        'session' => $sessionId
                    ]);
                    return back()->with('error', 'System error during voucher reservation. Please try again.');
                }

                $vouchers = $vouchers->merge($reservedVouchers);

                if ($currency === null) {
                    $currency = $docType->currency;
                } elseif ($currency !== $docType->currency) {
                    DB::rollBack();
                    Log::warning('Attempted purchase with mixed currencies', [
                        'currencies' => [$currency, $docType->currency],
                    ]);
                    return back()->with('error', 'You cannot combine document types with different currencies.');
                }

                $totalPrice += $docType->price * $count;
            }

            $purchase = Purchase::create([
                'name' => $request->name,
                'surname' => $request->surname,
                'email' => $request->email,
                'price' => $totalPrice,
                'currency' => $currency,
            ]);

            Log::channel('vouchers')->info('Purchase created', ['purchase_id' => $purchase->id]);

            foreach ($vouchers as $voucher) {
                $purchase->vouchers()->attach($voucher->id);
                Log::channel('vouchers')->info('Voucher attached to purchase', [
                    'voucher_id' => $voucher->id,
                    'purchase_id' => $purchase->id
                ]);
            }

            $paymentResponse = $this->credinsService->generatePaymentLink($purchase);

            if ($paymentResponse['e']) {
                Log::error('Failed to generate payment link', [
                    'purchase_id' => $purchase->id,
                    'error' => $paymentResponse['m'],
                ]);

                foreach ($vouchers as $voucher) {
                    $voucher->update(['is_reserved' => false]);
                }

                $purchase->delete();
                DB::rollBack();

                return back()->with('error', $paymentResponse['m']);
            }

            DB::commit();


            Log::channel('payments')->info('Payment link generated successfully', [
                'purchase_id' => $purchase->id,
                'payment_link' => $paymentResponse['m'],
            ]);

            return redirect($paymentResponse['m']);

        } catch (\Exception $e) {
            DB::rollBack();

            foreach ($vouchers as $voucher) {
                $voucher->update(['is_reserved' => false]);
            }

            Log::error('Purchase process failed', [
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'Purchase failed. Please try again.');
        }
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:csv,txt',
        ]);

        try {
            Excel::import(new VouchersImport, $request->file('file'));
            Log::info('Vouchers imported successfully', ['vouchers' => $request->file('file') . ' by ' . auth()->user()->id]);
            return back()->with('success', 'Vouchers Imported Successfully');
        } catch (\Maatwebsite\Excel\Validators\ValidationException $e) {
            $failures = $e->failures();

            $errors = [];
            foreach ($failures as $failure) {
                $errors[] = 'Row ' . $failure->row() . ': ' . $failure->errors()[0];
            }
            Log::warning('Error importing vouchers', ['vouchers' => $errors]);
            return back()->withErrors(['import_errors' => $errors]);
        }
    }

    public function paymentSuccess(Request $request)
    {
        $uid = $request->query('uid');

        if (!$uid) {
            return redirect()->route('voucher.form')->with('error', 'Identifikuesi i pagesës mungon.');
        }

        $payment = Credins::where('uid', $uid)->first();

        if (!$payment) {
            Log::warning('Payment success view hit without a matching Credins record', ['uid' => $uid]);

            return $this->renderPaymentResult(false, [
                'message' => 'Pagesa nuk u gjet. Ju lutem kontaktoni mbështetjen nëse pagesa u krye.',
                'code' => null,
                'orderStatusChecked' => false,
            ]);
        }

        $orderStatusResponse = null;

        if (!$this->isPaymentSuccessful($payment)) {
            Log::info('Attempting real-time ORDERSTATUS check from paymentSuccess', [
                'uid' => $uid,
                'orderid' => $payment->orderid,
                'current_status' => $payment->status,
                'current_result' => $payment->result,
            ]);

            $orderStatusResponse = $this->credinsService->checkOrderStatus($payment);

            if (!($orderStatusResponse['success'] ?? false)) {
                Log::warning('ORDERSTATUS check did not confirm payment', [
                    'uid' => $uid,
                    'orderid' => $payment->orderid,
                    'response' => $orderStatusResponse,
                ]);
            }

            $payment->refresh();
        }

        if ($this->isPaymentSuccessful($payment)) {
            $purchase = Purchase::where('orderid', $payment->orderid)->with('vouchers')->first();

            if (!$purchase || $purchase->vouchers->isEmpty()) {
                Log::error('Payment marked as successful but vouchers are missing', [
                    'uid' => $uid,
                    'orderid' => $payment->orderid,
                ]);

                return $this->renderPaymentResult(false, [
                    'message' => 'Pagesa u konfirmua, por voucher nuk u gjet. Ju lutem kontaktoni mbështetjen.',
                    'code' => $payment->result,
                    'orderStatusChecked' => (bool) $orderStatusResponse,
                ]);
            }

            $pdfUrl = route('voucher.download', ['uid' => $uid]);

            return view('payment.success', [
                'isSuccessful' => true,
                'vouchers' => $purchase->vouchers,
                'purchase' => $purchase,
                'pdfUrl' => $pdfUrl,
                'resultCode' => $payment->result,
                'resultMessage' => $this->resolveResultMessage($payment->result ?? '00', $orderStatusResponse),
                'orderStatusChecked' => (bool) $orderStatusResponse,
                'uid' => $uid,
            ]);
        }

        return $this->renderPaymentResult(false, [
            'message' => $this->resolveResultMessage($payment->result, $orderStatusResponse),
            'code' => $payment->result,
            'orderStatusChecked' => (bool) $orderStatusResponse,
            'uid' => $uid,
        ]);
    }

    private function renderPaymentResult(bool $isSuccessful, array $context = [])
    {
        $defaults = [
            'message' => 'Pagesa nuk u konfirmua ende. Ju lutem provoni pas pak minutash.',
            'code' => null,
            'orderStatusChecked' => false,
            'uid' => null,
        ];

        $data = array_merge($defaults, $context);

        return view('payment.success', [
            'isSuccessful' => $isSuccessful,
            'resultMessage' => $data['message'],
            'resultCode' => $data['code'],
            'orderStatusChecked' => $data['orderStatusChecked'],
            'uid' => $data['uid'],
        ]);
    }

    private function isPaymentSuccessful(?Credins $payment): bool
    {
        return $payment
            && $payment->status === 'success'
            && $payment->result === '00';
    }

    private function resolveResultMessage(?string $resultCode, ?array $orderStatusResponse = null): string
    {
        $locale = request()->getPreferredLanguage(['en', 'al']) ?? app()->getLocale();

        if ($resultCode) {
            $resultDetails = $this->credinsService->analyzeResult($resultCode);

            if (is_array($resultDetails)) {
                $message = $resultDetails[$locale] ?? ($resultDetails['al'] ?? ($resultDetails['en'] ?? null));

                if ($message) {
                    return $message;
                }
            }
        }

        if ($orderStatusResponse && isset($orderStatusResponse['error'])) {
            return $orderStatusResponse['error'];
        }

        return 'Pagesa nuk u konfirmua ende. Ju lutem provoni pas pak minutash.';
    }


    public function downloadVoucher(Request $request)
    {
        $payment = Credins::where('uid', $request->query('uid'))->first();

        if (!$payment) {
            abort(404, 'Payment record not found.');
        }

        $purchase = Purchase::where('orderid', $payment->orderid)->first();

        if (!$purchase) {
            abort(404, 'Purchase not found.');
        }

        $vouchers = $purchase->vouchers()->with('documentType')->get();

        if ($vouchers->isEmpty()) {
            abort(404, 'No vouchers found for this purchase.');
        }

        $buyerName = trim($purchase->name . ' ' . $purchase->surname) ?: '';
        $purchaseDate = $purchase->created_at;

        $barcodes = [];

        foreach ($vouchers as $voucher) {
            $barcodeGenerator = new BarcodeGeneratorPNG();
            $barcodeBinary = $barcodeGenerator->getBarcode(
                $voucher->unique_identifier,
                $barcodeGenerator::TYPE_CODE_128
            );

            $barcodes[] = [
                'voucher'     => $voucher,
                'barcodeBase64' => base64_encode($barcodeBinary),
            ];
        }

        $pdf = PDF::loadView('emails.voucher_pdf', [
            'vouchersWithBarcodes' => $barcodes,
            'buyerName'            => $buyerName,
            'purchaseDate'         => $purchaseDate,
        ])->setPaper('a4');

        // Generate PDF output first
        $pdfOutput = $pdf->output();

        Log::channel('vouchers')->info('Voucher PDF generated and downloaded by user', [
            'voucher_ids' => $vouchers->pluck('id'),
        ]);

        return new Response($pdfOutput, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="vouchers.pdf"',
        ]);
    }


    public function showForm()
    {
        $documentTypes = DocumentType::where('enabled', true)->get()->groupBy('country');

        $countryNames = [
            'albania' => __('messages.albania'),
            'usa' => __('messages.checkout_usa'),
            'uk' => __('messages.uk'),
            'italy_greece' => __('messages.italy_greece'),
            'eu' => __('messages.eu'),
        ];

        $translatedDocumentTypes = [];

        $weekEstimates = [
            ];

        foreach ($documentTypes as $country => $docs) {
            $translatedDocumentTypes[$country] = $docs->map(function ($doc) use ($weekEstimates) {
                if (array_key_exists($doc->value, $weekEstimates)) {
                    [$from, $to] = $weekEstimates[$doc->value];
                    $durationText = trans_choice('messages.weeks_range', $to, [
                        'from' => '<strong>' . $from . '</strong>',
                        'to' => '<strong>' . $to . '</strong>',
                    ]);
                } else {
                    $durationText = trans_choice('messages.days', $doc->estimate, [
                        'count' => '<strong>' . $doc->estimate . '</strong>',
                    ]);
                }

                return [
                    'id' => $doc->id,
                    'title' => __('messages.' . $doc->value . '_title'),
                    'description' => __(match ($doc->value) {
                        'EM_US_P' => 'messages.checkout_usa_passport_description',
                        'EM_US' => 'messages.checkout_usa_id_description',
                        default => 'messages.' . $doc->value . '_description',
                    }),
                    'price' => $doc->price,
                    'image_path' => asset($doc->image_path),
                    'estimate' => $doc->estimate,
                    'localized_estimate' => __('messages.processing_time', ['duration' => $durationText]),
                    'currency' => $doc->currency,
                ];
            })->values()->all();
        }

        $currencies = config('currencies');

        return view('voucher.purchase', [
            'documentTypes' => $translatedDocumentTypes,
            'countryNames' => $countryNames,
            'currencies' => $currencies,
        ]);
    }


}
