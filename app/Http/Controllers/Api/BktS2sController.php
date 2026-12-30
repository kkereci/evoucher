<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\VoucherMail;
use App\Models\Credins;
use App\Models\DocumentType;
use App\Models\Purchase;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BktS2sController extends Controller
{
    private const SOURCE = 'bkt';
    private const DEFAULT_CHANNEL = 'BKT_SMART';
    private const MAX_COUPONS_PER_TYPE = 4;
    private const JSON_OPTIONS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    private const VALID_CHANNELS = ['BKT_SMART', 'BKT_EBANKING', 'BKT_SMARTI', 'BKT_ATM'];

    public function coupons(Request $request): JsonResponse
    {
        $countryCode = Str::upper((string) $request->query('countryCode', 'AL'));
        $country = $this->resolveCountry($countryCode);

        if (!$country) {
            return $this->errorResponse('INVALID_COUNTRY_CODE', 'Invalid countryCode.', 422, [], [
                'country_code' => $countryCode,
            ]);
        }

        $documentTypes = DocumentType::enabled()
            ->where('country', $country)
            ->orderBy('main_type')
            ->orderBy('id')
            ->get();

        $this->logBkt('info', 'BKT coupons returned', [
            'country_code' => $countryCode,
            'country' => $country,
            'coupon_count' => $documentTypes->count(),
        ]);

        return $this->jsonResponse([
            'status' => 'success',
            'data' => [
                'countryCode' => $countryCode,
                'countryName' => $this->countryName($country),
                'coupons' => $documentTypes->map(fn (DocumentType $type) => $this->couponPayload($type))->values(),
            ],
        ]);
    }

    public function reserve(Request $request): JsonResponse
    {
        $requestId = (string) $request->header('X-Request-Id');
        if (!Str::isUuid($requestId)) {
            return $this->errorResponse('INVALID_REQUEST_ID', 'X-Request-Id must be a UUID value.', 400);
        }

        $payload = $request->all();
        $payload['channel'] = $payload['channel'] ?? self::DEFAULT_CHANNEL;

        $validator = Validator::make($payload, [
            'coupons' => ['required', 'array', 'min:1'],
            'coupons.*.couponId' => ['required', 'string', 'min:1', 'max:64'],
            'coupons.*.quantity' => ['required', 'integer', 'min:1'],
            'customer' => ['required', 'array'],
            'customer.firstName' => ['required', 'string', 'max:32'],
            'customer.lastName' => ['required', 'string', 'max:32'],
            'customer.email' => ['required', 'email', 'max:64'],
            'channel' => ['required', Rule::in(self::VALID_CHANNELS)],
        ]);

        if ($validator->fails()) {
            return $this->errorResponse('INVALID_REQUEST', 'Invalid request payload.', 400, $validator->errors()->toArray());
        }

        $payload = $validator->validated();
        $couponLines = $this->normalizeCouponLines($payload['coupons']);
        $totalQuantity = $this->totalCouponQuantity($couponLines);

        $this->logBkt('info', 'BKT reserve request accepted', [
            'coupon_lines' => $this->couponLineLogContext($couponLines),
            'total_quantity' => $totalQuantity,
            'channel' => $payload['channel'],
            'customer_email_hash' => $this->emailHash($payload['customer']['email'] ?? null),
        ]);

        foreach ($couponLines as $line) {
            if ((int) $line['quantity'] > self::MAX_COUPONS_PER_TYPE) {
                return $this->errorResponse('QUANTITY_EXCEEDED', 'Quantity must not exceed 4 per coupon type.', 422, [], [
                    'coupon_lines' => $this->couponLineLogContext($couponLines),
                ]);
            }
        }

        $payload['coupons'] = $couponLines;
        $payloadHash = $this->reservePayloadHash($payload);

        if ($duplicate = $this->duplicateReserveResponse($requestId, $payloadHash)) {
            return $duplicate;
        }

        $documentTypes = DocumentType::enabled()
            ->whereIn('value', array_column($couponLines, 'couponId'))
            ->get()
            ->keyBy('value');

        if ($documentTypes->count() !== count($couponLines)) {
            return $this->errorResponse('INVALID_COUPON_ID', 'Invalid couponId.', 422, [], [
                'coupon_lines' => $this->couponLineLogContext($couponLines),
            ]);
        }

        $expectedAmount = 0.0;
        $apiCurrencies = [];
        $storageCurrency = null;
        $pricedLines = [];

        foreach ($couponLines as $line) {
            /** @var DocumentType $documentType */
            $documentType = $documentTypes->get($line['couponId']);
            $quantity = (int) $line['quantity'];
            $unitPrice = round((float) $documentType->price, 2);
            $lineAmount = round($unitPrice * $quantity, 2);
            $apiCurrency = $this->apiCurrency($documentType->currency);

            $expectedAmount = round($expectedAmount + $lineAmount, 2);
            $apiCurrencies[$apiCurrency] = true;
            $storageCurrency ??= $documentType->currency;

            $pricedLines[] = [
                'coupon_id' => $documentType->value,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'amount' => $lineAmount,
                'currency' => $documentType->currency,
                'api_currency' => $apiCurrency,
            ];
        }

        if (count($apiCurrencies) !== 1) {
            return $this->errorResponse('CURRENCY_MISMATCH', 'All coupons in one order must use the same currency.', 422, [], [
                'coupon_lines' => $this->couponLineLogContext($pricedLines),
                'currencies' => array_keys($apiCurrencies),
            ]);
        }

        $apiCurrency = (string) array_key_first($apiCurrencies);
        $expiresAt = now()->addMinutes(max(1, (int) config('bkt_s2s.reservation_ttl_minutes', 15)));
        $orderId = $this->generateBktOrderId();

        try {
            $payment = DB::transaction(function () use (
                $pricedLines,
                $payload,
                $payloadHash,
                $requestId,
                $orderId,
                $expectedAmount,
                $apiCurrency,
                $storageCurrency,
                $totalQuantity,
                $expiresAt,
                $request
            ) {
                $voucherIds = [];

                foreach ($pricedLines as $line) {
                    $vouchers = Voucher::where('type', $line['coupon_id'])
                        ->where('is_sold', false)
                        ->where('is_reserved', false)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->limit((int) $line['quantity'])
                        ->get();

                    if ($vouchers->count() !== (int) $line['quantity']) {
                        throw new \RuntimeException('INSUFFICIENT_STOCK');
                    }

                    foreach ($vouchers as $voucher) {
                        $voucher->update(['is_reserved' => true]);
                    }

                    $voucherIds = array_merge($voucherIds, $vouchers->pluck('id')->all());
                }

                $purchase = Purchase::create([
                    'orderid' => $orderId,
                    'name' => $payload['customer']['firstName'],
                    'surname' => $payload['customer']['lastName'],
                    'email' => $payload['customer']['email'],
                    'price' => $expectedAmount,
                    'currency' => $storageCurrency,
                ]);

                $purchase->vouchers()->attach($voucherIds);

                return Credins::create([
                    'first_name' => $payload['customer']['firstName'],
                    'last_name' => $payload['customer']['lastName'],
                    'uid' => $requestId,
                    'ip' => Str::limit((string) $request->ip(), 32, ''),
                    'page' => 'BKT_S2S',
                    'amount' => $this->toMinorUnits($expectedAmount),
                    'currency' => $storageCurrency,
                    'lang' => 'sq',
                    'shopid' => 'BKT',
                    'orderid' => $orderId,
                    'urldone' => 'BKT_S2S',
                    'urlback' => 'BKT_S2S',
                    'urlms' => 'BKT_S2S',
                    'accountingmode' => 'BKT',
                    'authormode' => 'BKT',
                    'email' => $payload['customer']['email'],
                    'shopemail' => Str::limit((string) config('mail.from.address', 'noreply@identitek.al'), 64, ''),
                    'mac' => 'BKT_S2S',
                    'options' => 'BKT',
                    'status' => 'pending',
                    'source' => self::SOURCE,
                    'channel' => $payload['channel'],
                    'reservation_expires_at' => $expiresAt,
                    'data' => [
                        'bkt_order_status' => 'RESERVED',
                        'coupons' => $pricedLines,
                        'coupon_id' => $pricedLines[0]['coupon_id'] ?? null,
                        'quantity' => $totalQuantity,
                        'expected_amount' => $expectedAmount,
                        'api_currency' => $apiCurrency,
                        'reserve_request_id' => $requestId,
                        'reserve_payload_hash' => $payloadHash,
                        'identitek_order_ref' => $orderId,
                        'reserved_at' => now()->toIso8601String(),
                        'reservation_expires_at' => $expiresAt->toIso8601String(),
                    ],
                ]);
            });
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() === 'INSUFFICIENT_STOCK') {
                return $this->errorResponse('INSUFFICIENT_STOCK', 'Not enough coupon stock available.', 422, [], [
                    'coupon_lines' => $this->couponLineLogContext($pricedLines),
                ]);
            }

            throw $exception;
        }

        $this->logBkt('info', 'BKT reserve completed', [
            'order_id' => $payment->orderid,
            'coupon_lines' => $this->couponLineLogContext($pricedLines),
            'total_quantity' => $totalQuantity,
            'amount' => $expectedAmount,
            'currency' => $apiCurrency,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        return $this->jsonResponse([
            'status' => 'success',
            'data' => $this->reservedOrderPayload($payment),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $requestId = (string) $request->header('X-Request-Id');
        if (!Str::isUuid($requestId)) {
            return $this->errorResponse('INVALID_REQUEST_ID', 'X-Request-Id must be a UUID value.', 400);
        }

        $validator = Validator::make($request->all(), [
            'orderId' => ['required', 'string', 'max:32'],
            'transactionReference' => ['required', 'string', 'max:128'],
            'paidAmount' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'max:3'],
            'paymentTimestamp' => ['required', 'date'],
        ]);

        if ($validator->fails()) {
            return $this->errorResponse('INVALID_REQUEST', 'Invalid request payload.', 400, $validator->errors()->toArray());
        }

        $payload = $validator->validated();
        $payloadHash = $this->confirmPayloadHash($payload);

        $this->logBkt('info', 'BKT confirm request accepted', [
            'order_id' => $payload['orderId'],
            'transaction_reference' => $payload['transactionReference'],
            'paid_amount' => (float) $payload['paidAmount'],
            'currency' => Str::upper($payload['currency']),
        ]);

        $payment = Credins::where('source', self::SOURCE)
            ->where('orderid', $payload['orderId'])
            ->first();

        if (!$payment) {
            return $this->errorResponse('ORDER_NOT_FOUND', 'Order not found.', 404, [], [
                'order_id' => $payload['orderId'],
                'transaction_reference' => $payload['transactionReference'],
            ]);
        }

        if ($payment->hasRecordedRefund()) {
            return $this->errorResponse('ORDER_REFUNDED', 'A refund has been recorded for this order.', 409);
        }
        $existingData = $this->paymentData($payment);
        if ($payment->transactionid && $payment->transactionid !== $payload['transactionReference']) {
            return $this->errorResponse('DUPLICATE_TRANSACTION_REFERENCE', 'Order already has a different transactionReference.', 409);
        }

        if ($payment->authnumber && $payment->authnumber !== $requestId) {
            return $this->errorResponse('IDEMPOTENCY_CONFLICT', 'Order already has a different X-Request-Id.', 409);
        }

        if ($payment->authnumber === $requestId && ($existingData['confirm_payload_hash'] ?? null) && $existingData['confirm_payload_hash'] !== $payloadHash) {
            return $this->errorResponse('IDEMPOTENCY_CONFLICT', 'X-Request-Id was reused with a different payload.', 409);
        }

        if ($duplicate = $this->duplicateConfirmResponse($payment, $requestId, $payloadHash)) {
            return $duplicate;
        }

        $sameTransaction = Credins::where('source', self::SOURCE)
            ->where('transactionid', $payload['transactionReference'])
            ->where('id', '!=', $payment->id)
            ->first();

        if ($sameTransaction) {
            return $this->errorResponse('DUPLICATE_TRANSACTION_REFERENCE', 'transactionReference has already been used.', 409);
        }

        $sameIdempotencyKey = Credins::where('source', self::SOURCE)
            ->where('authnumber', $requestId)
            ->where('id', '!=', $payment->id)
            ->first();

        if ($sameIdempotencyKey) {
            return $this->errorResponse('IDEMPOTENCY_CONFLICT', 'X-Request-Id has already been used for another order.', 409);
        }

        $this->recordConfirmAttempt($payment, $payload, $requestId, $payloadHash);
        $payment->refresh();

        if ($payment->transactionid !== $payload['transactionReference']) {
            return $this->errorResponse('DUPLICATE_TRANSACTION_REFERENCE', 'Order already has a different transactionReference.', 409);
        }

        if ($payment->authnumber !== $requestId) {
            return $this->errorResponse('IDEMPOTENCY_CONFLICT', 'Order already has a different X-Request-Id.', 409);
        }

        if ($this->expireIfNeeded($payment)) {
            return $this->errorResponse('ORDER_EXPIRED', 'Order has expired.', 410);
        }

        $payment->refresh();
        if ($payment->status === 'failed') {
            return $payment->result === '410'
                ? $this->errorResponse('ORDER_EXPIRED', 'Order has expired.', 410)
                : $this->errorResponse('ORDER_ALREADY_FAILED', 'Order is already failed.', 409);
        }

        $data = $this->paymentData($payment);
        $expectedAmount = $this->fromMinorUnits($payment->amount);
        $expectedCurrency = $data['api_currency'] ?? $this->apiCurrency($payment->currency);

        if (!$this->amountEquals($expectedAmount, (float) $payload['paidAmount']) || Str::upper($payload['currency']) !== $expectedCurrency) {
            $this->logBkt('warning', 'BKT confirm amount mismatch', [
                'order_id' => $payment->orderid,
                'transaction_reference' => $payload['transactionReference'],
                'expected_amount' => $expectedAmount,
                'expected_currency' => $expectedCurrency,
                'paid_amount' => (float) $payload['paidAmount'],
                'paid_currency' => Str::upper($payload['currency']),
            ]);

            $this->markConfirmFailed($payment, 'AMOUNT_MISMATCH', 'paidAmount or currency does not match the order.');

            return $this->errorResponse('AMOUNT_MISMATCH', 'paidAmount or currency does not match the order.', 422, [
                'expectedAmount' => $expectedAmount,
                'expectedCurrency' => $expectedCurrency,
            ]);
        }

        try {
            DB::transaction(function () use ($payment, $payload, $requestId, $payloadHash, $expectedAmount, $expectedCurrency) {
                $lockedPayment = Credins::whereKey($payment->id)->lockForUpdate()->firstOrFail();

                if ($lockedPayment->hasRecordedRefund()) {
                    throw new \RuntimeException('ORDER_REFUNDED');
                }
                if ($lockedPayment->reservation_expires_at && $lockedPayment->reservation_expires_at->isPast()) {
                    throw new \RuntimeException('ORDER_EXPIRED');
                }

                $purchase = Purchase::with('vouchers')->where('orderid', $lockedPayment->orderid)->firstOrFail();

                foreach ($purchase->vouchers as $voucher) {
                    $voucher->update([
                        'is_sold' => true,
                        'is_reserved' => false,
                    ]);
                }

                $issuedAt = now();
                $couponCodesByCouponId = $this->couponCodesByCouponIdFromPurchase($purchase);
                $data = $this->paymentData($lockedPayment);
                $data = array_merge($data, [
                    'bkt_order_status' => 'COMPLETED',
                    'transaction_reference' => $payload['transactionReference'],
                    'paid_amount' => round((float) $payload['paidAmount'], 2),
                    'api_currency' => $expectedCurrency,
                    'payment_timestamp' => Carbon::parse($payload['paymentTimestamp'])->toIso8601String(),
                    'confirm_request_id' => $requestId,
                    'confirm_payload_hash' => $payloadHash,
                    'issued_at' => $issuedAt->toIso8601String(),
                    'coupon_codes_by_coupon_id' => $couponCodesByCouponId,
                    'coupon_codes' => $this->flattenCouponCodes($couponCodesByCouponId),
                ]);

                $lockedPayment->update([
                    'transactionid' => $payload['transactionReference'],
                    'authnumber' => $requestId,
                    'amount' => $this->toMinorUnits($expectedAmount),
                    'result' => '00',
                    'status' => 'success',
                    'data' => $data,
                ]);
            });
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() === 'ORDER_REFUNDED') {
                return $this->errorResponse('ORDER_REFUNDED', 'A refund has been recorded for this order.', 409);
            }
            if ($exception->getMessage() === 'ORDER_EXPIRED') {
                $freshPayment = $payment->fresh();
                if ($freshPayment) {
                    $this->expireIfNeeded($freshPayment);
                }

                return $this->errorResponse('ORDER_EXPIRED', 'Order has expired.', 410);
            }

            throw $exception;
        }

        $payment->refresh();
        $this->sendVoucherEmailAfterResponse($payment);

        $couponGroups = $this->couponGroups($payment, true, false);
        $this->logBkt('info', 'BKT confirm completed', [
            'order_id' => $payment->orderid,
            'transaction_reference' => $payment->transactionid,
            'coupon_count' => count($this->flattenCouponCodes(array_column($couponGroups, 'couponCodes', 'couponId'))),
            'coupon_groups' => $this->couponLineLogContext($couponGroups),
        ]);

        return $this->jsonResponse([
            'status' => 'success',
            'data' => $this->confirmedOrderPayload($payment),
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $orderId = trim((string) $request->query('orderId'));
        $transactionReference = trim((string) $request->query('transactionReference'));

        if ($orderId === '' && $transactionReference === '') {
            return $this->errorResponse('INVALID_REQUEST', 'orderId or transactionReference is required.', 400);
        }

        $this->logBkt('info', 'BKT status request received', [
            'order_id' => $orderId,
            'transaction_reference' => $transactionReference,
        ]);

        $query = Credins::where('source', self::SOURCE);

        if ($orderId !== '') {
            $query->where('orderid', $orderId);
        }

        if ($transactionReference !== '') {
            $query->where('transactionid', $transactionReference);
        }

        $payment = $query->first();

        if (!$payment) {
            return $this->errorResponse('ORDER_NOT_FOUND', 'Order not found.', 404, [], [
                'order_id' => $orderId,
                'transaction_reference' => $transactionReference,
            ]);
        }

        $this->expireIfNeeded($payment);
        $payment->refresh();

        $this->logBkt('info', 'BKT status returned', [
            'order_id' => $payment->orderid,
            'transaction_reference' => $payment->transactionid,
            'order_status' => $this->orderStatus($payment),
        ]);

        return $this->jsonResponse([
            'status' => 'success',
            'data' => $this->orderStatusPayload($payment),
        ]);
    }

    private function duplicateReserveResponse(string $requestId, string $payloadHash): ?JsonResponse
    {
        $payment = Credins::where('source', self::SOURCE)
            ->where('uid', $requestId)
            ->first();

        if (!$payment) {
            return null;
        }

        $data = $this->paymentData($payment);
        if (($data['reserve_payload_hash'] ?? null) !== $payloadHash) {
            return $this->errorResponse('IDEMPOTENCY_CONFLICT', 'X-Request-Id was reused with a different payload.', 409, [], [
                'order_id' => $payment->orderid,
                'existing_status' => $this->orderStatus($payment),
            ]);
        }

        $this->expireIfNeeded($payment);
        $payment->refresh();

        $this->logBkt('info', 'BKT reserve idempotent replay', [
            'order_id' => $payment->orderid,
            'order_status' => $this->orderStatus($payment),
        ]);

        return $this->jsonResponse([
            'status' => 'success',
            'data' => $this->reservedOrderPayload($payment),
        ], 409);
    }

    private function recordConfirmAttempt(Credins $payment, array $payload, string $requestId, string $payloadHash): void
    {
        DB::transaction(function () use ($payment, $payload, $requestId, $payloadHash) {
            $lockedPayment = Credins::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->transactionid || $lockedPayment->authnumber) {
                return;
            }

            $data = $this->paymentData($lockedPayment);
            $data['bkt_order_status'] = 'PENDING';
            $data['transaction_reference'] = $payload['transactionReference'];
            $data['confirm_request_id'] = $requestId;
            $data['confirm_payload_hash'] = $payloadHash;
            $data['confirm_received_at'] = now()->toIso8601String();

            $lockedPayment->update([
                'transactionid' => $payload['transactionReference'],
                'authnumber' => $requestId,
                'data' => $data,
            ]);

            $this->logBkt('info', 'BKT confirm attempt recorded', [
                'order_id' => $lockedPayment->orderid,
                'transaction_reference' => $payload['transactionReference'],
                'order_status' => 'PENDING',
            ]);
        });
    }

    private function markConfirmFailed(Credins $payment, string $code, string $message): void
    {
        DB::transaction(function () use ($payment, $code, $message) {
            $lockedPayment = Credins::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            $purchase = Purchase::with('vouchers')->where('orderid', $lockedPayment->orderid)->first();
            if ($purchase) {
                foreach ($purchase->vouchers as $voucher) {
                    if (!$voucher->is_sold) {
                        $voucher->update(['is_reserved' => false]);
                    }
                }

                $purchase->vouchers()->detach();
            }

            $data = $this->paymentData($lockedPayment);
            $data['bkt_order_status'] = 'FAILED';
            $data['failed_at'] = now()->toIso8601String();
            $data['failure_code'] = $code;
            $data['failure_message'] = $message;

            $lockedPayment->update([
                'status' => 'failed',
                'result' => '422',
                'data' => $data,
            ]);

            $this->logBkt('warning', 'BKT confirm failed and reservation released', [
                'order_id' => $lockedPayment->orderid,
                'failure_code' => $code,
                'released_vouchers' => $purchase ? $purchase->vouchers->count() : 0,
            ]);
        });
    }

    private function duplicateConfirmResponse(Credins $payment, string $requestId, string $payloadHash): ?JsonResponse
    {
        if ($payment->authnumber !== $requestId || $payment->status !== 'success') {
            return null;
        }

        $data = $this->paymentData($payment);
        if (($data['confirm_payload_hash'] ?? null) !== $payloadHash) {
            return $this->errorResponse('IDEMPOTENCY_CONFLICT', 'X-Request-Id was reused with a different payload.', 409, [], [
                'order_id' => $payment->orderid,
                'transaction_reference' => $payment->transactionid,
            ]);
        }

        $this->logBkt('info', 'BKT confirm idempotent replay', [
            'order_id' => $payment->orderid,
            'transaction_reference' => $payment->transactionid,
        ]);

        return $this->jsonResponse([
            'status' => 'success',
            'data' => $this->confirmedOrderPayload($payment),
        ], 409);
    }

    private function reservedOrderPayload(Credins $payment): array
    {
        return [
            'orderId' => $payment->orderid,
            'status' => $this->orderStatus($payment),
        ];
    }

    private function confirmedOrderPayload(Credins $payment): array
    {
        $data = $this->paymentData($payment);

        return [
            'orderId' => $payment->orderid,
            'transactionReference' => $payment->transactionid,
            'issuedAt' => $data['issued_at'] ?? optional($payment->updated_at)->toIso8601String(),
            'coupons' => $this->couponGroups($payment, true, false),
        ];
    }

    private function orderStatusPayload(Credins $payment): array
    {
        $data = $this->paymentData($payment);
        $orderStatus = $this->orderStatus($payment);
        $isCompleted = $orderStatus === 'COMPLETED';

        return [
            'orderId' => $payment->orderid,
            'transactionReference' => $payment->transactionid,
            'orderStatus' => $orderStatus,
            'paidAmount' => $isCompleted && isset($data['paid_amount']) ? (float) $data['paid_amount'] : null,
            'currency' => $isCompleted ? ($data['api_currency'] ?? $this->apiCurrency($payment->currency)) : null,
            'issuedAt' => $isCompleted ? ($data['issued_at'] ?? null) : null,
            'customer' => [
                'firstName' => $payment->first_name,
                'lastName' => $payment->last_name,
                'email' => $payment->email,
            ],
            'coupons' => $this->couponGroups($payment, $isCompleted, true),
        ];
    }

    private function sendVoucherEmailAfterResponse(Credins $payment): void
    {
        $paymentId = $payment->id;

        app()->terminating(function () use ($paymentId) {
            $payment = Credins::find($paymentId);

            if ($payment) {
                $this->sendVoucherEmail($payment);
            }
        });
    }

    private function sendVoucherEmail(Credins $payment): void
    {
        $purchase = Purchase::with('vouchers')->where('orderid', $payment->orderid)->first();

        if (!$purchase || $purchase->vouchers->isEmpty()) {
            return;
        }

        $data = $this->paymentData($payment);
        if (!empty($data['bkt_email_sent_at'])) {
            return;
        }

        try {
            Mail::to($purchase->email)->send(new VoucherMail($purchase->vouchers, trim($purchase->name . ' ' . $purchase->surname)));

            $data['bkt_email_sent_at'] = now()->toIso8601String();
            $payment->forceFill(['data' => $data])->save();

            $this->logBkt('info', 'BKT fallback voucher email sent', [
                'order_id' => $payment->orderid,
                'voucher_count' => $purchase->vouchers->count(),
                'customer_email_hash' => $this->emailHash($purchase->email),
            ]);
        } catch (\Throwable $exception) {
            $data['bkt_email_failed_at'] = now()->toIso8601String();
            $data['bkt_email_last_error'] = $exception->getMessage();
            $payment->forceFill(['data' => $data])->save();

            $this->logBkt('error', 'BKT fallback voucher email failed', [
                'order_id' => $payment->orderid,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function expireIfNeeded(Credins $payment): bool
    {
        if (
            $payment->source !== self::SOURCE
            || $payment->status !== 'pending'
            || !$payment->reservation_expires_at
            || $payment->reservation_expires_at->isFuture()
        ) {
            return false;
        }

        $expired = false;
        $released = 0;

        DB::transaction(function () use ($payment, &$expired, &$released) {
            $lockedPayment = Credins::whereKey($payment->id)->lockForUpdate()->first();
            if (!$lockedPayment || $lockedPayment->status !== 'pending' || $lockedPayment->reservation_expires_at->isFuture()) {
                return;
            }

            $purchase = Purchase::with('vouchers')->where('orderid', $lockedPayment->orderid)->first();
            if ($purchase) {
                foreach ($purchase->vouchers as $voucher) {
                    if (!$voucher->is_sold) {
                        $voucher->update(['is_reserved' => false]);
                        $released++;
                    }
                }

                $purchase->vouchers()->detach();
            }

            $data = $this->paymentData($lockedPayment);
            $data['bkt_order_status'] = 'EXPIRED';
            $data['expired_at'] = now()->toIso8601String();

            $lockedPayment->update([
                'status' => 'failed',
                'result' => '410',
                'data' => $data,
            ]);

            $expired = true;
        });

        if ($expired) {
            $this->logBkt('info', 'BKT order expired and reservation released', [
                'order_id' => $payment->orderid,
                'released_vouchers' => $released,
            ]);
        }

        return $expired;
    }

    private function orderStatus(Credins $payment): string
    {
        $dataStatus = $this->paymentData($payment)['bkt_order_status'] ?? null;

        if ($dataStatus === 'EXPIRED') {
            return 'EXPIRED';
        }

        if ($dataStatus === 'PENDING') {
            return 'PENDING';
        }

        if ($payment->status === 'success' && $payment->result === '00') {
            return 'COMPLETED';
        }

        if ($payment->status === 'failed') {
            return $payment->result === '410' ? 'EXPIRED' : 'FAILED';
        }

        return 'RESERVED';
    }

    private function couponPayload(DocumentType $type): array
    {
        return [
            'couponId' => $type->value,
            'name' => $this->cleanTranslation($type->value . '_title', $type->title),
            'enName' => $this->cleanTranslation($type->value . '_title', $type->title, 'en'),
            'description' => $this->cleanTranslation($type->value . '_description', $type->description),
            'enDescription' => $this->cleanTranslation($type->value . '_description', $type->description, 'en'),
            'unitPrice' => round((float) $type->price, 2),
            'currency' => $this->apiCurrency($type->currency),
            'documentType' => $this->documentType($type),
            'deliveryDays' => (int) $type->estimate,
            'isActive' => (bool) $type->enabled,
        ];
    }

    private function resolveCountry(string $countryCode): ?string
    {
        $map = config('bkt_s2s.country_map', []);

        return $map[$countryCode] ?? null;
    }

    private function countryName(string $country): string
    {
        return $this->cleanTranslation($country, ucfirst(str_replace('_', ' ', $country)));
    }

    private function cleanTranslation(string $key, string $fallback, string $locale = 'sq'): string
    {
        $translationKey = 'messages.' . $key;
        $value = Lang::has($translationKey, $locale)
            ? Lang::get($translationKey, [], $locale)
            : $fallback;

        $plainText = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $plainText));
    }

    private function documentType(DocumentType $type): string
    {
        if (in_array($type->value, ['RP', 'RP_FT'], true)) {
            return 'RESIDENCE_PERMIT';
        }

        if ($type->main_type === 'passport') {
            return str_contains($type->value, 'FT') ? 'PASSPORT_EXPRESS' : 'PASSPORT_STANDARD';
        }

        return 'ID_CARD';
    }

    private function apiCurrency(?string $currency): string
    {
        return match (Str::upper((string) $currency)) {
            '978', 'EUR' => 'EUR',
            default => 'ALL',
        };
    }

    private function toMinorUnits(float $amount): float
    {
        return round($amount * 100, 2);
    }

    private function fromMinorUnits(float|string|null $amount): float
    {
        return round(((float) $amount) / 100, 2);
    }

    private function amountEquals(float $left, float $right): bool
    {
        return abs(round($left, 2) - round($right, 2)) < 0.005;
    }

    private function generateBktOrderId(): string
    {
        return 'BKT' . now()->format('ymdHis') . Str::upper(Str::random(6));
    }

    private function normalizeCouponLines(array $coupons): array
    {
        $lines = [];

        foreach ($coupons as $coupon) {
            $couponId = trim((string) ($coupon['couponId'] ?? ''));

            if (!isset($lines[$couponId])) {
                $lines[$couponId] = [
                    'couponId' => $couponId,
                    'quantity' => 0,
                ];
            }

            $lines[$couponId]['quantity'] += (int) ($coupon['quantity'] ?? 0);
        }

        return array_values($lines);
    }

    private function totalCouponQuantity(array $couponLines): int
    {
        return array_sum(array_map(fn (array $line) => (int) $line['quantity'], $couponLines));
    }

    private function reservePayloadHash(array $payload): string
    {
        $coupons = $payload['coupons'];
        usort($coupons, fn (array $left, array $right) => $left['couponId'] <=> $right['couponId']);

        $normalized = [
            'coupons' => array_map(fn (array $line) => [
                'couponId' => $line['couponId'],
                'quantity' => (int) $line['quantity'],
            ], $coupons),
            'customer' => [
                'firstName' => trim((string) $payload['customer']['firstName']),
                'lastName' => trim((string) $payload['customer']['lastName']),
                'email' => Str::lower(trim((string) $payload['customer']['email'])),
            ],
            'channel' => $payload['channel'],
        ];

        return hash('sha256', json_encode($normalized));
    }

    private function confirmPayloadHash(array $payload): string
    {
        $normalized = [
            'orderId' => $payload['orderId'],
            'transactionReference' => $payload['transactionReference'],
            'paidAmount' => number_format((float) $payload['paidAmount'], 2, '.', ''),
            'currency' => Str::upper($payload['currency']),
            'paymentTimestamp' => Carbon::parse($payload['paymentTimestamp'])->toIso8601String(),
        ];

        return hash('sha256', json_encode($normalized));
    }

    private function paymentData(Credins $payment): array
    {
        if (is_array($payment->data)) {
            return $payment->data;
        }

        if (is_string($payment->data) && $payment->data !== '') {
            $decoded = json_decode($payment->data, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    private function couponGroups(Credins $payment, bool $includeCodes, bool $includeQuantity): array
    {
        $data = $this->paymentData($payment);
        $lines = $this->storedCouponLines($data);
        $codesByCouponId = $includeCodes
            ? (($data['coupon_codes_by_coupon_id'] ?? null) ?: $this->couponCodesByCouponId($payment))
            : [];

        if (!$lines && $includeCodes) {
            $lines = array_map(fn (string $couponId, array $codes) => [
                'couponId' => $couponId,
                'quantity' => count($codes),
            ], array_keys($codesByCouponId), array_values($codesByCouponId));
        }

        return array_values(array_map(function (array $line) use ($codesByCouponId, $includeCodes, $includeQuantity) {
            $couponId = $line['couponId'];
            $codes = $includeCodes ? array_values($codesByCouponId[$couponId] ?? []) : [];
            $group = [
                'couponId' => $couponId,
            ];

            if ($includeQuantity) {
                $group['quantity'] = (int) ($line['quantity'] ?? count($codes));
            }

            $group['couponCodes'] = $codes;

            return $group;
        }, $lines));
    }

    private function storedCouponLines(array $data): array
    {
        $stored = $data['coupons'] ?? [];

        if (is_array($stored) && $stored !== []) {
            return array_values(array_filter(array_map(function (array $line) {
                $couponId = $line['couponId'] ?? $line['coupon_id'] ?? null;

                if (!is_string($couponId) || $couponId === '') {
                    return null;
                }

                return [
                    'couponId' => $couponId,
                    'quantity' => (int) ($line['quantity'] ?? 0),
                ];
            }, $stored)));
        }

        if (!empty($data['coupon_id'])) {
            return [[
                'couponId' => $data['coupon_id'],
                'quantity' => (int) ($data['quantity'] ?? 0),
            ]];
        }

        return [];
    }

    private function couponCodesByCouponId(Credins $payment): array
    {
        $purchase = Purchase::with('vouchers')->where('orderid', $payment->orderid)->first();

        return $purchase ? $this->couponCodesByCouponIdFromPurchase($purchase) : [];
    }

    private function couponCodesByCouponIdFromPurchase(Purchase $purchase): array
    {
        $codes = [];

        foreach ($purchase->vouchers as $voucher) {
            if (!$voucher->unique_identifier) {
                continue;
            }

            $codes[$voucher->type] ??= [];
            $codes[$voucher->type][] = $voucher->unique_identifier;
        }

        return $codes;
    }

    private function flattenCouponCodes(array $codesByCouponId): array
    {
        $codes = [];

        foreach ($codesByCouponId as $couponCodes) {
            $codes = array_merge($codes, array_values((array) $couponCodes));
        }

        return $codes;
    }

    private function couponLineLogContext(array $lines): array
    {
        return array_values(array_map(function (array $line) {
            return [
                'coupon_id' => $line['couponId'] ?? $line['coupon_id'] ?? null,
                'quantity' => isset($line['quantity']) ? (int) $line['quantity'] : null,
                'amount' => $line['amount'] ?? null,
                'currency' => $line['api_currency'] ?? $line['currency'] ?? null,
                'coupon_codes_count' => isset($line['couponCodes']) && is_array($line['couponCodes'])
                    ? count($line['couponCodes'])
                    : null,
            ];
        }, $lines));
    }

    private function emailHash(?string $email): ?string
    {
        $email = Str::lower(trim((string) $email));

        return $email !== '' ? hash('sha256', $email) : null;
    }

    private function logBkt(string $level, string $message, array $context = []): void
    {
        $request = request();
        $baseContext = [
            'request_id' => $request?->header('X-Request-Id'),
            'ip' => $request?->ip(),
            'method' => $request?->method(),
            'path' => $request?->path(),
        ];

        Log::channel('bkt')->{$level}($message, $this->cleanLogContext(array_merge($baseContext, $context)));
    }

    private function cleanLogContext(array $context): array
    {
        $clean = [];

        foreach ($context as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $clean[$key] = is_array($value) ? $this->cleanLogContext($value) : $value;
        }

        return $clean;
    }

    private function errorResponse(string $code, string $message, int $status, array $details = [], array $logContext = []): JsonResponse
    {
        $this->logBkt($status >= 500 ? 'error' : 'warning', 'BKT API error response', array_merge($logContext, [
            'error_code' => $code,
            'http_status' => $status,
            'details_keys' => array_keys($details),
        ]));

        return $this->jsonResponse([
            'status' => 'error',
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ],
        ], $status);
    }

    private function jsonResponse(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, [], self::JSON_OPTIONS);
    }
}
