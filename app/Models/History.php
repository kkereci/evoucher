<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class History extends Model
{
    protected $table = 'history';
    protected $fillable = [
        'table_name',
        'record_id',
        'field_name',
        'old_value',
        'new_value',
        'updated_by',
        'created_at',
        'updated_at',
    ];
}
