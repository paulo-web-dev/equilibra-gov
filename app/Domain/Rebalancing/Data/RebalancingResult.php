<?php

namespace App\Domain\Rebalancing\Data;

use App\Domain\Workweek\Data\WorkweekResult;
use App\Enums\AlertLevel;
use App\Enums\NormativeStatus;
use App\Enums\PisCofinsRegime;
use App\Enums\RebalancingDirection;
use App\Enums\TaxScenario;

/**
 * Outcome of one rebalancing simulation (one contract × scenario × year).
 *
 * Money: decimal strings with 2 places. Rates and variations: percentage
 * points with 4 places. When $calculable is false every number is null and
 * the blocking alerts say what is missing — the engine never falls back to a
 * plain rate swap.
 */
final readonly class RebalancingResult
{
    /**
     * @param  list<RebalancingAlert>  $alerts
     * @param  list<string>  $assumptions
     * @param  list<string>  $memory
     */
    public function __construct(
        public bool $calculable,
        /** False when arts. 373–377 do not govern the contract (numbers kept as reference). */
        public bool $applicable,
        public int $referenceYear,
        public TaxScenario $scenario,
        public int $taxParameterId,
        public NormativeStatus $normativeStatus,
        public string $taxParameterDescription,
        public string $contractValue,
        public string $neutralMargin,
        /** Premises used: K, ICMS in materials (%), ISS base rule. */
        public ?string $markup = null,
        public ?string $materialsIcmsRate = null,
        public bool $issIncludesIbsCbs = true,
        public ?PisCofinsRegime $pisCofinsRegime = null,
        public ?string $effectiveGovernmentRate = null,
        public ?string $burdenBefore = null,
        public ?string $burdenBeforeRate = null,
        public ?string $burdenAfter = null,
        public ?string $burdenAfterRate = null,
        /** Contract value rebalanced for the tax change only. */
        public ?string $taxAdjustedValue = null,
        public ?string $taxVariationAmount = null,
        public ?string $taxVariationPercent = null,
        /** Labor (6x1) part of the combined result; null without labor. */
        public ?string $laborVariationAmount = null,
        public ?string $laborVariationPercent = null,
        /** Labor increase as % of the price in the current (2026) regime: labor share × hours. */
        public ?string $laborCurrentRegimePercent = null,
        /** Combined (tax + labor) value; equals $taxAdjustedValue without labor. */
        public ?string $newValue = null,
        public ?string $variationAmount = null,
        public ?string $variationPercent = null,
        /** Materials share (%) at which the tax variation is zero, when within 0–100. */
        public ?string $materialsBreakEven = null,
        /** From the tax variation only: labor goes through repactuação, not arts. 375/376. */
        public ?RebalancingDirection $direction = null,
        public ?WorkweekResult $workweek = null,
        public array $alerts = [],
        public array $assumptions = [],
        public array $memory = [],
        /**
         * Price composition before and after (money, 2 places), the cost sheet of
         * the contractor's request: direct costs, indirect costs and profit
         * ((K − 1) × C), ISS, PIS/Cofins, IBS/CBS debit, credits and the price.
         *
         * @var array<string, array<string, string>>
         */
        public array $costSheet = [],
    ) {}

    public function hasAlert(string $code): bool
    {
        foreach ($this->alerts as $alert) {
            if ($alert->code === $code) {
                return true;
            }
        }

        return false;
    }

    /** @return list<RebalancingAlert> */
    public function blockingAlerts(): array
    {
        return array_values(array_filter($this->alerts, fn (RebalancingAlert $a) => $a->level === AlertLevel::Blocking));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'calculable' => $this->calculable,
            'applicable' => $this->applicable,
            'reference_year' => $this->referenceYear,
            'scenario' => $this->scenario->value,
            'scenario_label' => $this->scenario->label(),
            'tax_parameter' => [
                'id' => $this->taxParameterId,
                'description' => $this->taxParameterDescription,
                'normative_status' => $this->normativeStatus->value,
                'normative_status_label' => $this->normativeStatus->label(),
                'effective_government_rate' => $this->effectiveGovernmentRate,
            ],
            'contract_value' => $this->contractValue,
            'premises' => [
                'markup' => $this->markup,
                'materials_icms_rate' => $this->materialsIcmsRate,
                'iss_includes_ibs_cbs' => $this->issIncludesIbsCbs,
            ],
            'pis_cofins_regime' => $this->pisCofinsRegime?->value,
            'burden_before' => ['amount' => $this->burdenBefore, 'rate' => $this->burdenBeforeRate],
            'burden_after' => ['amount' => $this->burdenAfter, 'rate' => $this->burdenAfterRate],
            'tax_variation' => [
                'new_value' => $this->taxAdjustedValue,
                'amount' => $this->taxVariationAmount,
                'percent' => $this->taxVariationPercent,
            ],
            'labor_variation' => [
                'amount' => $this->laborVariationAmount,
                'percent' => $this->laborVariationPercent,
                'current_regime_percent' => $this->laborCurrentRegimePercent,
            ],
            'combined' => [
                'new_value' => $this->newValue,
                'amount' => $this->variationAmount,
                'percent' => $this->variationPercent,
            ],
            'materials_break_even' => $this->materialsBreakEven,
            'cost_sheet' => $this->costSheet,
            'neutral_margin' => $this->neutralMargin,
            'direction' => $this->direction === null ? null : [
                'value' => $this->direction->value,
                'label' => $this->direction->label(),
                'legal_basis' => $this->direction->legalBasis(),
            ],
            'workweek' => $this->workweek?->toArray(),
            'alerts' => array_map(fn (RebalancingAlert $a) => $a->toArray(), $this->alerts),
            'assumptions' => $this->assumptions,
            'memory' => $this->memory,
        ];
    }
}
