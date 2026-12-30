<?php

namespace App\Exports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class VoucherTransactionsExport implements FromArray, WithHeadings, WithTitle
{
    public function __construct(
        protected Carbon $from,
        protected Carbon $to
    ) {
    }

    public function title(): string
    {
        return 'Voucher_Transactions';
    }

    public function headings(): array
    {
        return [
            'Serial',
            'Voucher Status',
			'Scan date',
            'Voucher ID',
            'Purchase ID',
            'Purchase OrderID',
            'Credins Status',
            'Payment Source',
            'Channel',
            'Transaction ID',
            'Buyer Email',
            'Credins OrderID',
            'Amount',
            'Currency',
            'Voucher Type',
            'Credins Result',
            'Credins Updated At',
            'Original Amount',
            'Refunded Amount',
        ];
    }

    public function array(): array
    {
        return DB::table('vouchers as v')
            ->join('purchase_voucher as pv', 'v.id', '=', 'pv.voucher_id')
            ->join('purchases as p', 'p.id', '=', 'pv.purchase_id')
            ->join('credins as c', 'c.orderid', '=', 'p.orderid')
            ->leftJoinSub(DB::table('voucher_refunds')->selectRaw('payment_id, SUM(amount_minor) as refunded')->groupBy('payment_id'), 'r', 'r.payment_id', '=', 'c.id')
            ->whereBetween('c.updated_at', [$this->from, $this->to])
            ->where('v.is_sold', 1)
            ->orderBy('c.transactionid')
            ->get([
                'v.serial',
                'v.status as voucher_status',
				'v.scanned_at',
                'v.id as voucher_id',
                'p.id as purchase_id',
                'p.orderid as purchase_orderid',
                'c.status as credins_status',
                'c.source',
                'c.channel',
                'c.transactionid',
                'c.email',
                'c.orderid as credins_orderid',
                'c.amount',
                DB::raw('COALESCE(r.refunded, 0) as refunded'),
                'c.currency',
                'v.type',
                'c.result',
                'c.updated_at',
            ])
            ->map(function ($row) {
                return [
                    $row->serial,
                    $row->voucher_status,
					$row->scanned_at ?? '--',
                    $row->voucher_id,
                    $row->purchase_id,
                    $row->purchase_orderid,
                    $row->credins_status,
                    $row->source ?? 'credins',
                    $row->channel ?? '--',
                    $row->transactionid,
                    $row->email,
                    $row->credins_orderid,
                    max(0, (float) $row->amount - (float) $row->refunded),
                    match (strtoupper(trim((string) $row->currency))) {
                        '008', '8', 'ALL', 'LEK', 'LEKE' => 'ALL',
                        '978', 'EUR' => 'EUR',
                        '840', 'USD' => 'USD',
                        '' => 'Unknown',
                        default => strtoupper(trim((string) $row->currency)),
                    },
                    $row->type,
                    $row->result,
                    $row->updated_at,
                    $row->amount,
                    $row->refunded,
                ];
            })
            ->toArray();
    }
}
