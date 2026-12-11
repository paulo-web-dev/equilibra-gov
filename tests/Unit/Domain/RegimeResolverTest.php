<?php

use App\Domain\Enrichment\Data\CompanyRegistration;
use App\Domain\Enrichment\Data\RegimeCandidate;
use App\Domain\Enrichment\RegimeFromRegistry;
use App\Domain\Enrichment\RegimeResolver;
use App\Enums\Confidence;
use App\Enums\FieldSource;
use App\Enums\TaxRegime;

function company(array $overrides = []): CompanyRegistration
{
    $data = array_replace_recursive([
        'cnpj' => '11222333000181', 'legal_name' => 'EMPRESA EXEMPLO LTDA',
        'registration_status' => 'ATIVA', 'registration_status_date' => '2010-03-01',
        'simples' => ['opted' => false, 'since' => null, 'until' => null],
        'mei' => ['opted' => false, 'since' => null, 'until' => null],
        'declared_taxation' => [['year' => 2024, 'form' => 'LUCRO REAL']],
        'consulted_at' => '2026-12-11T10:00:00-03:00', 'source' => 'Receita Federal via BrasilAPI',
    ], $overrides);

    // A list is replaced, not merged (array_replace_recursive would keep the default entries).
    if (array_key_exists('declared_taxation', $overrides)) {
        $data['declared_taxation'] = $overrides['declared_taxation'];
    }

    return CompanyRegistration::fromArray($data);
}

function candidate(TaxRegime $regime, FieldSource $source, Confidence $confidence = Confidence::Medium): RegimeCandidate
{
    return new RegimeCandidate($regime, $source, 'teste', $confidence);
}

/** @return array{0: ?RegimeCandidate, 1: list<mixed>} */
function resolveWith(?CompanyRegistration $company, ?RegimeCandidate $bdi, ?RegimeCandidate $ai): array
{
    return RegimeResolver::resolve($company === null ? null : RegimeFromRegistry::decide($company), $company, $bdi, $ai);
}

it('Receita (Simples/MEI) beats BDI, ECF and AI', function () {
    [$chosen] = resolveWith(
        company(['mei' => ['opted' => true, 'since' => '2024-07-18']]),
        candidate(TaxRegime::RealProfit, FieldSource::Bdi),
        candidate(TaxRegime::PresumedProfit, FieldSource::Ai),
    );

    expect($chosen->regime)->toBe(TaxRegime::Mei)
        ->and($chosen->source)->toBe(FieldSource::Registry)
        ->and($chosen->confidence)->toBe(Confidence::High);
});

it('BDI beats ECF and AI, and flags a BDI × ECF divergence', function () {
    [$chosen, $alerts] = resolveWith(
        company(['declared_taxation' => [['year' => 2024, 'form' => 'LUCRO PRESUMIDO']]]),
        candidate(TaxRegime::RealProfit, FieldSource::Bdi),
        candidate(TaxRegime::PresumedProfit, FieldSource::Ai),
    );

    expect($chosen->source)->toBe(FieldSource::Bdi)
        ->and($chosen->regime)->toBe(TaxRegime::RealProfit)
        ->and(array_map(fn ($a) => $a->code, $alerts))->toBe(['bdi_ecf_diverge'])
        ->and($alerts[0]->message)->toContain('O BDI do contrato sugere Lucro real, mas a ECF entregue à Receita indica Lucro presumido');
});

it('no alert when BDI and ECF agree', function () {
    [, $alerts] = resolveWith(company(), candidate(TaxRegime::RealProfit, FieldSource::Bdi), null);

    expect($alerts)->toBe([]);
});

it('ECF beats AI, with low confidence and the year in the detail', function () {
    [$chosen] = resolveWith(company(), null, candidate(TaxRegime::PresumedProfit, FieldSource::Ai, Confidence::High));

    expect($chosen->source)->toBe(FieldSource::RegistryEcf)
        ->and($chosen->regime)->toBe(TaxRegime::RealProfit)
        ->and($chosen->confidence)->toBe(Confidence::Low)
        ->and($chosen->detail)->toContain('ECF do ano-calendário 2024: LUCRO REAL');
});

it('uses the latest ECF year, and ignores forms that are not a regime', function () {
    expect(RegimeResolver::fromEcf(company(['declared_taxation' => [['year' => 2022, 'form' => 'LUCRO REAL'], ['year' => 2024, 'form' => 'LUCRO PRESUMIDO']]]))->regime)
        ->toBe(TaxRegime::PresumedProfit)
        ->and(RegimeResolver::fromEcf(company(['declared_taxation' => [['year' => 2024, 'form' => 'IMUNE DO IRPJ']]])))->toBeNull()
        ->and(RegimeResolver::fromEcf(company(['declared_taxation' => []])))->toBeNull();
});

it('AI only when nothing else indicates the regime', function () {
    [$chosen] = resolveWith(null, null, candidate(TaxRegime::PresumedProfit, FieldSource::Ai));

    expect($chosen->source)->toBe(FieldSource::Ai);
});

it('never lets a lower source propose Simples/MEI when the Receita says otherwise', function () {
    [$chosen] = resolveWith(
        company(['declared_taxation' => []]),
        null,
        candidate(TaxRegime::SimplesNacional, FieldSource::Ai),
    );

    expect($chosen)->toBeNull();
});

it('follows the Simples read by the AI when the Receita could not tell', function () {
    [$chosen] = resolveWith(
        company(['simples' => ['opted' => null], 'mei' => ['opted' => null], 'declared_taxation' => []]),
        null,
        candidate(TaxRegime::SimplesNacional, FieldSource::Ai),
    );

    expect($chosen->regime)->toBe(TaxRegime::SimplesNacional);
});
