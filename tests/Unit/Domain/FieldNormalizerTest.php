<?php

use App\Domain\Extraction\Exceptions\InvalidFieldValue;
use App\Domain\Extraction\FieldCatalog;
use App\Domain\Extraction\FieldNormalizer;

function normalizeField(string $key, string $raw): string
{
    return FieldNormalizer::normalize(FieldCatalog::get($key), $raw);
}

it('normalizes Brazilian notation to the canonical form of each type', function (string $key, string $raw, string $expected) {
    expect(normalizeField($key, $raw))->toBe($expected);
})->with([
    'money with mask' => ['total_value', 'R$ 1.500.000,00', '1500000.00'],
    'money canonical' => ['total_value', '1500000.00', '1500000.00'],
    'money one decimal' => ['total_value', '1500000,5', '1500000.50'],
    'money rounds half up' => ['monthly_value', '83333.335', '83333.34'],
    'percent with sign' => ['iss_rate', '5,00%', '5.0000'],
    'percent canonical' => ['materials_share', '12.3456', '12.3456'],
    'date BR' => ['starts_on', '01/07/2024', '2024-07-01'],
    'date ISO' => ['ends_on', '2027-06-30', '2027-06-30'],
    'CNPJ masked' => ['contractor_cnpj', '11.222.333/0001-81', '11222333000181'],
    'hours with unit' => ['cct_weekly_hours', '44 horas', '44.00'],
    'divisor' => ['cct_monthly_divisor', '220', '220.00'],
    'IBGE' => ['ibge_city_code', '3509502', '3509502'],
    'boolean pt' => ['tax_risk_assigned_to_contractor', 'Sim', 'true'],
    'boolean false' => ['tax_risk_assigned_to_contractor', 'false', 'false'],
    'enum case-insensitive' => ['contractor_tax_regime', 'Lucro_Real', 'lucro_real'],
    'UF uppercased' => ['state', 'sp', 'SP'],
    'text trimmed' => ['number', '  015/2024 ', '015/2024'],
]);

it('rejects values that do not fit the field, in Portuguese', function (string $key, string $raw, string $message) {
    expect(fn () => normalizeField($key, $raw))->toThrow(InvalidFieldValue::class, $message);
})->with([
    ['total_value', 'um milhão', 'não é um número'],
    ['total_value', '-10.00', 'não é um número'],
    ['iss_rate', '150', 'entre 0 e 100'],
    ['starts_on', '31/02/2026', 'não é uma data válida'],
    ['contractor_cnpj', '11.222.333/0001-82', 'não é um CNPJ válido'],
    ['ibge_city_code', '35095', '7 dígitos'],
    ['cct_weekly_hours', '0', 'maior que zero'],
    ['tax_risk_assigned_to_contractor', 'talvez', 'true ou false'],
    ['contractor_tax_regime', 'lucro_arbitrado', 'Valores possíveis'],
    ['category', 'servico_terceirizado', 'Valores possíveis'],
    ['object', '   ', 'valor vazio'],
]);

it('covers every catalog field with a known type', function () {
    expect(FieldCatalog::keys())->toHaveCount(25)
        ->each->toBeString();
});
