<?php

namespace App\Services\Contracts;

use App\Domain\Balance\BalanceEstimator;
use App\Domain\Balance\Data\BalanceEstimate;
use App\Domain\Balance\Data\BalanceInput;
use App\Domain\Rebalancing\Data\MunicipalIssRule;
use App\Domain\Rebalancing\Data\RebalancingInput;
use App\Domain\Rebalancing\Data\RebalancingResult;
use App\Domain\Rebalancing\Exceptions\InvalidSimulationInput;
use App\Domain\Rebalancing\Exceptions\MissingTaxParameters;
use App\Domain\Workweek\Data\WorkweekInput;
use App\Domain\Workweek\EmployeeRequirement;
use App\Domain\Workweek\Exceptions\InvalidWorkweekInput;
use App\Enums\BalanceMethod;
use App\Enums\ContractStatus;
use App\Enums\TaxRegime;
use App\Enums\TaxScenario;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\TaxParameter;
use App\Models\User;
use App\Services\ImpactSimulator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Runs the engine for a reviewed contract — tax rebalancing for every scenario
 * and year with parameters, combined with the 6x1 simulation when the
 * contract has labor — and stores one Analysis per scenario × year.
 *
 * The base is the balance executed from the start of the CBS (01/01/2027):
 * informed, or estimated by BalanceEstimator (monthly value × months, or the
 * total value pro rata by days). A contract that ends before the CBS keeps the
 * percentages on the total value as reference only (balance R$ 0,00).
 *
 * Missing inputs are never filled with assumptions: the row is stored as not
 * calculable (or without the 6x1 part) with the list of what is missing.
 */
final class ContractAnalyzer
{
    public function __construct(
        private readonly ImpactSimulator $simulator,
        private readonly int $firstYear,
        private readonly int $lastYear,
        private readonly BalanceEstimator $balances,
    ) {}

    /** Balance executed from the start of the CBS (the rebalancing base). */
    public function balance(Contract $contract): BalanceEstimate
    {
        return $this->balances->estimate(self::balanceInput($contract));
    }

    public static function balanceInput(Contract $contract): BalanceInput
    {
        return new BalanceInput(
            totalValue: (string) ($contract->total_value ?? '0'),
            monthlyValue: $contract->monthly_value,
            informedBalance: $contract->balance_value,
            informedBalanceDate: $contract->balance_reference_date?->toDateString(),
            startsOn: ($contract->starts_on ?? $contract->ends_on)?->toDateString() ?? '2027-01-01',
            endsOn: $contract->ends_on?->toDateString(),
        );
    }

    /**
     * @return Collection<int, Analysis>
     */
    public function run(Contract $contract, ?User $user = null): Collection
    {
        if ($contract->status !== ContractStatus::Reviewed) {
            throw new BusinessRuleViolation('A análise só roda em contratos conferidos.');
        }

        $contract->loadMissing('supplier');
        $runUuid = (string) Str::uuid();
        $analyses = collect();
        $balance = $this->balance($contract);

        foreach (TaxScenario::cases() as $scenario) {
            $years = $this->yearsWithParameters($scenario);

            if ($years === []) {
                $analyses->push($this->store($contract, $runUuid, $user, $scenario, $this->firstYear, $this->baseInputs($contract, $balance), [
                    MissingTaxParameters::for($this->firstYear, $scenario)->getMessage(),
                ]));

                continue;
            }

            foreach ($years as $year) {
                $analyses->push($this->analyze($contract, $runUuid, $user, $scenario, $year, $balance));
            }
        }

        return $analyses;
    }

    /** @return array<string, mixed> */
    private function baseInputs(Contract $contract, BalanceEstimate $balance): array
    {
        $ended = $balance->method === BalanceMethod::EndedBeforeReform;

        return [
            // Ended before the CBS: percentages on the total value, as reference only.
            'base_value' => $ended ? (string) $contract->total_value : $balance->amount,
            'base_value_source' => $ended ? 'valor global (só referência: contrato encerrado antes da CBS)' : $balance->description,
            'balance' => $balance->toArray(),
        ];
    }

