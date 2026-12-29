<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpecialCouponLog extends Model
{
    protected $fillable = [
        'attempted_at',
        'operator_id',
        'nid',
        'serial',
        'outcome',
    ];

    protected function casts(): array
    {
        return [
            'attempted_at' => 'datetime',
        ];
    }
}
