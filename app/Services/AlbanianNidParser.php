<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class AlbanianNidParser
{
    private const FIRST_DECADE_YEAR = 1900;

    public function parse(string $nid, ?CarbonInterface $asOf = null): ?array
    {
        $normalized = strtoupper(trim($nid));

        if (! preg_match('/^[A-Z][0-9]{8}[A-Z]$/', $normalized)) {
            return null;
        }

        $asOf = $asOf ? CarbonImmutable::instance($asOf) : CarbonImmutable::now();
        $decadeOffset = ord($normalized[0]) - ord('A');
        $year = self::FIRST_DECADE_YEAR + ($decadeOffset * 10) + (int) $normalized[1];
        $monthCode = (int) substr($normalized, 2, 2);
        $gender = 'male';

        if ($monthCode >= 51 && $monthCode <= 62) {
            $month = $monthCode - 50;
            $gender = 'female';
        } elseif ($monthCode >= 1 && $monthCode <= 12) {
            $month = $monthCode;
        } else {
            return null;
        }

        $day = (int) substr($normalized, 4, 2);

        if (! checkdate($month, $day, $year)) {
            return null;
        }

        $birthDate = CarbonImmutable::create($year, $month, $day, 0, 0, 0, $asOf->getTimezone());

        if ($birthDate->greaterThan($asOf)) {
            return null;
        }

        return [
            'nid' => $normalized,
            'birth_date' => $birthDate,
            'birth_date_formatted' => $birthDate->format('d/m/Y'),
            'age' => $birthDate->diff($asOf)->y,
            'gender' => $gender,
        ];
    }
}
