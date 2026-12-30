<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Credins extends Model
{
    protected $table = 'credins';
    protected $fillable = [
        'first_name',
        'last_name',
        'uid',
        'ip',
        'page',
        'amount',
        'currency',
        'lang',
        'shopid',
        'orderid',
        'urldone',
        'urlback',
        'urlms',
        'accountingmode',
        'authormode',
        'email',
        'shopemail',
        'mac',
        'options',
        'data',
        'transactionid',
        'authnumber',
        'result',
        'status',
        'source',
        'channel',
        'reservation_expires_at',
    ];

    protected $casts = [
        'data' => 'array',
        'reservation_expires_at' => 'datetime',
    ];
    protected static function boot()
    {
        parent::boot();

        static::updating(function ($credins) {
            foreach ($credins->getDirty() as $field => $newValue) {
                History::create([
                    'table_name' => 'credins',
                    'record_id' => $credins->id,
                    'field_name' => $field,
                    'old_value' => self::stringifyValue($credins->getOriginal($field)),
                    'new_value' => self::stringifyValue($newValue),
                    'updated_by' => Auth::id() ?? null,
                ]);
            }
        });

        static::deleting(function ($credins) {
            foreach ($credins->getAttributes() as $field => $value) {
                History::create([
                    'table_name' => 'credins',
                    'record_id' => $credins->id,
                    'field_name' => $field,
                    'old_value' => self::stringifyValue($value),
                    'new_value' => null,
                    'updated_by' => Auth::id() ?? null,
                ]);
            }
        });
    }

    public function refunds()
    {
        return $this->hasMany(VoucherRefund::class, 'payment_id');
    }

    public function hasRecordedRefund(): bool
    {
        return strtolower((string) $this->status) === 'refund' || $this->refunds()->exists();
    }

    private static function stringifyValue($value)
    {
        if (is_array($value) || is_object($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return $value;
    }
}
