<?php

namespace App\Exports;

use App\Models\VoucherRefund;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class VoucherRefundsExport implements FromArray, WithHeadings, WithTitle
{
    public function __construct(protected Carbon $from, protected Carbon $to) {}

    public function title(): string { return 'Refunds'; }

    public function headings(): array
    {
        return ['Refund ID', 'OrderID', 'Date', 'Amount (major units)', 'Currency', 'Voucher serials', 'Voucher types', 'Admin ID', 'Bank reference', 'Reason'];
    }

    public function array(): array
    {
        // One row per refund, not per voucher, so amounts can be summed safely by currency.
        return VoucherRefund::whereBetween('created_at', [$this->from, $this->to])->orderBy('id')->get()->map(fn ($refund) => [
            $refund->id, $refund->orderid, $refund->created_at->format('Y-m-d H:i:s'),
            $refund->amount_minor / 100, $refund->currency,
            implode(', ', array_column($refund->vouchers, 'serial')),
            implode(', ', array_column($refund->vouchers, 'type')),
            $refund->admin_id, $this->safeText($refund->bank_reference), $this->safeText($refund->reason),
        ])->all();
    }

    private function safeText(?string $value): string
    {
        $value = (string) $value;
        return preg_match('/^\s*[=+@-]/u', $value) ? "'".$value : $value;
    }
}
