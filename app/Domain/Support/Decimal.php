<?php

namespace App\Domain\Support;

use DivisionByZeroError;

/**
 * bcmath arithmetic on decimal strings. Intermediate values keep SCALE
 * places; only final results are rounded (half up, away from zero).
 */
final class Decimal
{
    public const SCALE = 12;

    public static function add(string $a, string $b): string
    {
        return bcadd($a, $b, self::SCALE);
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, self::SCALE);
    }

    public static function mul(string $a, string $b): string
    {
        return bcmul($a, $b, self::SCALE);
    }

    public static function div(string $a, string $b): string
    {
        if (bccomp($b, '0', self::SCALE) === 0) {
            throw new DivisionByZeroError('Divisão por zero no cálculo.');
        }

        return bcdiv($a, $b, self::SCALE);
    }

    /** "10.4" (percentage points) → "0.104". */
    public static function fraction(string $percent): string
    {
        return self::div($percent, '100');
    }

    /** "0.104" → "10.4" (percentage points). */
    public static function percent(string $fraction): string
    {
        return self::mul($fraction, '100');
    }

    public static function cmp(string $a, string $b): int
    {
        return bccomp($a, $b, self::SCALE);
    }

    public static function min(string $a, string $b): string
    {
        return self::cmp($a, $b) <= 0 ? $a : $b;
    }

    public static function abs(string $a): string
    {
        return self::cmp($a, '0') < 0 ? self::mul($a, '-1') : $a;
    }

    public static function isZero(string $a): bool
    {
        return self::cmp($a, '0') === 0;
    }

    /** Plain decimal literal ("1500.5", "-3", "0.10"); no thousands separator, no exponent. */
    public static function isValid(string $value): bool
    {
        return preg_match('/^-?\d+(\.\d+)?$/', $value) === 1;
    }

    /** Half up, away from zero. Never returns negative zero. */
    public static function round(string $value, int $places): string
    {
        $half = '0.'.str_repeat('0', $places).'5';

        $rounded = bccomp($value, '0', self::SCALE) < 0
            ? bcsub($value, $half, $places)
            : bcadd($value, $half, $places);

        return bccomp($rounded, '0', $places) === 0 ? bcadd('0', '0', $places) : $rounded;
    }
}
