<?php

namespace App\Imports;

use App\Models\Voucher;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class VouchersImport implements ToModel, WithHeadingRow, WithValidation
{
    public function model(array $row)
    {
        if (!isset($row['serial']) || !isset($row['type'])) {
            Log::error('Invalid row structure', $row);
            throw new \Exception('Invalid row structure: ' . json_encode($row));
        }

        return new Voucher([
            'serial' => $row['serial'],
            'type' => $row['type'],
            'is_sold' => false,
            'is_reserved' => false,
        ]);
    }

    public function rules(): array
    {
        return [
            'serial' => [
                'required',
                Rule::unique('vouchers', 'serial'),
            ],
            'type' => 'required|string',
        ];
    }

    public function customValidationMessages()
    {
        return [
            'serial.unique' => 'Seriali :input ekziston në databazë.',
        ];
    }
}
