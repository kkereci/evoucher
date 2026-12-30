<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VoucherRefund extends Model
{
    protected $fillable = ['purchase_id', 'payment_id', 'orderid', 'amount_minor', 'currency', 'admin_id', 'bank_reference', 'reason', 'vouchers'];
    protected $casts = ['vouchers' => 'array', 'amount_minor' => 'integer'];
}
