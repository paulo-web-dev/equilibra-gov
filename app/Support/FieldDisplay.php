<?php

namespace App\Support;

use App\Domain\Extraction\Data\FieldDefinition;
use App\Domain\Extraction\Data\FieldType;
use App\Domain\Support\Format;
use App\Enums\BrazilianState;
use App\Enums\ContractCategory;
use App\Enums\TaxRegime;

/** How a reviewed field reads on screen (Brazilian notation, labels for choices). */
final class FieldDisplay
{
    /** Field key → enum whose label names a choice. */
    private const CHOICE_ENUMS = [
        'category' => ContractCategory::class,
        'contractor_tax_regime' => TaxRegime::class,
        'state' => BrazilianState::class,
    ];

    public static function value(FieldDefinition $definition, ?string $value): string
    {
        if ($value === null) {
            return '—';
        }

        return match ($definition->type) {
            FieldType::Money => ReportFormat::money($value),
            FieldType::Percent => ReportFormat::percent($value, 2),
            FieldType::Date => ReportFormat::date($value),
            FieldType::Hours => ReportFormat::hours($value).'h',
            FieldType::Cnpj => Cnpj::format($value),
            FieldType::Boolean => $value === 'true' ? 'Sim' : 'Não',
            FieldType::Choice => self::choiceLabel($definition, $value),
            default => $value,
        };
    }

    public static function choiceLabel(FieldDefinition $definition, string $value): string
    {
        $enum = self::CHOICE_ENUMS[$definition->key] ?? null;

        if ($enum === null) {
            return $value;
        }

        $case = $enum::tryFrom($value);

        return $case === null ? $value : ($definition->key === 'state' ? $case->value : $case->label());
    }

    /** Value to prefill the edit input with (Brazilian notation for numbers; the normalizer reads it back). */
    public static function input(FieldDefinition $definition, ?string $value): string
    {
        if ($value === null) {
            return '';
        }

        return match ($definition->type) {
            FieldType::Money => trim(str_replace('R$', '', Format::money($value))),
            FieldType::Percent, FieldType::Hours => str_contains($value, '.') ? rtrim(rtrim(str_replace('.', ',', $value), '0'), ',') : $value,
            default => $value,
        };
    }
}
