<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\History;

class Voucher extends Model
{

    protected static function boot()
    {
        parent::boot();

        static::updating(function ($voucher) {
            foreach ($voucher->getDirty() as $field => $newValue) {
                History::create([
                    'table_name' => 'vouchers',
                    'record_id' => $voucher->id,
                    'field_name' => $field,
                    'old_value' => $voucher->getOriginal($field),
                    'new_value' => $newValue,
                    'updated_by' => Auth::id() ?? null,
                ]);
            }
        });

        static::deleting(function ($voucher) {
            foreach ($voucher->getAttributes() as $field => $value) {
                History::create([
                    'table_name' => 'vouchers',
                    'record_id' => $voucher->id,
                    'field_name' => $field,
                    'old_value' => $value,
                    'new_value' => null,
                    'updated_by' => Auth::id() ?? null,
                ]);
            }
        });

        static::creating(function ($voucher) {
            do {
                $voucher->unique_identifier = Str::random(9);
            } while (static::where('unique_identifier', $voucher->unique_identifier)->exists());
        });
    }

    /**
     * @deprecated Use purchases() relationship instead.
     */
    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }
    public function purchases()
    {
        return $this->belongsToMany(Purchase::class, 'purchase_voucher')->withTimestamps();
    }


    public function documentType()
    {
        return $this->belongsTo(DocumentType::class, 'type', 'value');
    }


    protected $fillable = [
        'serial',
        'purchase_id',
        'type',
        'is_sold',
        'is_reserved',
        'scanned_at',
        'scanned_by',
        'status',
    ];
    protected $appends = ['type_description'];

    public function getTypeDescriptionAttribute()
    {
        $descriptions = [
            // Passports
            'ALB_NP' => __('Pasaportë me procedurë të zakonshme'),
            'FT'   => __('Pasaportë me procedurë të shpejtë'),
            'EM_B_P' => __('Pasaportë për Ambasadat në Europë'),
            'EM_US_P'       => __('Pasaportë për në SHBA dhe Kanada'),
            'EM_Border_EU_P'        => __('Pasaportë për në Itali & Greqi'),
            'EM_GB_P'       => __('Pasaporte për në Britaninë e Madhe'),

            // ID Cards
            'ALB_ID'    => __('Kartë Identiteti me procedurë të zakonshme'),
            'ALB_ID_FT' => __('Kartë Identiteti me procedurë të shpejtë'),
            'RP'        => __('Leje qëndrimi për shtetas të huaj'),
			'RP_FT'     => __('Leje qëndrimi me procedurë të shpejtë'),
            'EM_B' => __('Kartë Identiteti për Ambasadat në Europë'),
            'EM_US'     => __('Kartë Identiteti për në SHBA dhe Kanada'),
            'EM_Border_EU'      => __('Kartë Identiteti për në Itali & Greqi'),
            'EM_GB'     => __('Kartë Identiteti për në Britaninë e Madhe'),

            // Special coupons
            'alb_np_red' => __('messages.alb_np_red_title'),
            'alb_id_red' => __('messages.alb_id_red_title'),
            'CHILD' => __('Kupon për fëmijë'),
            'CHILDREN' => __('Kupon për fëmijë'),
            'KID' => __('Kupon për fëmijë'),
            'KIDS' => __('Kupon për fëmijë'),
            'PENSIONIST' => __('Kupon për pensionistë'),
            'PENSIONER' => __('Kupon për pensionistë'),
            'SENIOR' => __('Kupon për pensionistë'),
        ];


        return $descriptions[$this->type] ?? __('Unknown Type');
    }


    public function scannedBy()
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }


}
