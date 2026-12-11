<?php

namespace Tests\Support;

use App\Domain\Rebalancing\Data\LegacyTaxRates;
use App\Domain\Rebalancing\Data\RebalancingInput;
use App\Domain\Rebalancing\Data\RebalancingRules;
use App\Domain\Rebalancing\Data\TaxRates;
use App\Domain\Rebalancing\RebalancingCalculator;
use App\Domain\Workweek\Data\WorkweekRules;
use App\Domain\Workweek\Data\WorkweekStage;
use App\Domain\Workweek\WorkweekSimulator;
use App\Enums\NormativeStatus;
use App\Enums\TaxRegime;
use App\Enums\TaxScenario;
use Carbon\CarbonImmutable;

/**
 * Explicit parameter sets for the pure engine tests. They mirror the seed
 * (TaxParameterSeeder) and config/equilibra.php on purpose, but are written
 * out here so a change in either does not silently move the expected values.
 */
final class RebalancingFixtures
{
    /** Senado — PRS 76/2026 (cenário principal), 2027. */
    public static function senado(array $overrides = []): TaxRates
    {
        return self::rates(array_merge([
            'id' => 1,
            'scenario' => TaxScenario::Primary,
            'normativeStatus' => NormativeStatus::PendingEnactment,
            'description' => '2027 — PRS 76/2026',
            'legalSource' => 'PRS 76/2026',
            'cbsRate' => '10.4000',
            'ibsRate' => '0.1000',
            'reducer' => '39.7000',
        ], $overrides));
    }

    /** TCU — Acórdão 3.290/2026-Plenário (cenário alternativo), 2027. */
    public static function tcu(array $overrides = []): TaxRates
    {
        return self::rates(array_merge([
            'id' => 2,
            'scenario' => TaxScenario::Alternative,
            'normativeStatus' => NormativeStatus::Estimate,
            'description' => '2027 — TCU',
            'legalSource' => 'Acórdão 3.290/2026-TCU-Plenário',
            'cbsRate' => '11.3000',
            'ibsRate' => '0.1000',
            'reducer' => '44.2000',
        ], $overrides));
    }

    /**
     * TCU with 11,3% combined (CBS 11,2% + IBS 0,1%): the reading under which
     * the compilado reproduces the TCU column. Not the seed — kept to show the
     * divergence comes from the data, not from the formula.
     */
    public static function tcuCombined113(): TaxRates
    {
        return self::tcu(['cbsRate' => '11.2000', 'ibsRate' => '0.1000']);
    }

    public static function rates(array $values): TaxRates
    {
        return new TaxRates(
            id: $values['id'] ?? 99,
            scenario: $values['scenario'] ?? TaxScenario::Primary,
            normativeStatus: $values['normativeStatus'] ?? NormativeStatus::InForce,
            description: $values['description'] ?? 'Parâmetro de teste',
            legalSource: $values['legalSource'] ?? 'Fonte de teste',
            validFrom: CarbonImmutable::parse($values['validFrom'] ?? '2027-01-01'),
            validUntil: array_key_exists('validUntil', $values)
                ? ($values['validUntil'] === null ? null : CarbonImmutable::parse($values['validUntil']))
                : CarbonImmutable::parse('2027-12-31'),
            cbsRate: $values['cbsRate'],
            ibsRate: $values['ibsRate'],
            reducer: $values['reducer'],
            issIcmsFactor: $values['issIcmsFactor'] ?? '100.0000',
        );
    }

    public static function legacy(): LegacyTaxRates
    {
        return new LegacyTaxRates(
            pisCumulative: '0.65',
            cofinsCumulative: '3.00',
            cumulativeSource: 'Lei 9.718/1998',
            pisNonCumulative: '1.65',
            cofinsNonCumulative: '7.60',
            nonCumulativeSource: 'Leis 10.637/2002 e 10.833/2003',
        );
    }

    public static function rules(string $neutralMargin = '0.10'): RebalancingRules
    {
        return new RebalancingRules(
            neutralMargin: $neutralMargin,
            reformPublicationDate: CarbonImmutable::parse('2025-01-16'),
            defaultMarkup: '1.15',
            defaultMaterialsIcmsRate: '18',
            methodSource: 'Acórdão 3.290/2026-TCU-Plenário, Apêndice B (Tabela B.1)',
        );
    }

    public static function workweekRules(): WorkweekRules
    {
        return new WorkweekRules(
            baselineWeeklyHours: '44',
            baselineSource: 'CF, art. 7º, XIII',
            stages: [
                new WorkweekStage(CarbonImmutable::parse('2026-12-16'), '42', 'EC 141/2026 — 1ª etapa'),
                new WorkweekStage(CarbonImmutable::parse('2027-12-16'), '40', 'EC 141/2026 — 2ª etapa'),
            ],
        );
    }

    public static function calculator(string $neutralMargin = '0.10'): RebalancingCalculator
    {
        return new RebalancingCalculator(self::legacy(), self::rules($neutralMargin));
    }

    public static function workweek(): WorkweekSimulator
    {
        return new WorkweekSimulator(self::workweekRules());
    }

    /**
     * Baseline case (premissas do Acórdão 3.290/2026, Tabela B.1): R$ 1.000.000,00,
     * lucro presumido, 10% dos custos diretos em materiais, ISS 5% com IBS/CBS
     * na base, K = 1,15, ICMS 18% nos materiais, 2027, cenário Senado,
     * proposta anterior à LC 214/2025.
     */
    public static function input(array $overrides = []): RebalancingInput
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
}
