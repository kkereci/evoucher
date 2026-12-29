<?php

namespace App\Exports;

use App\Models\DocumentType;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class UsedVouchersByTypeExport implements FromArray, WithHeadings, WithTitle
{
    private const TYPE_LABELS = [
        'ALB_ID_FT' => 'FT ID AL',
        'ALB_ID' => 'ID AL',
        'EM_Border_EU_P' => 'GREQI-ITALI PP',
        'EM_GB' => 'ANGLI ID',
        'EM_US' => 'USA ID',
        'ALB_NP' => 'PP AL',
        'alb_np_red' => 'PP AL RED',
        'alb_id_red' => 'ID AL RED',
        'FT' => 'FT PP AL',
        'EM_Border_EU' => 'GREQI-ITALI ID',
        'EM_GB_P' => 'ANGLI PP',
        'RP' => 'LQ',
        'RP_FT' => 'LQ FT',
        'EM_B_P' => 'EUROPE PP',
        'EM_B' => 'EUROPE ID',
        'EM_US_P' => 'USA PP',
    ];

    public function __construct(
        protected Carbon $from,
        protected Carbon $to
    ) {
    }

    public function title(): string
    {
        return 'Used_By_Type';
    }

    public function headings(): array
    {
        return ['Lloji', 'Shitje Totale', 'Shitje Credins', 'Shitje BKT', 'Skanuar'];
    }

    public function array(): array
    {
        $salesCounts = DB::table('purchase_voucher as pv')
            ->join('purchases as p', 'pv.purchase_id', '=', 'p.id')
            ->join('credins as c', 'c.orderid', '=', 'p.orderid')
            ->join('vouchers as v', 'pv.voucher_id', '=', 'v.id')
            ->whereBetween('c.created_at', [$this->from, $this->to])
            ->whereIn('c.status', ['success', 'SUCCESS'])
            ->select('v.type', DB::raw('COUNT(*) as total'))
            ->groupBy('v.type')
            ->pluck('total', 'v.type');

        $credinsSalesCounts = DB::table('purchase_voucher as pv')
            ->join('purchases as p', 'pv.purchase_id', '=', 'p.id')
            ->join('credins as c', 'c.orderid', '=', 'p.orderid')
            ->join('vouchers as v', 'pv.voucher_id', '=', 'v.id')
            ->whereBetween('c.created_at', [$this->from, $this->to])
            ->whereIn('c.status', ['success', 'SUCCESS'])
            ->where(function ($query) {
                $query->whereNull('c.source')
                    ->orWhere('c.source', 'credins');
            })
            ->select('v.type', DB::raw('COUNT(*) as total'))
            ->groupBy('v.type')
            ->pluck('total', 'v.type');

        $bktSalesCounts = DB::table('purchase_voucher as pv')
            ->join('purchases as p', 'pv.purchase_id', '=', 'p.id')
            ->join('credins as c', 'c.orderid', '=', 'p.orderid')
            ->join('vouchers as v', 'pv.voucher_id', '=', 'v.id')
            ->whereBetween('c.created_at', [$this->from, $this->to])
            ->whereIn('c.status', ['success', 'SUCCESS'])
            ->where('c.source', 'bkt')
            ->select('v.type', DB::raw('COUNT(*) as total'))
            ->groupBy('v.type')
            ->pluck('total', 'v.type');

        $usedCounts = Voucher::select('type', DB::raw('COUNT(*) as total'))
            ->whereNotNull('scanned_at')
            ->whereBetween('scanned_at', [$this->from, $this->to])
            ->groupBy('type')
            ->pluck('total', 'type');

        $types = DocumentType::all()->keyBy('value');

        return $types->map(function ($type, $key) use ($salesCounts, $credinsSalesCounts, $bktSalesCounts, $usedCounts) {
            $sales = (int) $salesCounts->get($key, 0);
            $credinsSales = (int) $credinsSalesCounts->get($key, 0);
            $bktSales = (int) $bktSalesCounts->get($key, 0);
            $used = (int) $usedCounts->get($key, 0);

            return [
                $this->mapTypeLabel($key),
                $sales,
                $credinsSales,
                $bktSales,
                $used,
            ];
        })->filter(fn ($row) => $row[1] > 0 || $row[4] > 0)->values()->toArray();
    }

    private function mapTypeLabel(string $code): string
    {
        return self::TYPE_LABELS[$code] ?? $code;
    }
}
