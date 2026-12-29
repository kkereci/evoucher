<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use Illuminate\Database\Seeder;

class ReducedDocumentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            'alb_np_red' => [
                'main_type' => 'passport',
                'image_path' => 'images/pasaporte-biometrike.jpg',
                'price' => 6000,
            ],
            'alb_id_red' => [
                'main_type' => 'idcard',
                'image_path' => 'images/leter-njoftimi.jpg',
                'price' => 1000,
            ],
        ];

        foreach ($types as $code => $attributes) {
            // Never overwrite an existing catalogue entry or re-enable/disable it on rerun.
            DocumentType::firstOrCreate(
                ['value' => $code],
                $attributes + [
                    'title' => $code . '_title',
                    'description' => $code . '_description',
                    'country' => 'albania',
                    'currency' => '008',
                    'estimate' => 10,
                    'enabled' => false,
                ]
            );
        }
    }
}
