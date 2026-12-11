<?php

namespace App\Domain\Support;

/**
 * Brazilian number formatting for the calculation memory (R$ 1.234,56;
 * 6,3612%). Uses a real minus sign (−) so negatives stand out in reports.
 */
final class Format
{
    public static function money(string $value): string
    {
        $rounded = Decimal::round($value, 2);
        $negative = str_starts_with($rounded, '-');

        return ($negative ? '−' : '').'R$ '.self::number(ltrim($rounded, '-'), 2);
    }

    public static function percent(string $percent, int $places = 4): string
    {
        $rounded = Decimal::round($percent, $places);
        $negative = str_starts_with($rounded, '-');

        return ($negative ? '−' : '').self::number(ltrim($rounded, '-'), $places).'%';
    }

    /** Like percent(), with an explicit "+" for increases. */
    public static function signedPercent(string $percent, int $places = 4): string
    {
        $formatted = self::percent($percent, $places);

        return Decimal::cmp(Decimal::round($percent, $places), '0') > 0 ? '+'.$formatted : $formatted;
    }

    public static function decimal(string $value, int $places): string
    {
        $rounded = Decimal::round($value, $places);
        $negative = str_starts_with($rounded, '-');

        return ($negative ? '−' : '').self::number(ltrim($rounded, '-'), $places);
    }

    private static function number(string $unsigned, int $places): string
    {
        [$integer, $decimals] = array_pad(explode('.', $unsigned, 2), 2, '');
        $integer = strrev(implode('.', str_split(strrev($integer), 3)));

        return $places > 0 ? $integer.','.str_pad($decimals, $places, '0') : $integer;
    }
}
