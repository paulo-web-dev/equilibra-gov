<?php

namespace App\Services;

use App\Domain\Rebalancing\Data\MunicipalIssRule;
use App\Domain\Rebalancing\Data\RebalancingInput;
use App\Domain\Rebalancing\Data\RebalancingResult;
use App\Domain\Rebalancing\Data\TaxRates;
use App\Domain\Rebalancing\Exceptions\InvalidSimulationInput;
use App\Domain\Rebalancing\Exceptions\MissingTaxParameters;
use App\Domain\Rebalancing\RebalancingCalculator;
use App\Domain\Workweek\Data\WorkweekInput;
use App\Domain\Workweek\Data\WorkweekResult;
use App\Domain\Workweek\WorkweekSimulator;
use App\Enums\TaxScenario;
use App\Models\MunicipalParameter;
use App\Models\TaxParameter;

/**
 * Application boundary of the calculation engine: loads the parameters in
 * force (parametros_tributarios, parametros_municipais) and hands plain DTOs
 * to the pure domain.
 */
final class ImpactSimulator
{
    public function __construct(
        private readonly RebalancingCalculator $calculator,
        private readonly WorkweekSimulator $workweek,
        private readonly bool $defaultIssIncludesIbsCbs = true,
    ) {}

    /**
     * Tax rebalancing, combined with the 6x1 impact when labor data is given.
     *
     * @throws MissingTaxParameters
     */
    public function simulate(RebalancingInput $input, ?WorkweekInput $labor = null): RebalancingResult
    {
        $rates = $this->ratesFor($input->referenceYear, $input->scenario);
        $workweek = $labor === null ? null : $this->workweek->simulate($labor);

        return $this->calculator->calculate($input, $rates, $workweek);
    }

    public function simulateWorkweek(WorkweekInput $labor): WorkweekResult
    {
        return $this->workweek->simulate($labor);
    }

    /**
     * Parameters in force on 1 January of the year.
     *
     * @throws MissingTaxParameters
     */
    public function ratesFor(int $year, TaxScenario $scenario): TaxRates
    {
        $parameter = TaxParameter::findEffective(sprintf('%d-01-01', $year), $scenario)
            ?? throw MissingTaxParameters::for($year, $scenario);

        return $parameter->toTaxRates();
    }

    /**
     * ISS base rule of the municipality (IBGE code); unknown or missing
     * municipality → configured default, never confirmed.
     */
    public function issRuleFor(?string $ibgeCityCode): MunicipalIssRule
    {
        if ($ibgeCityCode !== null && ! MunicipalParameter::isValidIbgeCode($ibgeCityCode)) {
            throw new InvalidSimulationInput('O código IBGE do município deve ter 7 dígitos.');
        }

        $municipality = $ibgeCityCode === null
            ? null
            : MunicipalParameter::query()->where('ibge_city_code', $ibgeCityCode)->first();

        return $municipality?->toIssRule() ?? new MunicipalIssRule(
            includesIbsCbs: $this->defaultIssIncludesIbsCbs,
            confirmed: false,
            source: sprintf(
                'padrão do Acórdão 3.290/2026%s',
                $ibgeCityCode === null ? '' : ", município {$ibgeCityCode} sem regra cadastrada",
            ),
        );
    }
}