    private function analyze(Contract $contract, string $runUuid, ?User $user, TaxScenario $scenario, int $year, BalanceEstimate $balance): Analysis
    {
        $baseInputs = $this->baseInputs($contract, $balance);
        $base = $baseInputs['base_value'];
        $missing = [];

        if ($contract->materials_share === null) {
            $missing[] = 'Percentual dos custos diretos em materiais/insumos (materials_share).';
        }

        if ($contract->iss_rate === null) {
            $missing[] = 'Alíquota do ISS (iss_rate).';
        }

        $issRule = $this->simulator->issRuleFor($contract->ibge_city_code);

        $inputs = [
            ...$baseInputs,
            'tax_regime' => $contract->supplier?->tax_regime?->value,
            'materials_share' => $contract->materials_share,
            'iss_rate' => $contract->iss_rate,
            'proposal_date' => $contract->proposal_date?->toDateString(),
            'ibge_city_code' => $contract->ibge_city_code,
            'iss_includes_ibs_cbs' => $issRule->includesIbsCbs,
            'iss_rule_source' => $issRule->source,
            'tax_risk_assigned_to_contractor' => $contract->tax_risk_assigned_to_contractor,
            'labor_share' => $contract->labor_share,
            'cct_weekly_hours' => $contract->cct_weekly_hours,
            'has_employee' => $contract->has_employee,
            'cct_monthly_divisor' => $contract->cct_monthly_divisor,
            'real_profit_cumulative_revenue' => $this->cumulativeRevenue($contract),
        ];

        if ($missing !== []) {
            return $this->store($contract, $runUuid, $user, $scenario, $year, $inputs, $missing);
        }

        $labor = $this->labor($contract, $base, $year, $missing, $inputs);

        try {
            $result = $this->simulator->simulate($this->rebalancingInput($contract, $base, $scenario, $year, $issRule), $labor);
        } catch (InvalidSimulationInput|InvalidWorkweekInput|MissingTaxParameters $e) {
            return $this->store($contract, $runUuid, $user, $scenario, $year, $inputs, [...$missing, $e->getMessage()]);
        }

        return Analysis::create([
            'contract_id' => $contract->id,
            'run_uuid' => $runUuid,
            'scenario' => $scenario,
            'reference_year' => $year,
            'tax_parameter_id' => $result->taxParameterId,
            'normative_status' => $result->normativeStatus,
            'calculable' => $result->calculable,
            'applicable' => $result->applicable,
            'direction' => $result->direction,
            'base_value' => $base,
            'tax_variation_percent' => $result->taxVariationPercent,
            'tax_variation_amount' => $result->taxVariationAmount,
            'labor_variation_amount' => $result->laborVariationAmount,
            'variation_percent' => $result->variationPercent,
            'variation_amount' => $result->variationAmount,
            'inputs' => $inputs,
            'missing' => $missing,
            'result' => $result->toArray(),
            'created_by' => $user?->id,
        ]);
    }

    /**
     * The engine input of a contract (tax part only), as the analysis builds it.
     *
     * @param  array{materials_share?: string, real_profit_cumulative_revenue?: bool}  $overrides  what-if values (sensitivity)
     */
    private function rebalancingInput(Contract $contract, string $base, TaxScenario $scenario, int $year, MunicipalIssRule $issRule, array $overrides = []): RebalancingInput
    {
        return new RebalancingInput(
            contractValue: $base,
            taxRegime: $contract->supplier?->tax_regime,
            materialsShare: $overrides['materials_share'] ?? $contract->materials_share,
            issRate: $contract->iss_rate,
            referenceYear: $year,
            scenario: $scenario,
            proposalDate: $contract->proposal_date?->toDateString(),
            optsRegularIbsCbs: (bool) $contract->supplier?->opts_regular_ibs_cbs,
            taxRiskAssignedToContractor: (bool) $contract->tax_risk_assigned_to_contractor,
            issIncludesIbsCbs: $issRule->includesIbsCbs,
            issBaseRuleConfirmed: $issRule->confirmed,
            issBaseRuleSource: $issRule->source,
            realProfitCumulativeRevenue: $overrides['real_profit_cumulative_revenue'] ?? $this->cumulativeRevenue($contract),
        );
    }

    /**
     * What changed since the latest analysis among the data the client edits
     * after the review (regime of the contractor, PIS/Cofins regime of the
     * revenue, employee in the execution): the analysis is outdated and the
     * screen offers "Refazer análise". Empty = up to date, or never analyzed.
     *
     * @return list<array{field: string, label: string, from: string, to: string}>
     */
    public function staleness(Contract $contract): array
    {
        if ($contract->isDraft()) {
            return [];
        }

        $inputs = $contract->analyses()->latest('id')->value('inputs');

        if ($inputs === null) {
            return [];
        }

        $inputs = is_array($inputs) ? $inputs : (json_decode($inputs, true) ?: []);
        $contract->loadMissing('supplier');
        $regime = fn (?string $value) => $value === null ? 'não informado' : (TaxRegime::tryFrom($value)?->label() ?? $value);
        $cumulative = fn (bool $value) => $value ? 'cumulativo (art. 10 da Lei 10.833/2003)' : 'regime do lucro real (não cumulativo)';
        $employee = fn (?bool $value) => match ($value) {
            true => 'sim', false => 'não', default => 'não informado'
        };

        $changes = [];
        $now = $contract->supplier?->tax_regime?->value;
        if (($inputs['tax_regime'] ?? null) !== $now) {
            $changes[] = ['field' => 'tax_regime', 'label' => 'Regime tributário da contratada', 'from' => $regime($inputs['tax_regime'] ?? null), 'to' => $regime($now)];
        }

        // Analyses older than the field had no cumulative revenue (false).
        $was = (bool) ($inputs['real_profit_cumulative_revenue'] ?? false);
        if ($was !== $this->cumulativeRevenue($contract)) {
            $changes[] = ['field' => 'real_profit_cumulative_revenue', 'label' => 'PIS/Cofins das receitas do contrato', 'from' => $cumulative($was), 'to' => $cumulative(! $was)];
        }

        if (array_key_exists('has_employee', $inputs) && $inputs['has_employee'] !== $contract->has_employee) {
            $changes[] = ['field' => 'has_employee', 'label' => 'Empregado na execução', 'from' => $employee($inputs['has_employee']), 'to' => $employee($contract->has_employee)];
        }

        return $changes;
    }

