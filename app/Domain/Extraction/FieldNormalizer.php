<?php

namespace App\Domain\Extraction;

use App\Domain\Extraction\Data\FieldDefinition;
use App\Domain\Extraction\Data\FieldType;
use App\Domain\Extraction\Exceptions\InvalidFieldValue;
use App\Domain\Support\Dates;
use App\Domain\Support\Decimal;
use App\Support\Cnpj;

/**
 * Turns a value written by the model or by a reviewer into the canonical form
 * stored for its type. Tolerates Brazilian notation ("R$ 1.500.000,00",
 * "5,00%", "01/03/2026"); anything else is rejected with a message in Portuguese.
 */
final class FieldNormalizer
{
    private const MAX_TEXT = 5000;

    /**
     * @throws InvalidFieldValue
     */
    public static function normalize(FieldDefinition $field, string $raw): string
    {
        $value = trim($raw);

        if ($value === '') {
            throw new InvalidFieldValue("{$field->label}: valor vazio.");
        }

        return match ($field->type) {
            FieldType::Text => self::text($field, $value),
            FieldType::Money => Decimal::round(self::number($field, $value, 'R$'), 2),
            FieldType::Percent => self::percent($field, $value),
            FieldType::Hours => self::hours($field, $value),
            FieldType::Date => self::date($field, $value),
            FieldType::Cnpj => self::cnpj($field, $value),
            FieldType::IbgeCode => self::ibge($field, $value),
            FieldType::Boolean => self::boolean($field, $value),
            FieldType::Choice => self::choice($field, $value),
        };
    }

    private static function text(FieldDefinition $field, string $value): string
    {
        if (mb_strlen($value) > self::MAX_TEXT) {
            throw new InvalidFieldValue(sprintf('%s: até %d caracteres.', $field->label, self::MAX_TEXT));
        }

        return $value;
    }

    /** Accepts "1500000.00", "1.500.000,00", "1500000,5", with an optional prefix/suffix. */
    private static function number(FieldDefinition $field, string $value, string $strip): string
    {
        $clean = str_replace([$strip, ' ', "\u{00A0}"], '', $value);

        if (str_contains($clean, ',')) {
            $clean = str_replace(['.', ','], ['', '.'], $clean);
        }

        if (! preg_match('/^\d{1,13}(\.\d+)?$/', $clean)) {
            throw new InvalidFieldValue(sprintf('%s: "%s" não é um número não negativo (ex.: 1500000.00).', $field->label, $value));
        }

        return $clean;
    }

    private static function percent(FieldDefinition $field, string $value): string
    {
        $number = self::number($field, $value, '%');

        if (Decimal::cmp($number, '100') > 0) {
            throw new InvalidFieldValue("{$field->label}: o percentual deve estar entre 0 e 100.");
        }

        return Decimal::round($number, 4);
    }

    private static function hours(FieldDefinition $field, string $value): string
    {
        $number = self::number($field, str_ireplace(['horas', 'hora', 'h'], '', $value), '');

        if (Decimal::isZero($number) || Decimal::cmp($number, '400') > 0) {
            throw new InvalidFieldValue("{$field->label}: informe um número de horas maior que zero.");
        }

        return Decimal::round($number, 2);
    }

    private static function date(FieldDefinition $field, string $value): string
    {
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $value, $m)) {
            $value = "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        $date = Dates::parse($value)
            ?? throw new InvalidFieldValue(sprintf('%s: "%s" não é uma data válida (AAAA-MM-DD).', $field->label, $value));

        return $date->format('Y-m-d');
    }

    private static function cnpj(FieldDefinition $field, string $value): string
    {
        if (! Cnpj::isValid($value)) {
            throw new InvalidFieldValue(sprintf('%s: "%s" não é um CNPJ válido.', $field->label, $value));
        }

        return Cnpj::normalize($value);
    }

    private static function ibge(FieldDefinition $field, string $value): string
    {
        if (! preg_match('/^\d{7}$/', $value)) {
            throw new InvalidFieldValue("{$field->label}: o código IBGE tem 7 dígitos.");
        }

        return $value;
    }

    private static function boolean(FieldDefinition $field, string $value): string
    {
        return match (mb_strtolower($value)) {
            'true', 'sim', '1' => 'true',
            'false', 'não', 'nao', '0' => 'false',
            default => throw new InvalidFieldValue("{$field->label}: use true ou false."),
        };
    }

    private static function choice(FieldDefinition $field, string $value): string
    {
        $candidate = $field->key === 'state' ? strtoupper($value) : mb_strtolower($value);

        if (! in_array($candidate, $field->choices, true)) {
            throw new InvalidFieldValue(sprintf('%s: "%s" não é aceito. Valores possíveis: %s.', $field->label, $value, implode(', ', $field->choices)));
        }

        return $candidate;
    }
}
