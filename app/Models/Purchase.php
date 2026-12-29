<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Purchase extends Model
{

    protected $fillable = [
        'voucher_id',
        'name',
        'surname',
        'email',
        'price',
        'orderid',
        'currency',
    ];

    protected static function boot()
    {
        parent::boot();

        static::updating(function ($purchase) {
            foreach ($purchase->getDirty() as $field => $newValue) {
                History::create([
                    'table_name' => 'purchases',
                    'record_id' => $purchase->id,
                    'field_name' => $field,
                    'old_value' => $purchase->getOriginal($field),
                    'new_value' => $newValue,
                    'updated_by' => Auth::id() ?? null,
                ]);
            }
        });

        static::deleting(function ($purchase) {
            foreach ($purchase->getAttributes() as $field => $value) {
                History::create([
                    'table_name' => 'purchases',
                    'record_id' => $purchase->id,
                    'field_name' => $field,
                    'old_value' => $value,
                    'new_value' => null,
                    'updated_by' => Auth::id() ?? null,
                ]);
            }
        });
    }

    public function voucher()
    {
        return $this->belongsTo(Voucher::class);
    }
    public function vouchers()
    {
        return $this->belongsToMany(Voucher::class, 'purchase_voucher')->withTimestamps();
    }

    public function credins()
    {
        return $this->hasOne(Credins::class, 'orderid', 'orderid');
    }
}
