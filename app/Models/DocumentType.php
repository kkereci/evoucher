<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentType extends Model
{
    use HasFactory;

    protected $fillable = [
        'main_type', 'value', 'title', 'description', 'image_path', 'price',
        'enabled', 'country', 'currency', 'estimate',
    ];


    public function vouchers()
    {
        return $this->hasMany(Voucher::class, 'type', 'value');
    }
    public function scopeEnabled($query)
    {
        return $query->where('enabled', true);
    }
}
