<?php

namespace Tests\Feature;

use App\Exports\VoucherTransactionsExport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VoucherTransactionsCurrencyTest extends TestCase
{
    public function test_finance_export_labels_the_payment_currency_without_changing_amounts(): void
    {
        config(['database.default' => 'finance_test', 'database.connections.finance_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);

        DB::statement('CREATE TABLE vouchers (id INTEGER, serial TEXT, status TEXT, scanned_at TEXT, is_sold INTEGER, type TEXT)');
        DB::statement('CREATE TABLE purchases (id INTEGER, orderid TEXT, currency TEXT)');
        DB::statement('CREATE TABLE purchase_voucher (voucher_id INTEGER, purchase_id INTEGER)');
        DB::statement('CREATE TABLE credins (id INTEGER PRIMARY KEY, orderid TEXT, status TEXT, source TEXT, channel TEXT, transactionid TEXT, email TEXT, amount NUMERIC, currency TEXT, result TEXT, updated_at TEXT)');

        DB::statement('CREATE TABLE voucher_refunds (payment_id INTEGER, amount_minor INTEGER)');
        $currencies = ['978', '008', 'eur', 'ALL', null, 'GBP'];
        foreach ($currencies as $id => $currency) {
            DB::table('vouchers')->insert(['id' => $id, 'serial' => "serial-$id", 'is_sold' => 1]);
            // A different purchase currency must not override the payment currency.
            DB::table('purchases')->insert(['id' => $id, 'orderid' => "order-$id", 'currency' => 'USD']);
            DB::table('purchase_voucher')->insert(['voucher_id' => $id, 'purchase_id' => $id]);
            DB::table('credins')->insert([
                'orderid' => "order-$id", 'transactionid' => "tx-$id", 'currency' => $currency,
                'amount' => 123.45, 'updated_at' => '2026-09-14 12:00:00',
            ]);
        }

        $export = new VoucherTransactionsExport(Carbon::parse('2026-09-14')->startOfDay(), Carbon::parse('2026-09-14')->endOfDay());
        $rows = $export->array();
        $currencyIndex = array_search('Currency', $export->headings(), true);
        $amountIndex = array_search('Amount', $export->headings(), true);

        $this->assertSame(['EUR', 'ALL', 'EUR', 'ALL', 'Unknown', 'GBP'], array_column($rows, $currencyIndex));
        foreach ($rows as $row) {
            $this->assertCount(count($export->headings()), $row);
            $this->assertEquals(123.45, $row[$amountIndex]);
        }
        DB::purge('finance_test');
    }
}
