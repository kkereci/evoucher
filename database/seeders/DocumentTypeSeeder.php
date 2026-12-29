<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use Illuminate\Database\Seeder;

class DocumentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $passportTypes = [
            'ALB_NP' => ['country' => 'albania', 'estimate' => 10, 'price' => 7500, 'currency' => '008'],
            'FT' => ['country' => 'albania', 'estimate' => 3, 'price' => 18000, 'currency' => '008'],
            'EM_Border_EU_P' => ['country' => 'italy_greece', 'estimate' => 15, 'price' => 170, 'currency' => '978'],
            'EM_US_P' => ['country' => 'usa', 'estimate' => 15, 'price' => 25059, 'currency' => '008'],
            'EM_B_P' => ['country' => 'eu', 'estimate' => 15, 'price' => 130, 'currency' => '978'],
            'EM_GB_P' => ['country' => 'uk', 'estimate' => 15, 'price' => 16730, 'currency' => '008'],
        ];


        $idcardTypes = [
            'ALB_ID' => ['country' => 'albania', 'estimate' => 10, 'price' => 1500, 'currency' => '008'],
            'ALB_ID_FT' => ['country' => 'albania', 'estimate' => 3, 'price' => 3000, 'currency' => '008'],
            'RP' => ['country' => 'albania', 'estimate' => 10, 'price' => 5700, 'currency' => '008'],
			'RP_FT' => ['country' => 'albania', 'estimate' => 3, 'price' => 11400, 'currency' => '008'],
            'EM_Border_EU' => ['country' => 'italy_greece', 'estimate' => 15, 'price' => 16, 'currency' => '978'],
            'EM_US' => ['country' => 'usa', 'estimate' => 15, 'price' => 1879, 'currency' => '008'],
            'EM_B' => ['country' => 'eu', 'estimate' => 15, 'price' => 12, 'currency' => '978'],
            'EM_GB' => ['country' => 'uk', 'estimate' => 15, 'price' => 1673, 'currency' => '008'],
        ];


        foreach ($passportTypes as $type => $data) {
            DocumentType::updateOrCreate(
                ['value' => $type],
                [
                    'main_type' => 'passport',
                    'image_path' => 'images/pasaporte-biometrike.jpg',
                    'value' => $type,
                    'title' => $type . '_title',
                    'description' => $type . '_description',
                    'price' => $data['price'],
                    'currency' => $data['currency'],
                    'country' => $data['country'],
                    'enabled' => true,
                    'estimate' => $data['estimate'],
                ]
            );
        }

        foreach ($idcardTypes as $type => $data) {

            DocumentType::updateOrCreate(
                ['value' => $type],
                [
                    'main_type' => 'idcard',
                    'image_path' => 'images/leter-njoftimi.jpg',
                    'value' => $type,
                    'title' => $type . '_title',
                    'description' => $type . '_description',
                    'price' => $data['price'],
                    'currency' => $data['currency'],
                    'country' => $data['country'],
                    'enabled' => true,
                    'estimate' => $data['estimate'],
                ]
            );
        }

        $this->call(ReducedDocumentTypeSeeder::class);
    }
}
