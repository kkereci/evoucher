<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminVoucherSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('SQLite required.');
        }
        config(['database.default'=>'sqlite', 'database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null, 'logging.default'=>'null', 'credins.admin_port'=>80,
            'session.driver'=>'array', 'cache.default'=>'array']);
        DB::purge('sqlite');
        Http::preventStrayRequests();
        Mail::fake();
        DB::statement('CREATE TABLE vouchers (id INTEGER PRIMARY KEY, serial TEXT UNIQUE, unique_identifier TEXT UNIQUE, type TEXT, is_sold INTEGER, is_reserved INTEGER, status TEXT, scanned_by INTEGER, scanned_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE purchases (id INTEGER PRIMARY KEY, orderid TEXT, name TEXT, surname TEXT, email TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE purchase_voucher (purchase_id INTEGER, voucher_id INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(purchase_id,voucher_id))');
        DB::statement('CREATE INDEX pv_voucher ON purchase_voucher(voucher_id)');
        DB::statement('CREATE TABLE credins (id INTEGER PRIMARY KEY, orderid TEXT, status TEXT, source TEXT)');
        DB::statement('CREATE INDEX credins_orderid ON credins(orderid)');
        DB::statement('CREATE INDEX purchase_orderid ON purchases(orderid)');
        $migration = require database_path('migrations/2026_12_30_000002_add_admin_voucher_search_indexes.php');
        $migration->up();
        $migration->up(); // Idempotent on existing indexed installations.
        $this->actingAs((new User(['name'=>'Synthetic Admin','is_admin'=>1]))->forceFill(['id'=>99]),'admin');
        $created='2026-12-30 08:00:00';
        DB::table('vouchers')->insert([
            ['id'=>1,'serial'=>'00900000123','unique_identifier'=>'TEST_A','type'=>'ALB_ID','is_sold'=>1,'is_reserved'=>0,'status'=>'used','scanned_by'=>5,'scanned_at'=>$created,'created_at'=>$created],
            ['id'=>2,'serial'=>'00900000456','unique_identifier'=>'TESTBA','type'=>'ALB_ID','is_sold'=>0,'is_reserved'=>1,'status'=>'available','scanned_by'=>null,'scanned_at'=>null,'created_at'=>$created],
            ['id'=>3,'serial'=>'10900000789','unique_identifier'=>'TESTCAA','type'=>'ALB_NP','is_sold'=>0,'is_reserved'=>0,'status'=>'available','scanned_by'=>null,'scanned_at'=>null,'created_at'=>$created],
            ['id'=>4,'serial'=>'10900000999','unique_identifier'=>'TESTDBA','type'=>'ALB_NP','is_sold'=>1,'is_reserved'=>0,'status'=>'closed','scanned_by'=>5,'scanned_at'=>$created,'created_at'=>$created],
        ]);
        DB::table('purchases')->insert(['id'=>1,'orderid'=>'ORDER-ABC','name'=>'Test','surname'=>'Buyer','email'=>'test@example.invalid','created_at'=>$created]);
        DB::table('purchase_voucher')->insert([['purchase_id'=>1,'voucher_id'=>1],['purchase_id'=>1,'voucher_id'=>4]]);
        DB::table('credins')->insert(['id'=>1,'orderid'=>'ORDER-ABC','status'=>'success','source'=>'credins']);
    }

    private function search(array $filters)
    {
        return $this->getJson('/admin/vouchers/search?'.http_build_query($filters));
    }

    public function test_search_modes_match_and_preserve_management_links_and_filters(): void
    {
        $this->search(['query'=>'009','scope'=>'serial'])->assertOk()->assertJsonCount(2,'data');
        $this->search(['query'=>'TEST_','scope'=>'barcode'])->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',1);
        $this->search(['query'=>'00000123'])->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',1);
        $this->search(['query'=>'ORDER-AB','scope'=>'order'])->assertOk()->assertJsonCount(2,'data')->assertJsonPath('data.0.purchase.id',1);
        $this->search(['query'=>'test@','scope'=>'email'])->assertOk()->assertJsonCount(2,'data');
        $this->search(['query'=>'Buyer Test','scope'=>'buyer'])->assertOk()->assertJsonCount(2,'data');
        $this->search(['query'=>'example.invalid','scope'=>'all','type'=>'ALB_NP'])->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',4);
        $this->search(['type'=>'ALB_ID','status'=>'reserved'])->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',2)->assertJsonPath('data.0.is_reserved',true);
        $this->search(['status'=>'available'])->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',3);
        $this->search(['status'=>'used'])->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',1);
        $this->search(['status'=>'closed'])->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',4);
        $this->search(['status'=>'sold'])->assertOk()->assertJsonCount(2,'data');
        $this->search(['query'=>'%'])->assertOk()->assertJsonCount(0,'data');
        $this->search(['scope'=>'bad'])->assertUnprocessable();
        $this->search(['per_page'=>1000])->assertUnprocessable();
    }

    public function test_dashboard_and_search_have_bounded_query_counts_for_large_inventory(): void
    {
        $time='2026-12-30 09:00:00';
        for ($batch=0; $batch<40; $batch++) {
            $vouchers=[]; $purchases=[]; $links=[]; $payments=[];
            for ($i=0; $i<550; $i++) {
                $id=100+$batch*550+$i; $sold=$id%2===0;
                $vouchers[]=['id'=>$id,'serial'=>sprintf('S%09d',$id),'unique_identifier'=>sprintf('B%09d',$id),
                    'type'=>'TYPE'.($id%16),'is_sold'=>(int)$sold,'is_reserved'=>0,'status'=>'available',
                    'created_at'=>$time];
                if ($sold) {
                    $purchases[]=['id'=>$id,'orderid'=>'O'.$id,'name'=>'Synthetic','surname'=>'Person','email'=>"u$id@example.invalid",'created_at'=>$time];
                    $links[]=['purchase_id'=>$id,'voucher_id'=>$id];
                    $payments[]=['id'=>$id,'orderid'=>'O'.$id,'status'=>'success','source'=>'credins'];
                }
            }
            DB::table('vouchers')->insert($vouchers);
            DB::table('purchases')->insert($purchases);
            DB::table('purchase_voucher')->insert($links);
            DB::table('credins')->insert($payments);
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        $start=microtime(true);
        $dashboard=$this->get('/admin');
        $dashboard->assertOk()->assertSee('voucherSearchForm')->assertSee('Menaxho rimbursimin');
        $dashboardQueries=count(DB::getQueryLog());
        $dashboardMs=(microtime(true)-$start)*1000;
        $this->assertLessThanOrEqual(8,$dashboardQueries);
        $summary=collect($dashboard->viewData('voucherSummary'))->keyBy('type');
        $this->assertSame(1,(int)$summary['ALB_ID']['reserved']);
        $this->assertSame(0,(int)$summary['ALB_ID']['unsold']);
        $this->assertSame(1,(int)$summary['ALB_NP']['unsold']);

        DB::flushQueryLog();
        $start=microtime(true);
        $this->search(['scope'=>'all','query'=>'synthetic','per_page'=>15])->assertOk()->assertJsonCount(15,'data')->assertJsonPath('meta.has_more',true);
        $allQueries=DB::getQueryLog();
        $allMs=(microtime(true)-$start)*1000;
        $this->assertLessThanOrEqual(3,count($allQueries));
        foreach ($allQueries as $query) $this->assertStringNotContainsString('count(',strtolower($query['query']));
        $first=$this->search(['scope'=>'serial','query'=>'S','page'=>1])->json('data.0.id');
        $second=$this->search(['scope'=>'serial','query'=>'S','page'=>2])->json('data.0.id');
        $this->assertNotSame($first,$second);
        DB::flushQueryLog();
        $start=microtime(true);
        $this->search(['scope'=>'barcode','query'=>'B000000100'])->assertOk()->assertJsonCount(1,'data');
        $exactMs=(microtime(true)-$start)*1000;
        fwrite(STDERR,sprintf("\nSynthetic 22,004 vouchers: dashboard %d SQL queries %.1f ms, all-search %d queries %.1f ms, barcode %.1f ms\n",$dashboardQueries,$dashboardMs,count($allQueries),$allMs,$exactMs));
        $this->assertTrue(Schema::hasIndex('vouchers','idx_voucher_search_created'));
        DB::disableQueryLog();
    }
}
