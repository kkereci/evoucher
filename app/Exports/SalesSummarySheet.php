<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Illuminate\Support\Facades\DB;
use App\Models\DocumentType;
use Maatwebsite\Excel\Concerns\WithTitle;

class SalesSummarySheet implements FromView, WithTitle
{
    protected $from;
    protected $to;

    public function __construct($from, $to)
    {
        $this->from = $from;
        $this->to = $to;
    }
    public function title(): string
    {
        return 'Statistikat';
    }

    public function view(): View
    {
        $types = DocumentType::all()->keyBy('value');

        $stats = collect();

        foreach ($types as $type) {
            $total = DB::table('vouchers')
                ->where('type', $type->value)
                ->count();

            $shitur = DB::table('purchase_voucher')
                ->join('purchases', 'purchases.id', '=', 'purchase_voucher.purchase_id')
                ->join('vouchers',  'vouchers.id',   '=', 'purchase_voucher.voucher_id')
                ->join('credins',   'credins.orderid','=', 'purchases.orderid')
                ->where('vouchers.type',    $type->value)
                ->where('vouchers.is_sold', 1)
                ->whereIn('credins.status', ['success', 'SUCCESS'])
                ->count();

            $shiturCredins = DB::table('purchase_voucher')
                ->join('purchases', 'purchases.id', '=', 'purchase_voucher.purchase_id')
                ->join('vouchers',  'vouchers.id',   '=', 'purchase_voucher.voucher_id')
                ->join('credins',   'credins.orderid','=', 'purchases.orderid')
                ->where('vouchers.type',    $type->value)
                ->where('vouchers.is_sold', 1)
                ->whereIn('credins.status', ['success', 'SUCCESS'])
                ->where(function ($query) {
                    $query->whereNull('credins.source')
                        ->orWhere('credins.source', 'credins');
                })
                ->count();

            $shiturBkt = DB::table('purchase_voucher')
                ->join('purchases', 'purchases.id', '=', 'purchase_voucher.purchase_id')
                ->join('vouchers',  'vouchers.id',   '=', 'purchase_voucher.voucher_id')
                ->join('credins',   'credins.orderid','=', 'purchases.orderid')
                ->where('vouchers.type',    $type->value)
                ->where('vouchers.is_sold', 1)
                ->whereIn('credins.status', ['success', 'SUCCESS'])
                ->where('credins.source', 'bkt')
                ->count();




            $perdorur = DB::table('vouchers')
                ->where('type', $type->value)
                ->where('status', 'used')
                ->count();

            $arkivuar = DB::table('vouchers')
                ->where('type', $type->value)
                ->where('status', 'closed')
                ->count();

            $disponueshem = DB::table('vouchers')
                ->where('type', $type->value)
                ->where('is_sold', '!=', '1')
                ->count();


            $stats->push([
                'lloji' => $type->value,
                'disponueshem' => $disponueshem,
                'shitur' => $shitur,
                'shitur_credins' => $shiturCredins,
                'shitur_bkt' => $shiturBkt,
                'perdorur' => $perdorur,
                'arkivuar' => $arkivuar,
                'total' => $total,
            ]);

        }

        return view('admin.exports.sales_summary', [
            'stats' => $stats
        ]);
    }
}
