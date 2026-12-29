<?php

namespace App\Exports;

use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class VoucherUsageDetailExport implements FromCollection, WithHeadings, WithTitle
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
        return 'Voucher_Usage_Details';
    }

    public function headings(): array
    {
        return ['Serial', 'Voucher ID', 'Lloji', 'Burimi i Pagesës', 'Data e Shitjes', 'Data e Skanimit', 'Operatori', 'EAI', 'Zyra'];
    }

    public function collection(): Collection
    {
        return Voucher::with([
                'purchases.credins',
                'documentType',
                'scannedBy',
            ])
            ->whereNotNull('scanned_at')
            ->whereBetween('scanned_at', [$this->from, $this->to])
            ->orderBy('scanned_at')
            ->orderBy('created_at')
            ->get()
            ->map(function (Voucher $voucher) {
                $purchase = $voucher->purchases->first();
                $credins = $purchase?->credins;
                $saleDate = $credins?->created_at ?? $purchase?->created_at;

                $scanDate = $voucher->scanned_at
                    ? ($voucher->scanned_at instanceof Carbon
                        ? $voucher->scanned_at
                        : Carbon::parse($voucher->scanned_at))
                    : null;

                $operator = $voucher->scannedBy;
                $operatorName = $operator->name ?? '-';

                // Map voucher type
                $typeCode = $voucher->documentType?->value ?? $voucher->type_description;
                $typeLabel = $this->mapTypeLabel($typeCode);

                return [
                    $voucher->serial,
                    $voucher->unique_identifier,
                    $typeLabel,
                    $credins->source ?? 'credins',
                    optional($saleDate)->format('d.m.Y H:i'),
                    optional($scanDate)->format('d.m.Y H:i'),
                    $operatorName === '' ? '—' : $operatorName,
                    $operator->eai ?? '-',
                    $operator->office_id ?? '-',
                ];
            });
    }

    private function mapTypeLabel(string $code): string
    {
        return self::TYPE_LABELS[$code] ?? $code;
    }
}
