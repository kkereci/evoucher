<?php

namespace App\Http\Controllers;

use App\Models\Voucher;
use App\Models\SpecialCouponLog;
use App\Services\SpecialCouponService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Picqer\Barcode\BarcodeGeneratorPNG;
use Throwable;

class OperatorController extends Controller
{
    public function index()
    {
        $operatorId = auth()->id();
        $recentScans = Voucher::with(['purchases'])
            ->whereNotNull('scanned_at')
            ->where('scanned_by', $operatorId)
            ->latest('scanned_at')
            ->limit(20)
            ->get();

        return view('operator.panel', compact('recentScans'));
    }

    public function search(Request $request)
    {
        $operatorId = auth()->id();
        $query = $request->input('query');

        $vouchers = Voucher::with(['purchases'])
            ->where(function ($q) use ($query) {
                $q->where('serial', 'like', "%{$query}%")
                    ->orWhere('unique_identifier', 'like', "%{$query}%")
                    ->orWhereHas('purchases', function ($subQ) use ($query) {
                        $subQ->where('email', 'like', "%{$query}%")
                            ->orWhere('name', 'like', "%{$query}%")
                            ->orWhere('surname', 'like', "%{$query}%")
                            ->orWhere('orderid', 'like', "%{$query}%");
                    });
            })
            ->whereNotNull('scanned_at')
            ->where('scanned_by', $operatorId)
            ->limit(20)
            ->get();

        $vouchers->each(function ($voucher) {
            $voucher->type_description = $voucher->type_description;

            if ($voucher->purchases->isNotEmpty()) {
                $voucher->purchases->transform(function ($purchase) {
                    $purchase->formatted_created_at = \Carbon\Carbon::parse($purchase->created_at)->format('Y-m-d H:i:s');
                    return $purchase;
                });
            }
        });



        return response()->json($vouchers);
    }


