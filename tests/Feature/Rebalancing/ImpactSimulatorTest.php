<?php

use App\Domain\Rebalancing\Data\RebalancingInput;
use App\Domain\Rebalancing\Exceptions\MissingTaxParameters;
use App\Domain\Workweek\Data\WorkweekInput;
use App\Enums\TaxRegime;
use App\Enums\TaxScenario;
use App\Models\MunicipalParameter;
use App\Models\TaxParameter;
use App\Services\ImpactSimulator;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(fn () => $this->seed(TaxParameterSeeder::class));

function simulatorInput(array $overrides = []): RebalancingInput
{
    return new RebalancingInput(...array_merge([
        'contractValue' => '1000000.00',
        'taxRegime' => TaxRegime::PresumedProfit,
        'materialsShare' => '10',
        'issRate' => '5',
        'referenceYear' => 2027,
        'scenario' => TaxScenario::Primary,
        'proposalDate' => '2024-06-10',
    ], $overrides));
}

it('uses the parameters stored for the year and scenario', function (TaxScenario $scenario, string $expected) {
    $r = app(ImpactSimulator::class)->simulate(simulatorInput(['scenario' => $scenario]));

    expect($r->taxParameterId)->toBe(TaxParameter::findEffective('2027-01-01', $scenario)->id)
        ->and($r->scenario)->toBe($scenario)
        ->and($r->taxVariationPercent)->toBe($expected);
})->with([
    [TaxScenario::Primary, '1.7562'],
    [TaxScenario::Alternative, '1.7312'],
]);

it('follows a change in the table, not a hardcoded rate', function () {
    TaxParameter::findEffective('2027-01-01', TaxScenario::Alternative)->update(['cbs_rate' => '11.2000']);

    $r = app(ImpactSimulator::class)->simulate(simulatorInput(['scenario' => TaxScenario::Alternative]));

    expect($r->taxVariationPercent)->toBe('1.6838');
});

it('says which parameters are missing instead of guessing', function () {
    app(ImpactSimulator::class)->simulate(simulatorInput(['referenceYear' => 2028]));
})->throws(MissingTaxParameters::class, 'Não há parâmetros tributários de 2028 no cenário principal');

it('cites the TCU judgment in the memory of the alternative scenario', function () {
    $r = app(ImpactSimulator::class)->simulate(simulatorInput(['scenario' => TaxScenario::Alternative]));

    expect(implode("\n", $r->memory))->toContain('Acórdão 3.290/2026-TCU-Plenário');
});

it('uses the configured Acórdão premises (K 1,15; ICMS 18%)', function () {
    $r = app(ImpactSimulator::class)->simulate(simulatorInput());

    expect($r->markup)->toBe('1.1500')
        ->and($r->materialsIcmsRate)->toBe('18.0000');
});

it('combines the workweek simulation using the configured EC 141/2026 stages', function () {
    $r = app(ImpactSimulator::class)->simulate(
        simulatorInput(['taxRegime' => TaxRegime::RealProfit]),
        new WorkweekInput(laborCost: '750000.00', cctWeeklyHours: '44', cctMonthlyDivisor: '220', referenceDate: '2027-01-01'),
    );

    expect($r->workweek->newWeeklyHours)->toBe('42.00')
        ->and($r->variationPercent)->toBe('-0.0754');
});

describe('ISS base rule per municipality', function () {
    it('defaults to ISS with IBS/CBS in the base, unconfirmed, when the municipality is unknown', function () {
        $rule = app(ImpactSimulator::class)->issRuleFor('3550308');

        expect($rule->includesIbsCbs)->toBeTrue()
            ->and($rule->confirmed)->toBeFalse()
            ->and($rule->source)->toContain('padrão');
    });

    it('uses the registered rule of the municipality', function () {
        MunicipalParameter::create([
            'ibge_city_code' => '3550308',
            'city' => 'São Paulo',
            'state' => 'SP',
            'iss_includes_ibs_cbs' => false,
            'iss_rule_confirmed' => true,
            'legal_source' => 'Parecer da Secretaria Municipal da Fazenda (exemplo)',
        ]);

        $rule = app(ImpactSimulator::class)->issRuleFor('3550308');

        expect($rule->includesIbsCbs)->toBeFalse()
            ->and($rule->confirmed)->toBeTrue()
            ->and($rule->source)->toContain('São Paulo/SP');
    });

    it('defaults when no municipality is given', function () {
        expect(app(ImpactSimulator::class)->issRuleFor(null)->includesIbsCbs)->toBeTrue();
    });

    it('is global reference data with one row per IBGE code', function () {
        MunicipalParameter::create(['ibge_city_code' => '3550308', 'city' => 'São Paulo', 'state' => 'SP']);
        MunicipalParameter::create(['ibge_city_code' => '3550308', 'city' => 'São Paulo', 'state' => 'SP']);
    })->throws(UniqueConstraintViolationException::class);
});
