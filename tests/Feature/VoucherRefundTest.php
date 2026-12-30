<?php

namespace Tests\Feature;

use App\Exports\VoucherRefundsExport;
use App\Exports\VoucherTransactionsExport;
use App\Models\Credins;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRefund;
use App\Services\VoucherRefundService;
use App\Services\CredinsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class VoucherRefundTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite is required.');
        }
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'logging.default' => 'null', 'credins.admin_port' => 80,
            'session.driver' => 'array', 'cache.default' => 'array', 'logging.channels.payments' => config('logging.channels.null')]);
        DB::purge('sqlite');
        Http::preventStrayRequests();
        Mail::fake();
        DB::statement('CREATE TABLE purchases (id INTEGER PRIMARY KEY, orderid TEXT, name TEXT, surname TEXT, email TEXT, price NUMERIC, currency TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE credins (id INTEGER PRIMARY KEY, orderid TEXT, status TEXT, result TEXT, amount NUMERIC, currency TEXT, source TEXT, channel TEXT, data TEXT, transactionid TEXT, first_name TEXT, last_name TEXT, email TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE vouchers (id INTEGER PRIMARY KEY, serial TEXT UNIQUE, unique_identifier TEXT UNIQUE, type TEXT, is_sold INTEGER, is_reserved INTEGER, status TEXT, scanned_at TEXT, scanned_by INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE purchase_voucher (purchase_id INTEGER, voucher_id INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(purchase_id,voucher_id))');
        DB::statement('CREATE TABLE history (id INTEGER PRIMARY KEY, table_name TEXT, record_id INTEGER, field_name TEXT, old_value TEXT, new_value TEXT, updated_by INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE document_types (id INTEGER PRIMARY KEY, value TEXT, price NUMERIC)');
        (require database_path('migrations/2026_12_30_000001_create_voucher_refunds_table.php'))->up();
        DB::table('purchases')->insert(['id'=>1,'orderid'=>'TEST-ORDER','name'=>'Test','surname'=>'Buyer','email'=>'test@example.invalid','price'=>9000,'currency'=>'008']);
        DB::table('credins')->insert(['id'=>1,'orderid'=>'TEST-ORDER','status'=>'success','result'=>'00','amount'=>900000,'currency'=>'008','created_at'=>now(),'updated_at'=>now(),'transactionid'=>'TEST-TXN']);
        DB::table('document_types')->insert([['value'=>'ALB_NP','price'=>7500],['value'=>'ALB_ID','price'=>1500]]);
        DB::table('vouchers')->insert([
            ['id'=>1,'serial'=>'TEST-PP','type'=>'ALB_NP','unique_identifier'=>'OLDPASS01','is_sold'=>1,'is_reserved'=>0,'status'=>'available','scanned_at'=>null,'scanned_by'=>null],
            ['id'=>2,'serial'=>'TEST-ID','type'=>'ALB_ID','unique_identifier'=>'OLDID0001','is_sold'=>1,'is_reserved'=>0,'status'=>'used','scanned_at'=>now(),'scanned_by'=>77],
        ]);
        DB::table('purchase_voucher')->insert([['purchase_id'=>1,'voucher_id'=>1],['purchase_id'=>1,'voucher_id'=>2]]);
        $this->actingAs((new User(['name'=>'Test Admin','is_admin'=>1]))->forceFill(['id'=>99]), 'admin');
    }

    private function postRefund(array $ids, string $amount, bool $confirmed = true)
    {
        return $this->from('/admin/purchase/1/refunds')->post('/admin/purchase/1/refunds', [
            'voucher_ids'=>$ids,'amount'=>$amount,'reason'=>'Bank refund test','bank_reference'=>'BANK-TEST',
            'bank_confirmed'=>$confirmed ? '1' : '0',
        ]);
    }

    public function test_partial_refund_returns_only_unused_voucher_and_retains_original_amount(): void
    {
        $this->get('/admin/purchase/1/refunds')->assertOk()->assertSee('TEST-PP')->assertSee('TEST-ID');
        $this->postRefund([1], '7500')->assertRedirect('/admin/purchase/1/refunds')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('credins',['id'=>1,'amount'=>900000,'status'=>'success','result'=>'00']);
        $this->assertDatabaseHas('purchases',['id'=>1,'price'=>9000]);
        $this->assertDatabaseMissing('purchase_voucher',['purchase_id'=>1,'voucher_id'=>1]);
        $this->assertDatabaseHas('purchase_voucher',['purchase_id'=>1,'voucher_id'=>2]);
        $this->assertDatabaseHas('vouchers',['id'=>1,'is_sold'=>0,'is_reserved'=>0,'status'=>'available']);
        $this->assertDatabaseHas('vouchers',['id'=>2,'is_sold'=>1,'status'=>'used','unique_identifier'=>'OLDID0001']);
        $this->assertNotSame('OLDPASS01',Voucher::find(1)->unique_identifier);
        $refund=VoucherRefund::sole();
        $this->assertSame(750000,$refund->amount_minor);
        $this->assertSame(99,(int)$refund->admin_id);
        $this->assertSame('OLDPASS01',$refund->vouchers[0]['old_identifier']);
        $this->assertSame('BANK-TEST',$refund->bank_reference);
        $this->get('/admin/purchase/1/refunds')->assertOk()->assertSee('1,500.00')->assertSee('7,500.00');
        $this->get('/admin/transactions')->assertOk()->assertSee('partial refund')->assertSee('1,500.00');
        $from=now()->startOfDay(); $to=now()->endOfDay();
        $export=new VoucherTransactionsExport($from,$to);
        $rows=$export->array();
        $this->assertCount(1,$rows);
        $this->assertEquals(150000,$rows[0][array_search('Amount',$export->headings())]);
        $this->assertEquals(900000,$rows[0][array_search('Original Amount',$export->headings())]);
        $this->assertEquals(7500,(new VoucherRefundsExport($from,$to))->array()[0][3]);
        $this->postRefund([1], '7500')->assertSessionHasErrors('refund');
        $this->assertDatabaseCount('voucher_refunds',1);
        // A delayed callback/ORDERSTATUS operation cannot fulfil the refunded original order.
        $this->assertTrue(Credins::find(1)->hasRecordedRefund());
        $this->assertFalse(app(CredinsService::class)->needsVoucherFulfilment(Credins::find(1)));
        $this->assertFalse(app(CredinsService::class)->checkOrderStatus(Credins::find(1))['success']);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_used_voucher_and_excess_amount_and_missing_bank_confirmation_are_rejected(): void
    {
        $this->postRefund([1,2], '9000')->assertSessionHasErrors('refund');
        $this->postRefund([1], '9000')->assertSessionHasErrors('refund');
        $this->postRefund([1], '7500', false)->assertSessionHasErrors('bank_confirmed');
        $this->assertDatabaseCount('voucher_refunds',0);
        $this->assertDatabaseCount('purchase_voucher',2);
        $this->assertDatabaseHas('vouchers',['id'=>1,'is_sold'=>1,'unique_identifier'=>'OLDPASS01']);
    }

    public function test_full_refund_and_sequential_refund_preserve_original_payment(): void
    {
        DB::table('vouchers')->where('id',2)->update(['status'=>'available','scanned_at'=>null,'scanned_by'=>null]);
        $this->postRefund([1], '7500')->assertSessionHasNoErrors();
        $this->postRefund([2], '1400')->assertSessionHasErrors('refund');
        $this->postRefund([2], '1500')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('voucher_refunds',2);
        $this->assertDatabaseCount('purchase_voucher',0);
        $this->assertDatabaseHas('credins',['id'=>1,'amount'=>900000,'status'=>'refund','result'=>'00']);
        $this->assertDatabaseHas('vouchers',['id'=>2,'is_sold'=>0,'status'=>'available']);
        $this->get('/admin/purchase/1/refunds')->assertOk()->assertSee('0.00');
    }

    public function test_direct_full_refund_and_replayed_callback_cannot_restore_old_barcode(): void
    {
        DB::table('vouchers')->where('id',2)->update(['status'=>'available','scanned_at'=>null,'scanned_by'=>null]);
        $this->postRefund([1,2], '9000')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('voucher_refunds',1);
        $this->assertCount(2,VoucherRefund::sole()->vouchers);
        $this->assertDatabaseCount('purchase_voucher',0);
        // Simulate resale of the released passport, then retry the stale original refund action.
        DB::table('purchases')->insert(['id'=>2,'orderid'=>'TEST-ORDER-2','price'=>7500,'currency'=>'008']);
        DB::table('purchase_voucher')->insert(['purchase_id'=>2,'voucher_id'=>1]);
        DB::table('vouchers')->where('id',1)->update(['is_sold'=>1]);
        $this->postRefund([1], '7500')->assertSessionHasErrors('refund');
        $this->assertDatabaseHas('purchase_voucher',['purchase_id'=>2,'voucher_id'=>1]);
        $this->post('/operator/verify',['unique_identifier'=>'OLDPASS01'])->assertSessionHas('error');
        $gateway = \Mockery::mock(CredinsService::class)->makePartial();
        $gateway->shouldReceive('validateMac')->once()->andReturn(true);
        $response = $gateway->registerResponse(['ORDERID'=>'TEST-ORDER','RESULT'=>'00','TRANSACTIONID'=>'TEST-TXN']);
        $this->assertTrue($response['refunded']);
        $this->assertDatabaseHas('credins',['id'=>1,'amount'=>900000,'status'=>'refund','result'=>'00']);
        $this->assertDatabaseCount('voucher_refunds',1);
        Http::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_bkt_confirmation_retry_cannot_reissue_a_refunded_order(): void
    {
        config(['logging.channels.bkt'=>config('logging.channels.null'),
            'bkt_s2s.username'=>'test-bkt','bkt_s2s.password'=>'test-secret','bkt_s2s.api_port'=>80,'bkt_s2s.allowed_ips'=>[]]);
        DB::table('credins')->where('id',1)->update(['source'=>'bkt']);
        $this->postRefund([1], '7500')->assertSessionHasNoErrors();
        $this->withBasicAuth('test-bkt','test-secret')
            ->withHeader('X-Request-Id',(string) \Illuminate\Support\Str::uuid())
            ->postJson('/api/v1/orders/confirm',[
                'orderId'=>'TEST-ORDER','transactionReference'=>'TEST-TXN','paidAmount'=>9000,
                'currency'=>'ALL','paymentTimestamp'=>now()->toIso8601String(),
            ])->assertStatus(409);
        $this->assertDatabaseHas('vouchers',['id'=>1,'is_sold'=>0]);
        $this->assertDatabaseHas('credins',['id'=>1,'amount'=>900000,'status'=>'success']);
        Http::assertNothingSent();
    }

    public function test_ordinary_operator_cannot_access_refund_endpoint(): void
    {
        $this->actingAs((new User(['name'=>'Test Operator','is_admin'=>0]))->forceFill(['id'=>78]), 'admin');
        $this->get('/admin/purchase/1/refunds')->assertRedirect('/');
        $this->postRefund([1], '7500')->assertRedirect('/');
        $this->assertDatabaseCount('voucher_refunds',0);
    }
}