    /** Lucro real with the contract's revenue in the cumulative PIS/Cofins regime (art. 10 da Lei 10.833/2003). */
    private function cumulativeRevenue(Contract $contract): bool
    {
        return $contract->supplier?->tax_regime === TaxRegime::RealProfit && $contract->real_profit_cumulative_revenue === true;
    }

    /**
     * What-if of the tax part on the same base, scenario and year — used by
     * the company's reply to a reduction (e.g. without materials credits, or
     * with the revenue in the cumulative regime). Null when the engine cannot
     * calculate it. Never stored.
     *
     * @param  array{materials_share?: string, real_profit_cumulative_revenue?: bool}  $overrides
     */
    public function variant(Contract $contract, TaxScenario $scenario, int $year, array $overrides): ?RebalancingResult
    {
        $contract->loadMissing('supplier');

        if (($contract->materials_share === null && ! isset($overrides['materials_share'])) || $contract->iss_rate === null) {
            return null;
        }

        if (($overrides['real_profit_cumulative_revenue'] ?? false) && $contract->supplier?->tax_regime !== TaxRegime::RealProfit) {
            return null;
        }

        $base = $this->baseInputs($contract, $this->balance($contract))['base_value'];

        try {
            $result = $this->simulator->simulate($this->rebalancingInput($contract, $base, $scenario, $year, $this->simulator->issRuleFor($contract->ibge_city_code), $overrides));
        } catch (InvalidSimulationInput|MissingTaxParameters) {
            return null;
        }

        return $result->calculable ? $result : null;
    }

    /**
     * 6x1 input when the contract has labor. Without the CCT working hours the
     * 6x1 part is skipped (and reported) instead of assuming 44h.
     *
     * @param  list<string>  $missing
     * @param  array<string, mixed>  $inputs
     */
    private function labor(Contract $contract, string $base, int $year, array &$missing, array &$inputs): ?WorkweekInput
    {
        if ($contract->labor_share === null || bccomp($contract->labor_share, '0', 4) === 0) {
            if ($contract->hasDedicatedLabor()) {
                $missing[] = 'Contrato com dedicação exclusiva de mão de obra sem o % do preço em mão de obra (labor_share): impacto da escala 6x1 não calculado.';
            }

            return null;
        }

        // MEI / Simples Nacional: only with an employee in the execution.
        $employee = EmployeeRequirement::check($contract->supplier?->tax_regime, $contract->has_employee);

        if (! $employee->applies) {
            $inputs['workweek_not_applicable'] = $employee->reason;

            if ($employee->missing) {
                $missing[] = 'Possui empregado na execução (has_employee): '.$employee->reason;
            }

            return null;
        }

        if ($contract->cct_weekly_hours === null) {
            $missing[] = 'Jornada semanal da convenção coletiva (cct_weekly_hours): impacto da escala 6x1 não calculado.';

            return null;
        }

        $divisor = $contract->cct_monthly_divisor;

        if ($divisor === null) {
            $divisor = bcmul($contract->cct_weekly_hours, '5', 2);
            $missing[] = "Divisor mensal da convenção coletiva não informado: adotado jornada × 5 = {$divisor}.";
            $inputs['cct_monthly_divisor_assumed'] = $divisor;
        }

        return new WorkweekInput(
            laborCost: bcdiv(bcmul($base, $contract->labor_share, 6), '100', 2),
            cctWeeklyHours: $contract->cct_weekly_hours,
            cctMonthlyDivisor: $divisor,
            referenceDate: sprintf('%d-01-01', $year),
        );
    }

    /** @return list<int> */
    private function yearsWithParameters(TaxScenario $scenario): array
    {
        $years = [];

        for ($year = $this->firstYear; $year <= $this->lastYear; $year++) {
            if (TaxParameter::findEffective(sprintf('%d-01-01', $year), $scenario) !== null) {
                $years[] = $year;
            }
        }

        return $years;
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @param  list<string>  $missing
     */
    private function store(Contract $contract, string $runUuid, ?User $user, TaxScenario $scenario, int $year, array $inputs, array $missing): Analysis
    {
        return Analysis::create([
            'contract_id' => $contract->id,
            'run_uuid' => $runUuid,
            'scenario' => $scenario,
            'reference_year' => $year,
            'calculable' => false,
            'base_value' => $inputs['base_value'] ?? null,
            'inputs' => $inputs,
            'missing' => $missing,
            'created_by' => $user?->id,
        ]);
    }
}
