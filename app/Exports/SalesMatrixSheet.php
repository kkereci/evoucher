<?php
namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithTitle;
use Illuminate\Support\Facades\DB;
use App\Models\DocumentType;
use Carbon\CarbonPeriod;

class SalesMatrixSheet implements FromView, WithTitle
{
    protected $from;
    protected $to;

    public function __construct($from, $to)
    {
        $this->from = $from;
        $this->to   = $to;
    }

    public function title(): string
    {
        return 'Shitje Ditore';
    }

    public function view(): View
    {
        // 1) Grab all types
        $types = DocumentType::all()->keyBy('value');

        // 2) Build the date range
        $dates = collect(CarbonPeriod::create($this->from, $this->to))
            ->map(fn($d) => $d->toDateString());

        $matrix = [];

        // 3) For each day, count ONLY sold+paid vouchers per type
        foreach ($dates as $date) {
            $sales = DB::table('purchases')
                ->join('purchase_voucher', 'purchases.id',            '=', 'purchase_voucher.purchase_id')
                ->join('vouchers',         'purchase_voucher.voucher_id', '=', 'vouchers.id')
                ->join('credins', 'credins.orderid', '=', 'purchases.orderid')
                ->whereDate('purchases.created_at', $date)
                ->where('vouchers.is_sold', 1)
                ->where('credins.status',   'success')
                ->select('vouchers.type', DB::raw('COUNT(*) as count'))
                ->groupBy('vouchers.type')
                ->pluck('count','type');

            // Fill zeros for missing types
            $matrix[$date] = $types->mapWithKeys(fn($t,$key) => [
                $key => $sales[$key] ?? 0
            ])->toArray();
        }

        // 4) After the loop, sum each column to get your "Total" row
        $totalPerType = [];
        foreach ($types->keys() as $key) {
            $totalPerType[$key] = array_sum(array_column($matrix, $key));
        }

        // 5) Render the Blade view
        return view('admin.exports.sales_matrix', [
            'types'        => $types,
            'matrix'       => $matrix,
            'totalPerType' => $totalPerType,
            'from'         => $this->from,
            'to'           => $this->to,
        ]);
    }
}
