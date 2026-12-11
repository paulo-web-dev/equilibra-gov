<?php

namespace App\Domain\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Strict calendar-date parsing (Y-m-d, no overflow such as 2027-13-01). */
final class Dates
{
    public static function parse(CarbonInterface|string $value): ?CarbonImmutable
    {
        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value)->startOfDay();
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== null && $date->format('Y-m-d') === $value ? $date : null;
    }
}
