<?php

use App\Domain\Enrichment\Data\CompanyRegistration;
use App\Domain\Enrichment\RegimeFromRegistry;
use App\Enums\AlertLevel;
use App\Enums\TaxRegime;

function registration(array $overrides = []): CompanyRegistration
{
    return CompanyRegistration::fromArray(array_replace_recursive([
        'cnpj' => '11222333000181',
        'legal_name' => 'EMPRESA EXEMPLO LTDA',
        'registration_status' => 'ATIVA',
        'registration_status_date' => '2010-03-01',
        'simples' => ['opted' => false, 'since' => null, 'until' => null],
        'mei' => ['opted' => false, 'since' => null, 'until' => null],
        'declared_taxation' => [],
        'consulted_at' => '2026-12-11T10:00:00-03:00',
        'source' => 'Receita Federal via BrasilAPI',
    ], $overrides));
}

function alertCodes(array $alerts): array
{
    return array_map(fn ($a) => $a->code, $alerts);
}

it('fills MEI with the option date and the consultation date', function () {
    $decision = RegimeFromRegistry::decide(registration([
        'simples' => ['opted' => true, 'since' => '2024-07-18'],
        'mei' => ['opted' => true, 'since' => '2024-07-18'],
    ]));

    expect($decision->regime)->toBe(TaxRegime::Mei)
        ->and($decision->basis)->toBe('MEI desde 18/07/2024, segundo a Receita Federal via BrasilAPI (consulta em 11/12/2026)')
        ->and($decision->alerts)->toBe([]);
});

it('fills Simples Nacional when opted and not MEI', function () {
    $decision = RegimeFromRegistry::decide(registration(['simples' => ['opted' => true, 'since' => '2018-01-01']]));

    expect($decision->regime)->toBe(TaxRegime::SimplesNacional)
        ->and($decision->basis)->toStartWith('optante pelo Simples Nacional desde 01/01/2018');
});

it('leaves lucro presumido × real to the user when outside the Simples, with an alert', function () {
    $decision = RegimeFromRegistry::decide(registration());

    expect($decision->regime)->toBeNull()
        ->and($decision->notSimples)->toBeTrue()
        ->and(alertCodes($decision->alerts))->toBe(['regime_choice_required'])
        ->and($decision->alerts[0]->level)->toBe(AlertLevel::Warning)
        ->and($decision->alerts[0]->message)->toContain('não informa se a empresa é do lucro presumido ou do lucro real')
        ->not->toContain('Pista');
});

it('shows the latest ECF taxation as a hint, never as the value', function () {
    $decision = RegimeFromRegistry::decide(registration([
        'declared_taxation' => [['year' => 2022, 'form' => 'LUCRO PRESUMIDO'], ['year' => 2024, 'form' => 'LUCRO REAL']],
    ]));

    expect($decision->regime)->toBeNull()
        ->and($decision->alerts[0]->message)->toContain('ano-calendário 2024, a forma de tributação declarada foi LUCRO REAL');
});

it('mentions a past exclusion from the Simples', function () {
    $decision = RegimeFromRegistry::decide(registration(['simples' => ['opted' => false, 'since' => '2016-01-01', 'until' => '2016-12-31']]));

    expect($decision->alerts[0]->message)->toContain('Ela foi do Simples Nacional até 31/12/2016.');
});

it('does not presume anything when the option is not informed', function () {
    $decision = RegimeFromRegistry::decide(registration([
        'simples' => ['opted' => null], 'mei' => ['opted' => null],
        'declared_taxation' => [['year' => 2024, 'form' => 'LUCRO REAL']],
    ]));

    expect($decision->regime)->toBeNull()
        ->and($decision->notSimples)->toBeFalse()
        ->and(alertCodes($decision->alerts))->toBe(['simples_option_unknown'])
        ->and($decision->alerts[0]->message)->toContain('LUCRO REAL');
});

it('warns about a CNPJ that is not active, whatever the regime', function () {
    $decision = RegimeFromRegistry::decide(registration([
        'registration_status' => 'BAIXADA', 'registration_status_date' => '2013-06-17',
        'mei' => ['opted' => true, 'since' => '2010-08-07'],
    ]));

    expect($decision->regime)->toBe(TaxRegime::Mei)
        ->and(alertCodes($decision->alerts))->toBe(['cnpj_not_active'])
        ->and($decision->alerts[0]->message)->toContain('BAIXADA desde 17/06/2013');
});

it('formats dates as dd/mm/aaaa', function () {
    expect(RegimeFromRegistry::br('2026-12-11'))->toBe('11/12/2026')
        ->and(RegimeFromRegistry::br('2026-12-11T10:00:00-03:00'))->toBe('11/12/2026');
});