    public function verify(Request $request)
    {
        $request->validate([
            'unique_identifier' => 'required|string',
        ]);

        // Serialize redemption against a refund of the same voucher.
        return \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
        $voucher = Voucher::where('unique_identifier', $request->unique_identifier)->where('is_sold', true)->lockForUpdate()->first();

        if ($voucher) {
            if ($voucher->scanned_at) {
                $scannedBy = $voucher->scanned_by ? $voucher->scannedBy->name : 'Unknown';
                return redirect()->back()->with('warning', "This voucher was already scanned on {$voucher->scanned_at} by {$scannedBy}.");
            }

            if ($this->markSerialUsedExternally($voucher->serial)) {
                $this->markVoucherScanned($voucher);
                session()->flash('success', "Voucher Serial: {$voucher->serial} marked as used.");
                session()->flash('serial', $voucher->serial);
                return redirect()->back()->with([
                    'success' => "Serial: {$voucher->serial}.",
                    'serial'  => $voucher->serial
                ]);

            }
            return redirect()->back()->with('error', 'Failed to mark voucher as used.');
        }
        return redirect()->back()->with('error', 'Invalid voucher, or it has not been sold yet.');
        });
    }

    public function verifySpecial(Request $request, SpecialCouponService $specialCoupons)
    {
        $request->validate([
            'special_serial' => 'required|string',
            'nid' => 'required|string',
        ], [], [
            'special_serial' => 'coupon serial',
            'nid' => 'NID',
        ]);

        $serial = trim((string) $request->input('special_serial'));
        $nid = trim((string) $request->input('nid'));
        $operatorId = auth()->id();
        $asOf = now(config('app.timezone'));
        $person = $specialCoupons->parseNid($nid, $asOf);
        $serialInfo = $specialCoupons->classifySerial($serial);

        if (! $person) {
            $this->recordSpecialCouponAttempt($serial, $nid, 'invalid_nid');

            Log::channel('special_coupons')->warning('Special coupon rejected: invalid NID.', [
                'operator_id' => $operatorId,
                'serial' => $serial,
                'nid' => strtoupper($nid),
                'reason' => 'invalid_nid',
            ]);

            return back()
                ->withInput($request->only('special_serial', 'nid'))
                ->with('special_error', 'NID nuk eshte i vlefshem ose datelindja nuk eshte e sakte.');
        }

        if (! $serialInfo) {
            $this->recordSpecialCouponAttempt($serial, $nid, 'invalid_serial_format');

            Log::channel('special_coupons')->warning('Special coupon rejected: invalid serial format.', $this->specialCouponLogContext(
                $serial,
                $person,
                'invalid_serial_format'
            ));

            return back()
                ->withInput($request->only('special_serial', 'nid'))
                ->with('special_error', 'kuponi nuk eshte i vlefshem per aplikim me cmim te reduktuar');
        }

        $ageRule = $specialCoupons->classifyAge($person['age']);

        if (! $ageRule) {
            $this->recordSpecialCouponAttempt($serial, $nid, 'age_not_eligible');

            Log::channel('special_coupons')->warning('Special coupon rejected: age is not eligible.', $this->specialCouponLogContext(
                $serial,
                $person,
                'age_not_eligible'
            ));

            return back()
                ->withInput($request->only('special_serial', 'nid'))
                ->with('special_error', "Mosha {$person['age']} nuk ploteson kushtet per kupon special femije ose pensionist.");
        }

        if (! $specialCoupons->isEligibleCombination($serialInfo, $ageRule)) {
            $this->recordSpecialCouponAttempt($serial, $nid, 'document_age_mismatch');

            Log::channel('special_coupons')->warning('Special coupon rejected: serial document does not match age rule.', $this->specialCouponLogContext(
                $serial,
                $person,
                'document_age_mismatch'
            ));

            return back()
                ->withInput($request->only('special_serial', 'nid'))
                ->with('special_error', "{$ageRule['label']} kerkon {$ageRule['required_document_label']}. Ky serial eshte {$serialInfo['document_label']}.");
        }

        $this->recordSpecialCouponAttempt($serial, $nid, 'validated');

        Log::channel('special_coupons')->info('Special coupon validated.', $this->specialCouponLogContext(
            $serial,
            $person,
            'validated'
        ));

        return back()->with([
            'special_success' => 'Kuponi special eshte validuar.',
            'special_serial' => $serialInfo['serial'],
            'special_coupon_label' => $ageRule['label'],
            'special_document_label' => $serialInfo['document_label'],
            'special_nid' => $person['nid'],
            'special_birth_date' => $person['birth_date_formatted'],
            'special_age' => $person['age'],
        ]);
    }

    private function recordSpecialCouponAttempt(string $serial, string $nid, string $outcome): void
    {
        SpecialCouponLog::create([
            'attempted_at' => now(),
            'operator_id' => auth()->id(),
            'nid' => strtoupper(trim($nid)),
            'serial' => strtoupper(trim($serial)),
            'outcome' => $outcome,
        ]);
    }

    public function generatePDF($id)
    {
        $voucher = Voucher::findOrFail($id);

        if (!$voucher->serial) {
            return back()->with('error', 'Serial number missing for this voucher.');
        }

        $barcodeGenerator = new BarcodeGeneratorPNG();
        $barcodeData = base64_encode($barcodeGenerator->getBarcode($voucher->serial, $barcodeGenerator::TYPE_CODE_128));

        if (!$barcodeData) {
            return back()->with('error', 'Barcode generation failed.');
        }
        $purchase = $voucher->purchases->first();
        $fullname = $purchase ? $purchase->name . ' ' . $purchase->surname : 'N/A';
        $pdf = Pdf::loadView('voucher.operator_pdf', [
            'voucher' => $voucher,
            'serial' => $voucher->serial,
            'barcodeBase64' => $barcodeData,
            'buyername' => $fullname,
            'orderid' => $purchase ? $purchase->orderid : 'N/A',
        ])->setPaper('a4', 'portrait');

        return $pdf->stream("voucher_{$voucher->serial}.pdf");
    }

    private function markSerialUsedExternally(string $serial): bool
    {
        $usedUrl = trim((string) env('USED_URL'));

        if ($usedUrl === '') {
            Log::warning('USED_URL is not configured.', ['serial' => $serial]);
            return false;
        }

        try {
            $response = Http::put(rtrim($usedUrl, '/') . '/' . $serial);
        } catch (Throwable $exception) {
            Log::warning('Failed to call USED url.', [
                'serial' => $serial,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }

        $responseData = $response->json();

        if (($responseData['statusCode'] ?? null) === 200) {
            return true;
        }

        Log::warning('Error getting response 200 from USED url.', [
            'serial' => $serial,
            'http_status' => $response->status(),
            'body' => $response->body(),
        ]);

        return false;
    }

    private function markVoucherScanned(Voucher $voucher): void
    {
        $voucher->update([
            'scanned_at' => now(),
            'scanned_by' => auth()->id(),
            'status' => 'used',
        ]);
    }

    private function specialCouponLogContext(string $serial, array $person, string $reason): array
    {
        return [
            'operator_id' => auth()->id(),
            'serial' => $serial,
            'nid' => $person['nid'],
            'birth_date' => $person['birth_date_formatted'],
            'age' => $person['age'],
            'gender' => $person['gender'],
            'reason' => $reason,
        ];
    }
}
