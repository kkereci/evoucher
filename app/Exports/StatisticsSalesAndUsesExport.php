<?php

namespace App\Exports;

use App\Models\Credins;
use App\Models\Voucher;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class StatisticsSalesAndUsesExport implements FromArray, WithHeadings, WithTitle
{
    public function __construct(
        protected Carbon $from,
        protected Carbon $to
    ) {
    }

    public function title(): string
    {
        return 'Sales_vs_Uses';
    }

    public function headings(): array
    {
        return ['Data', 'Shitje Totale', 'Shitje Credins', 'Shitje BKT', 'Përdorime (Scanime)'];
    }

    public function array(): array
    {
        $salesPerDay = Credins::selectRaw('DATE(created_at) as date, COUNT(*) as total')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->whereIn('status', ['success', 'SUCCESS'])
            ->groupBy('date')
            ->pluck('total', 'date');

        $credinsSalesPerDay = Credins::selectRaw('DATE(created_at) as date, COUNT(*) as total')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->whereIn('status', ['success', 'SUCCESS'])
            ->where(function ($query) {
                $query->whereNull('source')
                    ->orWhere('source', 'credins');
            })
            ->groupBy('date')
            ->pluck('total', 'date');

        $bktSalesPerDay = Credins::selectRaw('DATE(created_at) as date, COUNT(*) as total')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->whereIn('status', ['success', 'SUCCESS'])
            ->where('source', 'bkt')
            ->groupBy('date')
            ->pluck('total', 'date');

        $usesPerDay = Voucher::selectRaw('DATE(scanned_at) as date, COUNT(*) as total')
            ->whereNotNull('scanned_at')
            ->whereBetween('scanned_at', [$this->from, $this->to])
            ->groupBy('date')
            ->pluck('total', 'date');

        return collect(CarbonPeriod::create($this->from, $this->to))
            ->map(fn (Carbon $date) => $date->toDateString())
            ->map(function (string $date) use ($salesPerDay, $credinsSalesPerDay, $bktSalesPerDay, $usesPerDay) {
                return [
                    Carbon::parse($date)->format('d.m.Y'),
                    (int) $salesPerDay->get($date, 0),
                    (int) $credinsSalesPerDay->get($date, 0),
                    (int) $bktSalesPerDay->get($date, 0),
                    (int) $usesPerDay->get($date, 0),
                ];
            })
            ->toArray();
    }
}
