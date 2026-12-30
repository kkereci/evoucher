<?php

namespace App\Services;

use App\Mail\VoucherMail;
use App\Models\Credins;
use App\Models\Purchase;
use App\Models\Voucher;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class CredinsService
{
    private $currencies;
    private $_pmDomain;
    private $_urlDONE;
    private $_urlBACK;
    private $_urlMS;
    private $_paylink;
    private $_accountingMODE;
    private $_authorMODE;
    private $_options;
    private $_currency;
    private $_processorLang;
    private $_notifyEmail;
    private $_keyStart;
    private $_keyResult;
    private $_keyStart_lek;
    private $_keyStart_eur;
    private $_keyResult_lek;
    private $_keyResult_eur;
    private $_orderStatusUrl;
    private $_orderStatusOperatorId;
    private $_orderStatusOptions;
    private $_orderStatusProductRef;
    private $_orderStatusKeyLek;
    private $_orderStatusKeyEur;
    private $_orderStatusMacAlgorithm;
    private $_orderStatusTimezone;
    private $_shopIdLek;
    private $_shopIdEur;


    public function __construct()
    {
        $this->currencies = config('currencies');

        $this->_pmDomain = config('credins._pmDomain');
        $this->_urlDONE = config('credins._urlDONE');
        $this->_urlBACK = config('credins._urlBACK');
        $this->_urlMS = config('credins._urlMS');
        $this->_paylink = config('credins._paylink');
        $this->_accountingMODE = config('credins._accountingMODE');
        $this->_authorMODE = config('credins._authorMODE');
        $this->_options = config('credins._options');
        $this->_currency = config('credins._currency');
        $this->_processorLang = config('credins._processorLang');
        $this->_notifyEmail = config('credins._notifyEmail');
        $this->_keyStart = config('credins._keyStart');
        $this->_keyResult = config('credins._keyResult');
        $this->_keyStart_lek = config('credins._keyStart_LEK') ?? $this->_keyStart;
        $this->_keyResult_lek = config('credins._keyResult_LEK') ?? $this->_keyResult;
        $this->_keyStart_eur = config('credins._keyStart_EUR') ?? $this->_keyStart;
        $this->_keyResult_eur = config('credins._keyResult_EUR') ?? $this->_keyResult;
        $this->_shopIdLek = config('credins._shopid_LEK') ?? null;
        $this->_shopIdEur = config('credins._shopid_EUR') ?? null;
        $this->_orderStatusUrl = config('credins._orderStatusUrl');
        $this->_orderStatusOperatorId = config('credins._orderStatusOperatorId');
        $this->_orderStatusOptions = config('credins._orderStatusOptions');
        $this->_orderStatusProductRef = config('credins._orderStatusProductRef');
        $this->_orderStatusKeyLek = config('credins._orderStatusKey_LEK') ?? $this->_keyResult_lek;
        $this->_orderStatusKeyEur = config('credins._orderStatusKey_EUR') ?? $this->_keyResult_eur;
        $this->_orderStatusMacAlgorithm = strtolower(config('credins._orderStatusMacAlgorithm', 'sha256'));
        $this->_orderStatusTimezone = config('credins._orderStatusTimezone', config('app.timezone', 'Europe/Tirane'));

    }

    public $_reqAppVersion = null;
    public $_reqAppPlatform = null;


    public function getURL()
    {

        return [
            'done' => $this->_pmDomain . $this->_urlDONE,
            'back' => $this->_pmDomain . $this->_urlBACK,
            // 'ms'   => $this->_pmDomain . $this->_urlMS,
            'ms'   => $this->_urlMS,
            'pay'  => $this->_paylink,
        ];
    }


    public function generatePaymentLink($purchase)
    {
        try {

            $currency = $purchase->currency;

            $shopId = match ($currency) {
                '008' => config('credins._shopid_LEK'),
                '978' => config('credins._shopid_EUR'),
                default => throw new \Exception("Unsupported currency: $currency"),
            };
            $vouchers = $purchase->vouchers;

            if ($vouchers->isEmpty()) {
                throw new \Exception('No vouchers associated with this purchase.');
            }

            $ip = $this->remote_IP();
            $uid = $this->uniqidReal(128);
            $links = $this->getURL();
            //$orderId = str_pad(time(), 13, '0', STR_PAD_LEFT);
            $time = time() % 10000000;
            $micro = (int)((microtime(true) - floor(microtime(true))) * 1000);
            $orderId = '000' . str_pad($time, 7, '0', STR_PAD_LEFT) . str_pad($micro, 3, '0', STR_PAD_LEFT);


            $shopId = match ($currency) {
                '008' => config('credins._shopid_LEK'),
                '978' => config('credins._shopid_EUR'),
                default => throw new \Exception("Unsupported currency: $currency"),
            };

            $keyStart = match ($currency) {
                '008' => config('credins._keyStart_LEK'),
                '978' => config('credins._keyStart_EUR'),
                default => throw new \Exception("Unsupported currency: $currency"),
            };
            $purchase->update(['orderid' => $orderId]);

            $amount = $purchase->price * 100;

            $params = [
                'PAGE'           => 'LAND',
                'AMOUNT'         => $amount,
                'CURRENCY'       => $currency,
                'LANG'           => $this->_processorLang,
                'SHOPID'         => $shopId,
                'ORDERID'        => $orderId,
                'URLDONE'        => $links['done'] . '?uid=' . $uid,
                'URLBACK'        => $links['back'] . '?uid=' . $uid,
                'URLMS'          => $links['ms'],
                'ACCOUNTINGMODE' => $this->_accountingMODE,
                'AUTHORMODE'     => $this->_authorMODE,
                'OPTIONS'        => $this->_options,
                'EMAIL'          => $purchase->email,
                'SHOPEMAIL'      => $this->_notifyEmail,
                'first_name'     => $purchase->name,
                'last_name'      => $purchase->surname,
                'uid'            => $uid,
                'ip'             => $ip,
            ];


            $params['CURRENCY'] = $currency;
            $params['SHOPID'] = $shopId;

            Log::info('Currency' . $purchase->currency);
            $macString = "URLMS={$params['URLMS']}" .
                "&URLDONE={$params['URLDONE']}" .
                "&ORDERID={$params['ORDERID']}" .
                "&SHOPID={$params['SHOPID']}" .
                "&AMOUNT={$params['AMOUNT']}" .
                "&CURRENCY={$params['CURRENCY']}" .
                "&ACCOUNTINGMODE={$params['ACCOUNTINGMODE']}" .
                "&AUTHORMODE={$params['AUTHORMODE']}" .
                "&OPTIONS={$params['OPTIONS']}";


            $params['MAC'] = hash_hmac('sha256', $macString, $keyStart);

            $this->createPayment($params);

            $paymentUrl = $this->_paylink . '?' . http_build_query($params);

            Log::channel('payments')->info('Payment URL initiated by ' . $purchase->name . " " . $purchase->surname . ' for order ID = ' . $orderId . ' with amount = ' . $amount . ' and email = ' . $purchase->email);

            return [
                'e' => false,
                'm' => $paymentUrl,
            ];
        } catch (\Exception $e) {
            return [
                'e' => true,
                'm' => $e->getMessage(),
            ];
        }
    }


    public function getPayment($token)
    {

        try {
            $r = $this->get('credins', 'uid', $token);

            if (!$r) {
                throw new Exception('Invalid parameters');
            }

            $arr = [
                'PAGE'           => 'LAND',
                'AMOUNT'         => (float)$r[0]['amount'],
                'CURRENCY'       => $r[0]['currency'],
                'LANG'           => $r[0]['lang'],
                'SHOPID'         => $r[0]['shopid'],
                'ORDERID'        => $r[0]['orderid'],
                'URLDONE'        => $r[0]['urldone'],
                'URLBACK'        => $r[0]['urlback'],
                'URLMS'          => $r[0]['urlms'],
                'ACCOUNTINGMODE' => $r[0]['accountingmode'],
                'AUTHORMODE'     => $r[0]['authormode'],
                'EMAIL'          => $r[0]['email'],
                'SHOPEMAIL'      => $r[0]['shopemail'],
                'OPTIONS'        => $r[0]['options'],
                'MAC'            => $r[0]['mac']
            ];

            return $arr;
        } catch (Exception $e) {

            return [
                'e' => true,
                'm' => 'Invalid parameters'
            ];
        }
    }

    public function cancelPayment($uid){

        return $this->update([
            'id' => $uid,
            'status' => 'cancel'
        ], 'id', 'credins');

    }

    public function validateMac($response)
    {
        if (!isset($response['MAC'])) {
            return false;
        }

        $macString = "ORDERID={$response['ORDERID']}" .
            "&SHOPID={$response['SHOPID']}" .
            "&AUTHNUMBER={$response['AUTHNUMBER']}" .
            "&AMOUNT={$response['AMOUNT']}" .
            "&CURRENCY={$response['CURRENCY']}" .
            "&TRANSACTIONID={$response['TRANSACTIONID']}" .
            "&ACCOUNTINGMODE={$response['ACCOUNTINGMODE']}" .
            "&AUTHORMODE={$response['AUTHORMODE']}" .
            "&RESULT={$response['RESULT']}" .
            "&TRANSACTIONTYPE={$response['TRANSACTIONTYPE']}" .
            "&MASKEDPAN={$response['MASKEDPAN']}" .
            "&PANTAIL={$response['PANTAIL']}" .
            "&PANEXPIRYDATE={$response['PANEXPIRYDATE']}";

        if (isset($response['CARDTYPE'])) {
            $macString .= "&CARDTYPE={$response['CARDTYPE']}";
        }

        $currency = $response['CURRENCY'] ?? '008';

        $keyResult = match ($currency) {
            '008' => config('credins._keyResult_LEK'),
            '978' => config('credins._keyResult_EUR'),
            default => throw new \Exception("Unsupported currency: $currency"),
        };

        $calculatedMac = hash_hmac('sha256', $macString, $keyResult);

        return hash_equals($calculatedMac, $response['MAC']);
    }

    public function registerResponse($response)
    {
        Log::channel('payments')->info('Received payment response for order ID = ' . $response['ORDERID'] . " with transaction ID " . $response['TRANSACTIONID'] . " and status " . $response['RESULT']);
        try {
            if (!$this->validateMac($response)) {
                throw new Exception('Invalid MAC');
            }
            return DB::transaction(function () use ($response) {
            $payment = Credins::where('orderid', $response['ORDERID'])->lockForUpdate()->first();
            if (!$payment) {
                throw new Exception('Payment record not found');
            }
            if ($payment->hasRecordedRefund()) {
                return ['is_success' => false, 'refunded' => true, 'message' => 'Refund recorded; payment unchanged.'];
            }

            $payment->update([
                'transactionid' => $response['TRANSACTIONID'],
                'authnumber' => $response['AUTHNUMBER'],
                'result' => $response['RESULT'],
                'status' => $response['RESULT'] == '00' ? 'success' : 'failed',
                'mac' => $response['MAC'],
                'data' => json_encode($response),
            ]);

            return [
                'is_success' => $response['RESULT'] == '00',
                'message' => $response['RESULT'] == '00' ? 'Payment successful' : 'Payment failed',
            ];
            });
        } catch (Exception $e) {
            return [
                'is_success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function checkOrderStatus(Credins $payment): array
    {
        if ($payment->hasRecordedRefund()) {
            return ['success' => false, 'error' => 'Refund recorded; reconcile in the bank panel.'];
        }
    if (!$payment->orderid) {
        return ['success' => false, 'error' => 'Payment record is missing an ORDERID.'];
    }

    if (!$this->_orderStatusUrl || !$this->_orderStatusOperatorId) {
        return ['success' => false, 'error' => 'Order status URL or operator ID is not configured.'];
    }

    //$timestamp     = Carbon::now()->format('Y-m-d\TH:i:s.v');
	$baseNow   = Carbon::now($this->_orderStatusTimezone)->subMinutes(30);
	$timestamp = $baseNow->format('Y-m-d\TH:i:s.v');
    $reqRefNum     = $this->generateReqRefNum();
    $resolvedShopId= $this->resolveShopId($payment);

    if (!$resolvedShopId) {
        Log::error('ORDERSTATUS aborted: missing SHOPID configuration', [
            'orderid' => $payment->orderid,
            'currency' => $payment->currency,
            'credins_shopid' => $payment->shopid,
        ]);
        return ['success' => false, 'error' => 'SHOPID nu mund të përcaktohet për këtë pagesë. Kontrolloni konfigurimin.'];
    }

    $fields = [
        'OPERATION'  => 'ORDERSTATUS',
        'TIMESTAMP'  => $timestamp,
        'SHOPID'     => $resolvedShopId,
        'OPERATORID' => $this->_orderStatusOperatorId,
        'REQREFNUM'  => $reqRefNum,
        'ORDERID'    => $payment->orderid,
    ];

    if ($this->_orderStatusOptions)    $fields['OPTIONS']    = $this->_orderStatusOptions;
    if ($this->_orderStatusProductRef) $fields['PRODUCTREF'] = $this->_orderStatusProductRef;

    $secret = $this->resolveOrderStatusKey($payment->currency);
    if (!$secret) {
        Log::error('ORDERSTATUS aborted: missing secret key configuration', [
            'orderid' => $payment->orderid,
            'currency' => $payment->currency,
            'shopid' => $resolvedShopId,
        ]);
        return ['success' => false, 'error' => 'Order status secret key is not configured for the given currency.'];
    }

    $macString = $this->buildOrderStatusMacString($fields);
    $mac       = $this->calculateOrderStatusMac($macString, $secret);

    // IMPORTANT: RFC1738 encoding (spaces as '+') to match Http::asForm()
    $payload = array_merge($fields, ['RELEASE' => '02', 'MAC' => $mac]);
    $payloadQuery = http_build_query($payload, '', '&', PHP_QUERY_RFC1738);

    Log::channel('payments')->info('Sending ORDERSTATUS request', [
        'orderid' => $payment->orderid,
        'reqrefnum' => $reqRefNum,
        'mac_algorithm' => $this->_orderStatusMacAlgorithm,
        'mac_string' => $macString,
        'payload' => $payload,
    ]);

    // --- cURL IMPLEMENTATION (form-encoded + forced proxy + header capture) ---
    try {
        $ch = curl_init();

        // Headers exactly like asForm()
        $headers = [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: */*',
            'Expect:',                 // avoid 100-continue stalls
            'User-Agent: curl/7.76.1', // harmless, lines up with your working CLI
        ];

        // Proxy (force like your CLI); credentials optional via env
        $proxyUrl  = env('HTTPS_PROXY', 'http://192.168.5.1:8080');
        $proxyAuth = env('PROXY_USERPWD'); // "DOMAIN\\user:pass" or "user:pass"

        // CA bundle (system or your proxy CA)
        $localCa = storage_path('app/certs/proxy-ca.pem'); // drop your enterprise root CA here if needed
        $caToUse = is_readable($localCa) ? $localCa : null;
        if (!$caToUse) {
            foreach ([
                '/etc/pki/tls/certs/ca-bundle.crt',
                '/etc/pki/ca-trust/extracted/pem/tls-ca-bundle.pem',
                '/etc/ssl/certs/ca-certificates.crt',
            ] as $c) {
                if (is_readable($c)) { $caToUse = $c; break; }
            }
        }

        // Capture response headers for parser (mimic $response->headers())
        $respHeaders = [];
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $headerLine) use (&$respHeaders) {
            $len = strlen($headerLine);
            if (strpos($headerLine, ':') === false) return $len;
            [$name, $value] = explode(':', $headerLine, 2);
            $name = trim($name);
            $value = trim($value);
            $lname = strtolower($name);
            // allow multiple headers with same name
            if (!isset($respHeaders[$name]) && !isset($respHeaders[$lname])) {
                $respHeaders[$name] = [$value];
            } else {
                // normalize to case of first occurrence
                $key = isset($respHeaders[$name]) ? $name : array_key_first($respHeaders);
                $respHeaders[$key][] = $value;
            }
            return $len;
        });

        // Verbose diagnostics
        $debugStream = fopen('php://temp', 'w+');

        curl_setopt_array($ch, [
            CURLOPT_URL            => $this->_orderStatusUrl,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payloadQuery,     // STRING to ensure application/x-www-form-urlencoded
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,

            // Transport to mirror CLI & avoid HTTP/2 quirks
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_FOLLOWLOCATION => false,

            // Proxy (forced)
            CURLOPT_PROXY          => $proxyUrl,
            CURLOPT_PROXYTYPE      => CURLPROXY_HTTP,
            CURLOPT_HTTPPROXYTUNNEL=> true,
            CURLOPT_PROXYUSERPWD   => $proxyAuth ?: null,
            CURLOPT_PROXYAUTH      => $proxyAuth ? CURLAUTH_ANY : 0,

            // TLS
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CAINFO         => $caToUse ?: null,

            // Timeouts
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => 45,
            CURLOPT_NOSIGNAL       => true,

            // Compression like Guzzle’s default behavior
            CURLOPT_ENCODING       => '',

            // Debug
            CURLOPT_VERBOSE        => true,
            CURLOPT_STDERR         => $debugStream,
        ]);

        $rawBody    = curl_exec($ch);
        $errNo      = curl_errno($ch);
        $errMsg     = curl_error($ch);
        $httpStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $info       = curl_getinfo($ch);

        rewind($debugStream);
        $verbose = stream_get_contents($debugStream);
        fclose($debugStream);
        curl_close($ch);

        

        if ($errNo) {
            Log::error('ORDERSTATUS cURL error', ['orderid' => $payment->orderid, 'errno' => $errNo, 'error' => $errMsg]);
            return ['success' => false, 'error' => $errMsg];
        }

        $rawBody = trim((string)$rawBody);
        $parsed  = $this->parseOrderStatusResponse($rawBody, $respHeaders);

        if ($parsed === []) {
            Log::warning('ORDERSTATUS response could not be parsed', [
                'orderid' => $payment->orderid,
                'http_status' => $httpStatus,
                'body' => $rawBody,
            ]);
            $this->persistOrderStatusMetadata($payment, [], $reqRefNum, $respHeaders, $rawBody);
            return ['success' => false, 'error' => 'Unparseable ORDERSTATUS response.', 'http_status' => $httpStatus];
        }

        if (isset($parsed['RESULT']) && (string)$parsed['RESULT'] !== '00') {
            $errorCode = (string)$parsed['RESULT'];
            Log::warning('ORDERSTATUS returned error code', [
                'orderid' => $payment->orderid, 'result' => $errorCode, 'http_status' => $httpStatus,
            ]);
            $this->persistOrderStatusMetadata($payment, $parsed, $reqRefNum, $respHeaders, $rawBody);
            return ['success' => false, 'error' => "SIA ORDERSTATUS responded with result code {$errorCode}.", 'http_status' => $httpStatus];
        }

        $updated = $this->applyOrderStatusResponse($payment, $parsed, $reqRefNum, $rawBody);

        return ['success' => true, 'updated' => $updated, 'data' => $parsed, 'http_status' => $httpStatus];

    } catch (\Throwable $e) {
        Log::error('ORDERSTATUS request failed', ['orderid' => $payment->orderid, 'message' => $e->getMessage()]);
        return ['success' => false, 'error' => $e->getMessage()];
    }
}



    public function shouldFinalizeOrder(
        ?string $previousStatus,
        ?string $previousResult,
        ?string $currentStatus,
        ?string $currentResult,
        bool $force = false
    ): bool
    {
        $isSuccessfulNow = $currentStatus === 'success' && $currentResult === '00';

        if (!$isSuccessfulNow) {
            return false;
        }

        if ($force) {
            return true;
        }

        $wasSuccessful = $previousStatus === 'success' && $previousResult === '00';

        return !$wasSuccessful;
    }

    public function hasVoucherEmailBeenSent(Credins $payment): bool
    {
        $data = $this->normalizeCredinsData($payment->data);

        return !empty($data['manual_email_sent_at']);
    }

    public function hasFailedVoucherEmail(Credins $payment): bool
    {
        $data = $this->normalizeCredinsData($payment->data);

        return empty($data['manual_email_sent_at']) && !empty($data['manual_email_failed_at']);
    }

    public function sendVoucherEmail(
        Credins $payment,
        Purchase $purchase,
        $vouchers,
        ?string $recipientEmail = null,
        ?string $context = null
    ): array
    {
        $recipientEmail = $recipientEmail ?: $purchase->email;
        $buyerName = trim($purchase->name . ' ' . $purchase->surname);
        $data = $this->normalizeCredinsData($payment->data);
        try {
            Mail::to($recipientEmail)->send(new VoucherMail($vouchers, $buyerName));

            $data['manual_email_sent_at'] = Carbon::now($this->_orderStatusTimezone)->toIso8601String();
            if ($context) {
                $data['manual_email_sent_via'] = $context;
            }

            unset($data['manual_email_failed_at'], $data['manual_email_failed_via'], $data['manual_email_last_error']);

            $payment->forceFill(['data' => $data])->save();

            return [
                'sent' => true,
                'error' => null,
            ];
        } catch (\Throwable $mailException) {
            $data['manual_email_failed_at'] = Carbon::now($this->_orderStatusTimezone)->toIso8601String();
            $data['manual_email_last_error'] = $mailException->getMessage();

            if ($context) {
                $data['manual_email_failed_via'] = $context;
            }

            $payment->forceFill(['data' => $data])->save();

            Log::error('Failed to send voucher email', [
                'orderid' => $payment->orderid,
                'credins_id' => $payment->id,
                'purchase_id' => $purchase->id,
                'email' => $recipientEmail,
                'context' => $context,
                'error' => $mailException->getMessage(),
            ]);

            return [
                'sent' => false,
                'error' => $mailException->getMessage(),
            ];
        }
    }

    public function finalizeSuccessfulPayment(Credins $payment, bool $force = false): array
    {
        if ($payment->hasRecordedRefund()) {
            return ['completed' => false, 'mail_sent' => false, 'message' => 'Refund recorded; use admin resend for remaining vouchers.'];
        }
        if ($payment->status !== 'success' || $payment->result !== '00') {
            return [
                'completed' => false,
                'mail_sent' => false,
                'message' => 'Payment is not in a successful state; skipping voucher fulfilment.',
            ];
        }

        $purchase = Purchase::with('vouchers')->where('orderid', $payment->orderid)->first();

        if (!$purchase) {
            Log::warning('ORDERSTATUS success but purchase not found', [
                'orderid' => $payment->orderid,
                'credins_id' => $payment->id,
            ]);

            return [
                'completed' => false,
                'mail_sent' => false,
                'message' => 'Purchase record not found for this order.',
            ];
        }

        if (!$force && $this->hasVoucherEmailBeenSent($payment)) {
            Log::info('Manual fulfilment already processed for this payment', [
                'orderid' => $payment->orderid,
                'credins_id' => $payment->id,
            ]);

            return [
                'completed' => false,
                'mail_sent' => false,
                'message' => 'Fulfilment already processed earlier for this order.',
            ];
        }

        $vouchers = $purchase->vouchers;
        if ($vouchers->isEmpty()) {
            Log::error('ORDERSTATUS success but no vouchers linked to purchase', [
                'orderid' => $payment->orderid,
                'credins_id' => $payment->id,
            ]);

            return [
                'completed' => false,
                'mail_sent' => false,
                'message' => 'No vouchers are linked to this purchase.',
            ];
        }

        $updatedVouchers = $this->markPurchaseVouchersSold($payment, $purchase);
        if ($updatedVouchers->isEmpty()) {
            return ['completed' => false, 'mail_sent' => false, 'message' => 'No vouchers available for fulfilment.'];
        }

        $mailResult = $this->sendVoucherEmail(
            $payment,
            $purchase,
            $updatedVouchers,
            null,
            $force ? 'manual-orderstatus' : 'orderstatus'
        );
        $mailSent = $mailResult['sent'];

        Log::channel('vouchers')->info('Manual ORDERSTATUS fulfilment executed', [
            'orderid' => $payment->orderid,
            'credins_id' => $payment->id,
            'voucher_ids' => $updatedVouchers->pluck('id')->all(),
            'mail_sent' => $mailSent,
        ]);

        return [
            'completed' => true,
            'mail_sent' => $mailSent,
            'message' => $mailSent ? null : 'Vouchers were updated, but the email failed to send. Check logs.',
        ];
    }

    public function needsVoucherFulfilment(Credins $payment): bool
    {
        if ($payment->hasRecordedRefund()) {
            return false;
        }
        if ($payment->status !== 'success' || $payment->result !== '00') {
            return false;
        }

        if ($this->hasFailedVoucherEmail($payment)) {
            return true;
        }

        if (!$payment->orderid) {
            return false;
        }

        $purchase = Purchase::with('vouchers')->where('orderid', $payment->orderid)->first();

        if (!$purchase || $purchase->vouchers->isEmpty()) {
            return false;
        }

        foreach ($purchase->vouchers as $voucher) {
            if (!$voucher->is_sold) {
                return true;
            }
        }

        return false;
    }

    private function markPurchaseVouchersSold(Credins $payment, ?Purchase $purchase = null)
    {
        if (!$payment->orderid) {
            return collect();
        }

        $purchase = $purchase ?: Purchase::with('vouchers')->where('orderid', $payment->orderid)->first();

        if (!$purchase) {
            Log::warning('ORDERSTATUS success but purchase not found', [
                'orderid' => $payment->orderid,
                'credins_id' => $payment->id,
            ]);

            return collect();
        }

        $vouchers = $purchase->relationLoaded('vouchers')
            ? $purchase->vouchers
            : $purchase->vouchers()->get();

        if ($vouchers->isEmpty()) {
            Log::error('ORDERSTATUS success but no vouchers linked to purchase', [
                'orderid' => $payment->orderid,
                'credins_id' => $payment->id,
            ]);

            return collect();
        }

        $changedVoucherIds = [];

        $updatedVouchers = DB::transaction(function () use ($payment, $purchase, &$changedVoucherIds) {
            $lockedPayment = Credins::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($lockedPayment->hasRecordedRefund()) {
                return collect();
            }
            $vouchers = $purchase->vouchers()->lockForUpdate()->get();
            return $vouchers->map(function ($voucher) use (&$changedVoucherIds) {
                if (!$voucher->is_sold || $voucher->is_reserved) {
                    $changedVoucherIds[] = $voucher->id;

                    $voucher->update([
                        'is_sold' => true,
                        'is_reserved' => false,
                    ]);
                }

                return $voucher->fresh();
            });
        });

        if (!empty($changedVoucherIds)) {
            Log::channel('vouchers')->info('ORDERSTATUS marked purchase vouchers as sold', [
                'orderid' => $payment->orderid,
                'credins_id' => $payment->id,
                'purchase_id' => $purchase->id,
                'voucher_ids' => $changedVoucherIds,
            ]);
        }

        return $updatedVouchers;
    }

    private function resolveOrderStatusKey(?string $currency): ?string
    {
        return match ($currency) {
            '978' => $this->_orderStatusKeyEur,
            default => $this->_orderStatusKeyLek,
        };
    }

    private function resolveShopId(Credins $payment): ?string
    {
        if (!empty($payment->shopid)) {
            return $payment->shopid;
        }

        $currency = $payment->currency ?? $this->_currency;

        return match ($currency) {
            '978' => $this->_shopIdEur,
            default => $this->_shopIdLek,
        };
    }

    private function calculateOrderStatusMac(string $macString, string $secret): string
    {
        return match ($this->_orderStatusMacAlgorithm) {
            'md5' => strtoupper(md5($macString . '&' . $secret)),
            'sha1', 'sha-1' => strtoupper(sha1($macString . '&' . $secret)),
            'hmac256', 'hmac-sha256', 'hmac' => strtoupper(hash_hmac('sha256', $macString, $secret)),
            default => strtoupper(hash_hmac('sha256', $macString, $secret)),
        };
    }

    // Replace your current generateReqRefNum with this:
	private function generateReqRefNum(?\Carbon\Carbon $when = null): string
	{
		$when = $when ? $when->copy() : Carbon::now($this->_orderStatusTimezone);
		$prefix = $when->format('Ymd'); // first 8 digits = request date (shifted)
		$random = '';
		for ($i = 0; $i < 24; $i++) {
			$random .= random_int(0, 9);
		}
		return $prefix . $random; // exactly 32 digits
	}


    private function buildOrderStatusMacString(array $fields): string
    {
        $parts = [];

        foreach ($fields as $key => $value) {
            $parts[] = "{$key}={$value}";
        }

        return implode('&', $parts);
    }

    private function parseOrderStatusResponse(string $body, array $headers = []): array
    {
        if ($body === '') {
            return [];
        }

        $contentTypeHeader = $headers['Content-Type'][0] ?? null;
        if ($contentTypeHeader && str_contains(strtolower($contentTypeHeader), 'application/json')) {
            $decoded = json_decode($body, true);

            return is_array($decoded) ? $this->uppercaseArrayKeys($decoded) : [];
        }

        $contentType = $contentTypeHeader ? strtolower($contentTypeHeader) : '';
        if (str_contains($contentType, 'xml') || str_starts_with($body, '<')) {
            $xml = @simplexml_load_string($body);

            if ($xml !== false) {
                $decoded = json_decode(json_encode($xml), true);

                return is_array($decoded) ? $this->uppercaseArrayKeys($decoded) : [];
            }
        }

        parse_str($body, $parsed);

        if (!empty($parsed)) {
            return $this->uppercaseArrayKeys($parsed);
        }

        $decoded = json_decode($body, true);

        return is_array($decoded) ? $this->uppercaseArrayKeys($decoded) : [];
    }

    private function applyOrderStatusResponse(Credins $payment, array $response, string $reqRefNum, string $rawBody): bool
    {
        return DB::transaction(function () use ($payment, $response, $reqRefNum, $rawBody) {
            $payment = Credins::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->hasRecordedRefund()) {
                return false;
            }
        $update = [];
        $statusUpdated = false;

        if (isset($response['RESULT'])) {
            $result = (string)$response['RESULT'];
            $update['result'] = $result;
        }

        $authorizations = $this->extractAuthorizations($response);
        if (!empty($authorizations)) {
            $successAuth = $this->findSuccessfulAuthorization($authorizations);

            if ($successAuth) {
                $update['status'] = 'success';
                $update['result'] = $successAuth['TRANSACTIONRESULT'] ?? ($update['result'] ?? '00');
                $update['transactionid'] = $successAuth['TRANSACTIONID'] ?? ($update['transactionid'] ?? null);
                $update['authnumber'] = $successAuth['AUTHORIZATIONNUMBER'] ?? ($update['authnumber'] ?? null);
                $statusUpdated = true;
            } else {
                $failedAuth = $authorizations[0];
                $update['status'] = 'failed';
                $update['result'] = $failedAuth['TRANSACTIONRESULT'] ?? ($update['result'] ?? null);
                $update['transactionid'] = $failedAuth['TRANSACTIONID'] ?? ($update['transactionid'] ?? null);
                $update['authnumber'] = $failedAuth['AUTHORIZATIONNUMBER'] ?? ($update['authnumber'] ?? null);
                $statusUpdated = true;
            }
        } else {
            $orderStatus = $this->extractOrderStatusCode($response);

            if ($orderStatus) {
                if (in_array($orderStatus, ['captured', 'authorized', 'completed', 'executed'])) {
                    $update['status'] = 'success';
                    $statusUpdated = true;

                    if (!isset($update['result']) || $update['result'] === '' || $update['result'] === null) {
                        $update['result'] = '00';
                    }
                } elseif (in_array($orderStatus, ['canceled', 'cancelled', 'denied', 'failed', 'refused'])) {
                    $update['status'] = 'failed';
                    $statusUpdated = true;
                }
            }
        }

        $this->persistOrderStatusMetadata($payment, $response, $reqRefNum, $update, $rawBody);

        $currentStatus = (string)($update['status'] ?? $payment->status ?? '');
        $currentResult = (string)($update['result'] ?? $payment->result ?? '');

        if ($currentStatus === 'success' && $currentResult === '00') {
            $this->markPurchaseVouchersSold($payment);
        }

        if ($statusUpdated) {
            Log::channel('payments')->info('ORDERSTATUS updated payment record', [
                'orderid' => $payment->orderid,
                'status' => $update['status'] ?? null,
                'result' => $update['result'] ?? null,
            ]);
        }

        return $statusUpdated;
        });
    }

    private function persistOrderStatusMetadata(Credins $payment, array $response, string $reqRefNum, array $update = [], ?string $rawBody = null): void
    {
        $timestamp = Carbon::now()->toIso8601String();
        $data = $this->normalizeCredinsData($payment->data);

        $data['order_status_checks'] = $data['order_status_checks'] ?? [];
        $data['order_status_checks'][] = [
            'checked_at' => $timestamp,
            'reqrefnum' => $reqRefNum,
            'response' => $response,
        ];
        $data['order_status_last_response'] = $response;
        $data['order_status_checked_at'] = $timestamp;
        if ($rawBody !== null) {
            $data['order_status_last_raw'] = $rawBody;
        }

        $update['data'] = $data;

        if (!empty($update)) {
            $payment->update($update);
            return;
        }

        $payment->forceFill(['data' => $data])->save();
    }

    private function normalizeCredinsData($data): array
    {
        if (is_array($data)) {
            return $data;
        }

        if (is_string($data) && $data !== '') {
            $decoded = json_decode($data, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        return [];
    }

    private function uppercaseArrayKeys(array $payload): array
    {
        $normalized = [];

        foreach ($payload as $key => $value) {
            if (is_string($key)) {
                $normalized[strtoupper($key)] = is_array($value) ? $this->uppercaseArrayKeys($value) : $value;
            } else {
                $normalized[$key] = is_array($value) ? $this->uppercaseArrayKeys($value) : $value;
            }
        }

        return $normalized;
    }

    private function extractAuthorizations(array $response): array
    {
        $data = $response['DATA'] ?? $response;
        $authorizations = $data['AUTHORIZATION'] ?? null;

        if ($authorizations === null) {
            return [];
        }

        if (isset($authorizations[0]) || empty($authorizations)) {
            return is_array($authorizations) ? array_map(function ($item) {
                return is_array($item) ? $this->uppercaseArrayKeys($item) : $item;
            }, $authorizations) : [];
        }

        return [is_array($authorizations) ? $this->uppercaseArrayKeys($authorizations) : $authorizations];
    }

    private function findSuccessfulAuthorization(array $authorizations): ?array
    {
        foreach ($authorizations as $auth) {
            $result = (string)($auth['TRANSACTIONRESULT'] ?? $auth['RESULT'] ?? '');

            if ($result === '00') {
                return $auth;
            }
        }

        return null;
    }

    private function extractOrderStatusCode(array $response): ?string
    {
        $data = $response['DATA'] ?? $response;
        $orderStatus = $data['ORDERSTATUS'] ?? null;

        if (is_array($orderStatus)) {
            return isset($orderStatus['STATUS']) ? strtolower((string)$orderStatus['STATUS']) : null;
        }

        if (is_string($orderStatus)) {
            return strtolower($orderStatus);
        }

        return null;
    }

    private function createPayment($arr)
    {
        $data = [
            'first_name' => $arr['first_name'],
            'last_name' => $arr['last_name'],
            'uid' => $arr['uid'],
            'ip' => $arr['ip'],
            'page' => $arr['PAGE'],
            'amount' => $arr['AMOUNT'],
            'currency' => $arr['CURRENCY'],
            'lang' => $arr['LANG'],
            'shopid' => $arr['SHOPID'],
            'orderid' => $arr['ORDERID'],
            'urldone' => $arr['URLDONE'],
            'urlback' => $arr['URLBACK'],
            'urlms' => $arr['URLMS'],
            'accountingmode' => $arr['ACCOUNTINGMODE'],
            'authormode' => $arr['AUTHORMODE'],
            'email' => $arr['EMAIL'],
            'shopemail' => $arr['SHOPEMAIL'],
            'mac' => $arr['MAC'],
            'options' => $arr['OPTIONS'],
        ];

        return Credins::create($data);
    }


    private function getVoucher($voucher)
    {
        return [
            'id' => $voucher->id,
            'first_name' => $voucher->purchase->name,
            'last_name' => $voucher->purchase->surname,
            'email' => $voucher->purchase->email,
            'value' => $voucher->purchase->price,
            'currency' => $voucher->currency,
            'name' => $voucher->name,
            'description' => $voucher->description,
        ];
    }

    public function success_transaction($d)
    {

        return [];

    }

    public function analyzeResult($code)
    {

        $arr = [
            '00' => [
                "en" => "Payment successful.",
                "al" => "Pagesa u krye me sukses.",
                "is_success" => true
            ],
            '01' => [
                "en" => "Denied by system",
                "al" => "Refuzuar nga sistemi",
                "is_success" => false
            ],
            '02' => [
                "en" => "Denied due to store configuration issues",
                "al" => "Refuzuar nga konfigurimi i dyqanit",
                "is_success" => false
            ],
            '03' => [
                "en" => "Denied due to communication issues with the authorization circuits",
                "al" => "Refuzuar nga probleme komunikimi me autorizimin e cirkuitit",
                "is_success" => false
            ],
            '04' => [
                "en" => "Denied by card issuer",
                "al" => "Refuzuar nga banka e kartes",
                "is_success" => false
            ],
            '05' => [
                "en" => "Denied due to incorrect card number",
                "al" => "Refuzuar, numri i kartës është i pasaktë",
                "is_success" => false
            ],
            '06' => [
                "en" => "Unforeseen error during processing of request",
                "al" => "Gabim i papritur gjate procesimit te kerkeses",
                "is_success" => false
            ],
            '07' => [
                "en" => "Duplicated order",
                "al" => "Porosi e dubluar",
                "is_success" => false
            ],
            '10' => [
                "en" => "Card not eligible for Installments",
                "al" => "Karta nuk eshte e kualifikuar per pagese me këste",
                "is_success" => false
            ],
            '50' => [
                "en" => "Installments not available",
                "al" => "Pagesa me këste nuk eshte e disponueshme",
                "is_success" => false
            ],
            '51' => [
                "en" => "Installment number out of bounds",
                "al" => "Numri i kësteve jashte limitit",
                "is_success" => false
            ],
            '60' => [
                "en" => "Denied due to failed Riskshield antifraud check",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit Riskshield",
                "is_success" => false
            ],
            '61' => [
                "en" => "Denied due to failed antifraud check AmexPan",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit AmexPan",
                "is_success" => false
            ],
            '62' => [
                "en" => "Denied due to failed antifraud check AmexPanIP",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit AmexPanIP",
                "is_success" => false
            ],
            '63' => [
                "en" => "Denied due to failed antifraud check H3GPan",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit H3GPan",
                "is_success" => false
            ],
            '64' => [
                "en" => "Denied due to failed antifraud check ItaPanCountry",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit ItaPanCountry",
                "is_success" => false
            ],
            '65' => [
                "en" => "Denied due to failed antifraud check PaypalCountry",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit PaypalCountry",
                "is_success" => false
            ],
            '66' => [
                "en" => "Denied due to failed antifraud check CardEnrolledAuthenticate",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit CardEnrolledAuthenticate",
                "is_success" => false
            ],
            '67' => [
                "en" => "Denied due to failed antifraud check PanBlackList",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit PanBlackList",
                "is_success" => false
            ],
            '68' => [
                "en" => "Denied due to failed antifraud check CountryPan",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit CountryPan",
                "is_success" => false
            ],
            '69' => [
                "en" => "Denied due to failed antifraud check PrepaidPan",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit PrepaidPan",
                "is_success" => false
            ],
            '70' => [
                "en" => "Denied due to failed antifraud check DebitPan",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit DebitPan",
                "is_success" => false
            ],
            '71' => [
                "en" => "Denied due to failed antifraud check VirtualPan",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit VirtualPan",
                "is_success" => false
            ],
            '72' => [
                "en" => "Denied due to failed antifraud check ThresholdAmount",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit ThresholdAmount",
                "is_success" => false
            ],
            '73' => [
                "en" => "Denied due to failed antifraud check H3GPanLit",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit H3GPanLit",
                "is_success" => false
            ],
            '74' => [
                "en" => "Denied due to failed antifraud check AcqrBinTab",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit AcqrBinTab",
                "is_success" => false
            ],
            '75' => [
                "en" => "Denied due to failed antifraud check CountryWL",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit CountryWL",
                "is_success" => false
            ],
            '76' => [
                "en" => "Denied due to failed antifraud check PrepgWLPan",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit PrepgWLPan",
                "is_success" => false
            ],
            '77' => [
                "en" => "Denied due to failed antifraud check IllimitPan",
                "al" => "Refuzuar nga kontrolli kunder mashtrimit IllimitPan",
                "is_success" => false
            ],
        ];

        if (!is_numeric($code)) {

            $codeToString = (string) $code;
            if (is_bool($code)) {
                $codeToString = $code ? "true" : "false";
            }

            $this->sendTelegram("Error code is not numeric: " . $codeToString, $this->_telegramGroup);

            return [
                "en" => "Something went wrong, please try again later",
                "al" => "Diçka shkoi gabim, ju lutem provoni përsëri më vonë",
                "is_success" => false
            ];
        }

        if (!array_key_exists($code, $arr)) {
            $this->sendTelegram("Error code is not in array: " . $code, $this->_telegramGroup);

            return [
                "en" => "Something went wrong, please try again later",
                "al" => "Diçka shkoi gabim, ju lutem provoni përsëri më vonë",
                "is_success" => false
            ];
        }

        return $arr[$code];
    }

    public function getNetworkName($code)
    {

        $arr = [
            "01" => "Visa",
            "02" => "Mastercard",
            "04" => "Maestro",
            "06" => "American Express",
            "07" => "Diners",
            "08" => "JCB",
            "80" => "IBAN",
            "81" => "AmazonPay",
            "82" => "EnelX",
            "84" => "Satispay",
            "91" => "BancomatPay (Jiffy)",
            "94" => "Postepay",
            "96" => "MyBank",
            "97" => "Paypal"
        ];

        return isset($arr[$code]) ? $arr[$code] : "Unknown " . $code;
    }


    public function getTransactionType($code)
    {

        $arr = [
            "TT01" => "SSL",
            "TT06" => "VBV",
            "TT07" => "Secure Code",
            "TT08" => "Merchant VBV",
            "TT09" => "Merchant Secure Code",
            "TT10" => "Not authenticated owner VBV",
            "TT11" => "Mail Order Telephone Order",
            "TT13" => "SafeKey",
            "TT14" => "Merchant SafeKey",
            "TT15" => "Not authenticated owner SafeKey",
            "TT16" => "ProtectBuy",
            "TT17" => "Merchant ProtectBuy",
            "TT18" => "Not authenticated owner ProtectBuy",
        ];

        return isset($arr[$code]) ? $arr[$code] : "Unknown " . $code;
    }

    protected function remote_IP()
    {

		if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
			$ip = $_SERVER['HTTP_CLIENT_IP'];
		} elseif (!empty($_SERVER['HTTP_X_REAL_IP'])) {
			$ip = $_SERVER['HTTP_X_REAL_IP'];
		} elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
			$ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
			$ip = preg_replace('/,.*/', '', $ip);
		} else {
			$ip = $_SERVER['REMOTE_ADDR'];
		}

		return preg_replace('/^::ffff:/', '', $ip);
    }

    public function uniqidReal($lenght = 16) {
        if (function_exists("random_bytes")) {
            $bytes = random_bytes(ceil($lenght / 2));
        } elseif (function_exists("openssl_random_pseudo_bytes")) {
            $bytes = openssl_random_pseudo_bytes(ceil($lenght / 2));
        } else {
            throw new Exception("no cryptographically secure random function available");
        }
        return substr(bin2hex($bytes), 0, $lenght);
	}

}
