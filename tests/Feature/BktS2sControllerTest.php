<?php

namespace Tests\Feature;

use App\Models\DocumentType;
use App\Models\Purchase;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BktS2sControllerTest extends TestCase
{
    private bool $startedTransaction = false;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            DB::connection()->getPdo();
        } catch (\Throwable $exception) {
            $this->markTestSkipped('Database connection is not available: ' . $exception->getMessage());
        }

        DB::beginTransaction();
        $this->startedTransaction = true;
    }

    protected function tearDown(): void
    {
        if ($this->startedTransaction) {
            DB::rollBack();
            $this->startedTransaction = false;
        }

        parent::tearDown();
    }

    public function test_coupons_catalog_includes_english_coupon_name(): void
    {
        config([
            'bkt_s2s.username' => 'bkt',
            'bkt_s2s.password' => 'secret',
            'bkt_s2s.api_port' => 80,
            'bkt_s2s.allowed_ips' => [],
        ]);

        $this->createDocumentType('ALB_ID', 'idcard', '008', 1500);

        $response = $this
            ->withBasicAuth('bkt', 'secret')
            ->getJson('/api/v1/coupons?countryCode=AL');

        $response
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonFragment([
                'couponId' => 'ALB_ID',
                'name' => 'Kartë Identiteti me procedurë standarde',
                'enName' => 'ID Card normal procedure',
            ]);
    }

    public function test_bkt_can_reserve_and_confirm_a_multi_coupon_order(): void
    {
        config([
            'bkt_s2s.username' => 'bkt',
            'bkt_s2s.password' => 'secret',
            'bkt_s2s.allowed_ips' => [],
        ]);

        $this->createDocumentType('ALB_NP', 'passport', '008', 7500);
        $this->createDocumentType('ALB_ID', 'id_card', '008', 1500);

        $passports = collect(range(1, 4))->map(fn (int $index) => Voucher::create([
            'serial' => 'P-' . str_pad((string) $index, 3, '0', STR_PAD_LEFT),
            'type' => 'ALB_NP',
        ]));
        $idCards = collect(range(1, 4))->map(fn (int $index) => Voucher::create([
            'serial' => 'ID-' . str_pad((string) $index, 3, '0', STR_PAD_LEFT),
            'type' => 'ALB_ID',
        ]));

        $reserveResponse = $this
            ->withBasicAuth('bkt', 'secret')
            ->withHeader('X-Request-Id', (string) Str::uuid())
            ->postJson('/api/v1/orders/reserve', [
                'coupons' => [
                    ['couponId' => 'ALB_NP', 'quantity' => 4],
                    ['couponId' => 'ALB_ID', 'quantity' => 4],
                ],
                'customer' => [
                    'firstName' => 'Test',
                    'lastName' => 'Customer',
                    'email' => 'test@example.com',
                ],
                'channel' => 'BKT_SMART',
            ]);

        $reserveResponse
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'RESERVED');

        $orderId = $reserveResponse->json('data.orderId');
        $this->assertNotEmpty($orderId);
        $passports->each(fn (Voucher $voucher) => $this->assertTrue($voucher->fresh()->is_reserved));
        $idCards->each(fn (Voucher $voucher) => $this->assertTrue($voucher->fresh()->is_reserved));

        $confirmResponse = $this
            ->withBasicAuth('bkt', 'secret')
            ->withHeader('X-Request-Id', (string) Str::uuid())
            ->postJson('/api/v1/orders/confirm', [
                'orderId' => $orderId,
                'transactionReference' => 'BKT-TXN-001',
                'paidAmount' => 36000,
                'currency' => 'ALL',
                'paymentTimestamp' => now()->toIso8601String(),
            ]);

        $confirmResponse
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.orderId', $orderId)
            ->assertJsonPath('data.transactionReference', 'BKT-TXN-001')
            ->assertJsonFragment([
                'couponId' => 'ALB_NP',
                'couponCodes' => $passports->map(fn (Voucher $voucher) => $voucher->fresh()->unique_identifier)->values()->all(),
            ])
            ->assertJsonFragment([
                'couponId' => 'ALB_ID',
                'couponCodes' => $idCards->map(fn (Voucher $voucher) => $voucher->fresh()->unique_identifier)->values()->all(),
            ]);

        $passports->each(function (Voucher $voucher) {
            $this->assertTrue($voucher->fresh()->is_sold);
            $this->assertFalse($voucher->fresh()->is_reserved);
        });
        $idCards->each(function (Voucher $voucher) {
            $this->assertTrue($voucher->fresh()->is_sold);
            $this->assertFalse($voucher->fresh()->is_reserved);
        });
        $this->assertNotNull(Purchase::where('orderid', $orderId)->first());
    }

    private function createDocumentType(string $value, string $mainType, string $currency, float $price): DocumentType
    {
        return DocumentType::create([
            'main_type' => $mainType,
            'value' => $value,
            'title' => $value,
            'description' => $value,
            'image_path' => 'test.png',
            'price' => $price,
            'enabled' => true,
            'country' => 'albania',
            'currency' => $currency,
            'estimate' => 1,
        ]);
    }
}
