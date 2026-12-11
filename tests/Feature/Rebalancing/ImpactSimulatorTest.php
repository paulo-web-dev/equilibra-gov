<?php

use App\Domain\Rebalancing\Data\RebalancingInput;
use App\Domain\Rebalancing\Exceptions\MissingTaxParameters;
use App\Domain\Workweek\Data\WorkweekInput;
use App\Enums\TaxRegime;
use App\Enums\TaxScenario;
use App\Models\TaxParameter;
use App\Services\ImpactSimulator;
use Database\Seeders\TaxParameterSeeder;

beforeEach(fn () => $this->seed(TaxParameterSeeder::class));

function simulatorInput(array $overrides = []): RebalancingInput
{
    return new RebalancingInput(...array_merge([
        'contractValue' => '1000000.00',
        'taxRegime' => TaxRegime::PresumedProfit,
        'materialsShare' => '10',
        'issRate' => '0',
        'referenceYear' => 2027,
        'scenario' => TaxScenario::Alternative,
        'proposalDate' => '2024-06-10',
    ], $overrides));
}

it('uses the parameters stored for the year and scenario', function (TaxScenario $scenario, string $expected) {
    $r = app(ImpactSimulator::class)->simulate(simulatorInput(['scenario' => $scenario]));

    $parameter = TaxParameter::findEffective('2027-01-01', $scenario);

    expect($r->taxParameterId)->toBe($parameter->id)
        ->and($r->scenario)->toBe($scenario)
        ->and($r->taxVariationPercent)->toBe($expected);
})->with([
    [TaxScenario::Primary, '1.4400'],
    [TaxScenario::Alternative, '1.3906'],
]);

it('follows a change in the table, not a hardcoded rate', function () {
    TaxParameter::findEffective('2027-01-01', TaxScenario::Alternative)->update(['government_purchase_reducer' => '0.0000']);

    $r = app(ImpactSimulator::class)->simulate(simulatorInput());

    expect($r->effectiveGovernmentRate)->toBe('11.4000');
});

it('says which parameters are missing instead of guessing', function () {
    app(ImpactSimulator::class)->simulate(simulatorInput(['referenceYear' => 2028]));
})->throws(MissingTaxParameters::class, 'Não há parâmetros tributários de 2028 no cenário alternativo');

it('flags the pending-enactment status of the Senado parameters', function () {
    $r = app(ImpactSimulator::class)->simulate(simulatorInput(['scenario' => TaxScenario::Primary]));

    expect(collect($r->alerts)->firstWhere('code', 'provisional_parameter')->message)
        ->toContain('Pendente de promulgação');
});

it('cites the TCU judgment in the memory of the alternative scenario', function () {
    $r = app(ImpactSimulator::class)->simulate(simulatorInput());

    expect(implode("\n", $r->memory))->toContain('Acórdão 3.290/2026-TCU-Plenário');
});

it('combines the workweek simulation using the configured EC 141/2026 stages', function () {
    $r = app(ImpactSimulator::class)->simulate(
        simulatorInput(['taxRegime' => TaxRegime::RealProfit]),
        new WorkweekInput(laborCost: '700000.00', cctWeeklyHours: '44', cctMonthlyDivisor: '220', referenceDate: '2027-01-01'),
    );

    expect($r->workweek->newWeeklyHours)->toBe('42.00')
        ->and($r->variationPercent)->toBe('-0.0364');
});
