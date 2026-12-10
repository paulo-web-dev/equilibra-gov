<?php

namespace App\Support;

/**
 * CNPJ helpers. Supports both the classic numeric format and the alphanumeric
 * format (IN RFB 2.229/2024, issued since July 2026): the first 12 characters
 * may be 0-9 or A-Z, the last 2 are numeric check digits. Each character is
 * valued as its ASCII code minus 48, which keeps numeric CNPJs backward compatible.
 */
final class Cnpj
{
    private const FIRST_WEIGHTS = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

    private const SECOND_WEIGHTS = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

    /** Strips the mask (dots, slash, dash, spaces) and uppercases. */
    public static function normalize(string $cnpj): string
    {
        return strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $cnpj));
    }

    public static function isValid(string $cnpj): bool
    {
        $cnpj = self::normalize($cnpj);

        if (! preg_match('/^[0-9A-Z]{12}[0-9]{2}$/', $cnpj)) {
            return false;
        }

        // Repeated sequences (00000000000000, 11111111111111, ...) pass the
        // checksum but are not real registrations.
        if (preg_match('/^(.)\1{13}$/', $cnpj)) {
            return false;
        }

        return substr($cnpj, 12, 2) === self::checkDigits(substr($cnpj, 0, 12));
    }

    /** Formats as AA.AAA.AAA/AAAA-DD. Returns the input untouched when invalid. */
    public static function format(string $cnpj): string
    {
        $normalized = self::normalize($cnpj);

        if (strlen($normalized) !== 14) {
            return $cnpj;
        }

        return sprintf(
            '%s.%s.%s/%s-%s',
            substr($normalized, 0, 2),
            substr($normalized, 2, 3),
            substr($normalized, 5, 3),
            substr($normalized, 8, 4),
            substr($normalized, 12, 2),
        );
    }

    /** Computes the two check digits for a 12-character base. */
    public static function checkDigits(string $base): string
    {
        $base = self::normalize($base);

        if (! preg_match('/^[0-9A-Z]{12}$/', $base)) {
            throw new \InvalidArgumentException('A base do CNPJ deve ter 12 caracteres alfanuméricos.');
        }

        $first = self::digit($base, self::FIRST_WEIGHTS);
        $second = self::digit($base.$first, self::SECOND_WEIGHTS);

        return $first.$second;
    }

    /**
     * @param  list<int>  $weights
     */
    private static function digit(string $chars, array $weights): int
    {
        $sum = 0;

        foreach ($weights as $i => $weight) {
            $sum += (ord($chars[$i]) - 48) * $weight;
        }

        $remainder = $sum % 11;

        return $remainder < 2 ? 0 : 11 - $remainder;
    }
}
