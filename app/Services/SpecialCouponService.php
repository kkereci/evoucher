<?php

namespace App\Services;

use Carbon\CarbonInterface;

class SpecialCouponService
{
    public const SERIAL_LENGTH = 11;

    public function __construct(private readonly AlbanianNidParser $nidParser)
    {
    }

    public function parseNid(string $nid, ?CarbonInterface $asOf = null): ?array
    {
        return $this->nidParser->parse($nid, $asOf);
    }

    public function classifySerial(string $serial): ?array
    {
        $normalized = strtoupper(trim($serial));

        if (strlen($normalized) !== self::SERIAL_LENGTH) {
            return null;
        }

        return match (substr($normalized, 0, 3)) {
            '009' => [
                'serial' => $normalized,
                'document_type' => 'id_card',
                'document_label' => 'Karte ID',
            ],
            '109' => [
                'serial' => $normalized,
                'document_type' => 'passport',
                'document_label' => 'Pasaporte',
            ],
            default => null,
        };
    }

    public function classifyAge(int $age): ?array
    {
        if ($age >= 0 && $age <= 15) {
            return [
                'key' => 'child',
                'label' => 'Femije (0-15 vje)',
                'required_document_type' => 'passport',
                'required_document_label' => 'Pasaporte',
            ];
        }

        if ($age >= 65) {
            return [
                'key' => 'pensionist',
                'label' => 'Pensionist (65+ vjeç)',
                'required_document_type' => 'id_card',
                'required_document_label' => 'Karte ID',
            ];
        }

        return null;
    }

    public function isEligibleCombination(array $serialInfo, array $ageRule): bool
    {
        return $serialInfo['document_type'] === $ageRule['required_document_type'];
    }
}
