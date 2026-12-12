<?php

namespace App\Support;

use App\Domain\Support\Format;

/** Brazilian formatting for report views (money, percent, dates); null → "—". */
final class ReportFormat
{
    public static function money(?string $value, bool $signed = false): string
    {
        if ($value === null) {
            return '—';
        }

        $formatted = Format::money($value);

        return $signed && ! str_starts_with($formatted, '−') && bccomp($value, '0', 2) !== 0 ? '+'.$formatted : $formatted;
    }

    /** Estimated AI cost: "US$ 1.234,56". */
    public static function usd(?string $value): string
    {
        return $value === null ? '—' : str_replace('R$', 'US$', Format::money($value));
    }

    public static function percent(?string $value, int $places = 4, bool $signed = false): string
    {
        if ($value === null) {
            return '—';
        }

        return $signed ? Format::signedPercent($value, $places) : Format::percent($value, $places);
    }

    /** "44.00" → "44", "210.50" → "210,5". */
    public static function hours(?string $value): string
    {
        if ($value === null) {
            return '—';
        }

        return str_contains($value, '.') ? rtrim(rtrim(str_replace('.', ',', $value), '0'), ',') : $value;
    }

    public static function date(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));

        return $date === false ? $value : $date->format('d/m/Y');
    }

    public static function dateTime(?string $value): string
    {
        return $value === null ? '—' : (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i');
    }
}
