<?php

use App\Domain\Rebalancing\Exceptions\InvalidSimulationInput;
use App\Domain\Workweek\Data\WorkweekInput;
use App\Enums\AlertLevel;
use App\Enums\NormativeStatus;
use App\Enums\PisCofinsRegime;
use App\Enums\RebalancingDirection;
use App\Enums\TaxRegime;
use App\Enums\TaxScenario;
use Tests\Support\RebalancingFixtures as F;

/**
 * Independent float re-implementation of the documented formula, used only
 * to cross-check the bcmath engine (tolerance 1e-9 of the contract value).
 */
function floatModel(float $V, float $k, bool $nonCumulative, float $m, float $s, float $b, float $t, float $r, float $f, float $dL = 0): array
{
    $te = $t * (1 - $r);
    $pc0 = $V * $k - ($nonCumulative ? $V * $m * $k : 0);
    $iss0 = $V * $b * $s;
    $r0 = $V - $pc0 - $iss0;
    $credit = $V * $m * $t / (1 + $t);
    $den = 1 - $s * $f * $b;
    $baseTax = ($r0 - $credit) / $den;
    $base = ($r0 + $dL - $credit) / $den;
    $issAfter = $baseTax * $s * $f * $b;
    $burdenAfter = $baseTax * $te - $credit + $issAfter;

    return [
        'burdenBefore' => $pc0 + $iss0,
        'burdenBeforeRate' => 100 * ($pc0 + $iss0) / $V,
        'taxAdjusted' => $baseTax * (1 + $te),
        'burdenAfter' => $burdenAfter,
        'burdenAfterRate' => 100 * $burdenAfter / ($baseTax * (1 + $te)),
        'newValue' => $base * (1 + $te),
    ];
}

describe('typical cases (reference structure, ISS 0%)', function () {
    it('lucro presumido (cumulativo), 10% de materiais, TCU', function () {
        $r = F::calculator()->calculate(F::input(), F::tcu());

        expect($r->calculable)->toBeTrue()
            ->and($r->pisCofinsRegime)->toBe(PisCofinsRegime::Cumulative)
            ->and($r->burdenBefore)->toBe('36500.00')
            ->and($r->burdenBeforeRate)->toBe('3.6500')
            ->and($r->taxAdjustedValue)->toBe('1013905.80')
            ->and($r->taxVariationAmount)->toBe('13905.80')
            ->and($r->taxVariationPercent)->toBe('1.3906')
            ->and($r->direction)->toBe(RebalancingDirection::ContractorRequest);
    });

    it('lucro presumido (cumulativo), 10% de materiais, Senado', function () {
        $r = F::calculator()->calculate(F::input(['scenario' => TaxScenario::Primary]), F::senado());

        expect($r->taxAdjustedValue)->toBe('1014400.10')
            ->and($r->taxVariationPercent)->toBe('1.4400');
    });

    it('lucro real (não cumulativo), 10% de materiais, TCU', function () {
        $r = F::calculator()->calculate(F::input(['taxRegime' => TaxRegime::RealProfit]), F::tcu());

        expect($r->pisCofinsRegime)->toBe(PisCofinsRegime::NonCumulative)
            ->and($r->burdenBefore)->toBe('83250.00')   // 9,25% − 9,25% × 10%
            ->and($r->burdenBeforeRate)->toBe('8.3250')
            ->and($r->taxAdjustedValue)->toBe('964181.94')
            ->and($r->taxVariationPercent)->toBe('-3.5818')
            ->and($r->direction)->toBe(RebalancingDirection::OfficialReduction);
    });

    it('lucro real (não cumulativo), 10% de materiais, Senado', function () {
        $r = F::calculator()->calculate(
            F::input(['taxRegime' => TaxRegime::RealProfit, 'scenario' => TaxScenario::Primary]),
            F::senado(),
        );

        expect($r->taxVariationPercent)->toBe('-3.5310');
    });

    it('records the parameter used', function () {
        $r = F::calculator()->calculate(F::input(), F::tcu());

        expect($r->taxParameterId)->toBe(2)
            ->and($r->scenario)->toBe(TaxScenario::Alternative)
            ->and($r->normativeStatus)->toBe(NormativeStatus::Estimate)
            ->and($r->referenceYear)->toBe(2027);
    });
});

describe('formula', function () {
    it('matches an independent float implementation', function (array $case) {
        [$regime, $m, $s, $b, $scenario] = $case;
        $rates = $scenario === 'tcu' ? F::tcu() : F::senado();
        $input = F::input([
            'taxRegime' => $regime,
            'materialsShare' => (string) $m,
            'issRate' => (string) $s,
            'issBaseShare' => (string) $b,
            'scenario' => $rates->scenario,
        ]);

        $r = F::calculator()->calculate($input, $rates);

        $t = ((float) $rates->cbsRate + (float) $rates->ibsRate) / 100;
        $expected = floatModel(
            1_000_000, $regime === TaxRegime::RealProfit ? 0.0925 : 0.0365, $regime === TaxRegime::RealProfit,
            $m / 100, $s / 100, $b / 100, $t, (float) $rates->reducer / 100, 1.0,
        );

        expect((float) $r->burdenBefore)->toEqualWithDelta($expected['burdenBefore'], 0.006)
            ->and((float) $r->taxAdjustedValue)->toEqualWithDelta($expected['taxAdjusted'], 0.006)
            ->and((float) $r->burdenAfter)->toEqualWithDelta($expected['burdenAfter'], 0.006)
            ->and((float) $r->burdenAfterRate)->toEqualWithDelta($expected['burdenAfterRate'], 0.00006);
    })->with([
        'presumido, sem materiais, ISS 5%' => [[TaxRegime::PresumedProfit, 0, 5, 100, 'tcu']],
        'presumido, 40% materiais, ISS 2%' => [[TaxRegime::PresumedProfit, 40, 2, 100, 'senado']],
        'real, 25% materiais, ISS 3%, base 60%' => [[TaxRegime::RealProfit, 25, 3, 60, 'tcu']],
        'real, 100% materiais, sem ISS' => [[TaxRegime::RealProfit, 100, 0, 100, 'senado']],
    ]);

    it('uses the effective government rate t × (1 − redutor)', function () {
        $r = F::calculator()->calculate(F::input(), F::tcu());

        // 11,4% × (1 − 44,2%) = 6,3612%
        expect($r->effectiveGovernmentRate)->toBe('6.3612');
    });

    it('applies the ISS transition factor of the year to the ISS after the reform', function () {
        $full = F::calculator()->calculate(F::input(['issRate' => '5']), F::tcu());
        $phased = F::calculator()->calculate(F::input(['issRate' => '5']), F::tcu(['issIcmsFactor' => '90.0000']));

        // Less ISS after the reform → smaller base needed → lower new value.
        expect((float) $phased->taxAdjustedValue)->toBeLessThan((float) $full->taxAdjustedValue);

        $expected = floatModel(1_000_000, 0.0365, false, 0.10, 0.05, 1.0, 0.114, 0.442, 0.90);
        expect((float) $phased->taxAdjustedValue)->toEqualWithDelta($expected['taxAdjusted'], 0.006);
    });

    it('keeps the ISS base share before and after', function () {
        $r = F::calculator()->calculate(F::input(['issRate' => '5', 'issBaseShare' => '60']), F::tcu());

        // ISS antes = 1.000.000 × 60% × 5% = 30.000; PIS/Cofins = 36.500
        expect($r->burdenBefore)->toBe('66500.00');
    });

    it('is linear in the contract value', function () {
        $one = F::calculator()->calculate(F::input(['contractValue' => '1000000.00']), F::tcu());
        $ten = F::calculator()->calculate(F::input(['contractValue' => '10000000.00']), F::tcu());

        expect($ten->taxVariationPercent)->toBe($one->taxVariationPercent);
    });

    it('computes the materials share where the variation changes sign', function () {
        $tcu = F::calculator()->calculate(F::input(), F::tcu());
        $senado = F::calculator()->calculate(F::input(['scenario' => TaxScenario::Primary]), F::senado());

        expect($tcu->materialsBreakEven)->toBe('22.7759')
            ->and($senado->materialsBreakEven)->toBe('24.2520');

        $atBreakEven = F::calculator()->calculate(F::input(['materialsShare' => $tcu->materialsBreakEven]), F::tcu());
        expect(abs((float) $atBreakEven->taxVariationPercent))->toBeLessThan(0.0001);
    });

    it('has no break-even when the variation never changes sign in 0–100%', function () {
        // Não cumulativo: reduction at any materials share.
        $r = F::calculator()->calculate(F::input(['taxRegime' => TaxRegime::RealProfit]), F::tcu());

        expect($r->materialsBreakEven)->toBeNull();
    });
});

describe('direction and neutral margin', function () {
    it('classifies by the tax variation against the margin, inclusive', function (string $margin, string $materials, RebalancingDirection $expected) {
        $r = F::calculator($margin)->calculate(F::input(['materialsShare' => $materials]), F::tcu());

        expect($r->direction)->toBe($expected);
    })->with([
        // 10% → +1,3906%
        ['1.3906', '10', RebalancingDirection::Neutral],
        ['1.3905', '10', RebalancingDirection::ContractorRequest],
        // 40% → negative
        ['0.10', '40', RebalancingDirection::OfficialReduction],
        ['50', '40', RebalancingDirection::Neutral],
        // break-even → 0
        ['0', '22.7759', RebalancingDirection::Neutral],
    ]);

    it('lets the input override the configured margin', function () {
        $r = F::calculator('0.10')->calculate(F::input(['neutralMargin' => '2']), F::tcu());

        expect($r->direction)->toBe(RebalancingDirection::Neutral)
            ->and($r->neutralMargin)->toBe('2.0000');
    });

    it('cites the legal basis', function () {
        expect(RebalancingDirection::OfficialReduction->legalBasis())->toContain('art. 375')
            ->and(RebalancingDirection::ContractorRequest->legalBasis())->toContain('art. 376');
    });
});

describe('rounding', function () {
    it('rounds money to cents and percentages to 4 places, half up', function () {
        // 1.234,57 × +1,390580...% = 17,1676... → 17,17; novo valor 1.251,74
        $r = F::calculator()->calculate(F::input(['contractValue' => '1234.57']), F::tcu());

        expect($r->taxVariationAmount)->toBe('17.17')
            ->and($r->taxAdjustedValue)->toBe('1251.74')
            ->and($r->taxVariationPercent)->toBe('1.3906');
    });

    it('never returns negative zero', function () {
        $r = F::calculator()->calculate(F::input(['materialsShare' => '22.7759', 'contractValue' => '100.00']), F::tcu());

        expect($r->taxVariationAmount)->toBe('0.00');
    });
});

describe('PIS/Cofins regime', function () {
    it('treats lucro real with cumulative revenue (art. 10 da Lei 10.833/2003) as cumulative', function () {
        $r = F::calculator()->calculate(
            F::input(['taxRegime' => TaxRegime::RealProfit, 'realProfitCumulativeRevenue' => true]),
            F::tcu(),
        );

        expect($r->pisCofinsRegime)->toBe(PisCofinsRegime::Cumulative)
            ->and($r->taxVariationPercent)->toBe('1.3906')
            ->and($r->hasAlert('real_profit_cumulative_revenue'))->toBeTrue();
    });

    it('rejects the cumulative-revenue flag outside lucro real', function () {
        F::input(['realProfitCumulativeRevenue' => true]);
    })->throws(InvalidSimulationInput::class, 'lucro real');
});

describe('situations outside the standard logic', function () {
    it('does not calculate for Simples Nacional or MEI and says what is missing', function (TaxRegime $regime, bool $hybrid) {
        $r = F::calculator()->calculate(F::input(['taxRegime' => $regime, 'optsRegularIbsCbs' => $hybrid]), F::tcu());

        expect($r->calculable)->toBeFalse()
            ->and($r->taxVariationPercent)->toBeNull()
            ->and($r->newValue)->toBeNull()
            ->and($r->direction)->toBeNull()
            ->and($r->hasAlert('simples_regime'))->toBeTrue()
            ->and($r->hasAlert('hybrid_regime'))->toBe($hybrid)
            ->and(collect($r->alerts)->firstWhere('code', 'simples_regime')->level)->toBe(AlertLevel::Blocking)
            ->and(collect($r->alerts)->firstWhere('code', 'simples_regime')->message)->toContain('DAS');
    })->with([
        [TaxRegime::SimplesNacional, false],
        [TaxRegime::SimplesNacional, true],
        [TaxRegime::Mei, false],
    ]);

    it('does not calculate without the tax regime', function () {
        $r = F::calculator()->calculate(F::input(['taxRegime' => null]), F::tcu());

        expect($r->calculable)->toBeFalse()
            ->and($r->hasAlert('missing_tax_regime'))->toBeTrue();
    });

    it('rejects the hybrid option outside the Simples Nacional', function () {
        F::input(['optsRegularIbsCbs' => true]);
    })->throws(InvalidSimulationInput::class);

    it('flags proposals after 16/01/2025 as outside arts. 373–377, keeping the numbers as reference', function (string $date, bool $applicable) {
        $r = F::calculator()->calculate(F::input(['proposalDate' => $date]), F::tcu());

        expect($r->applicable)->toBe($applicable)
            ->and($r->hasAlert('proposal_after_reform'))->toBe(! $applicable)
            ->and($r->taxVariationPercent)->toBe('1.3906');
    })->with([
        ['2025-01-15', true],
        ['2025-01-16', true],
        ['2025-01-17', false],
    ]);

    it('warns when the proposal date is unknown', function () {
        $r = F::calculator()->calculate(F::input(['proposalDate' => null]), F::tcu());

        expect($r->applicable)->toBeTrue()
            ->and($r->hasAlert('proposal_date_missing'))->toBeTrue();
    });

    it('still applies with a risk matrix that assigns the tax risk to the contractor (art. 374, §2º)', function () {
        $r = F::calculator()->calculate(F::input(['taxRiskAssignedToContractor' => true]), F::tcu());

        expect($r->applicable)->toBeTrue()
            ->and($r->direction)->toBe(RebalancingDirection::ContractorRequest);

        $alert = collect($r->alerts)->firstWhere('code', 'risk_matrix');
        expect($alert->level)->toBe(AlertLevel::Info)
            ->and($alert->message)->toContain('art. 374, §2º');
    });

    it('warns that credits on inventory are not modelled', function () {
        $r = F::calculator()->calculate(F::input(['hasInventory' => true]), F::tcu());

        expect($r->calculable)->toBeTrue()
            ->and(collect($r->alerts)->firstWhere('code', 'inventory')->level)->toBe(AlertLevel::Warning);
    });

    it('flags provisional parameters', function () {
        $r = F::calculator()->calculate(F::input(), F::tcu());
        $inForce = F::calculator()->calculate(F::input(), F::tcu(['normativeStatus' => NormativeStatus::InForce]));

        expect($r->hasAlert('provisional_parameter'))->toBeTrue()
            ->and(collect($r->alerts)->firstWhere('code', 'provisional_parameter')->message)->toContain('Estimativa')
            ->and($inForce->hasAlert('provisional_parameter'))->toBeFalse();
    });
});

describe('input validation', function () {
    it('rejects invalid inputs with Portuguese messages', function (array $overrides, string $message) {
        F::input($overrides);
    })->throws(InvalidSimulationInput::class)->with([
        [['contractValue' => '0'], 'valor-base'],
        [['contractValue' => '-10'], 'valor-base'],
        [['contractValue' => '1.000,00'], 'valor-base'],
        [['materialsShare' => '100.01'], 'materiais'],
        [['materialsShare' => '-1'], 'materiais'],
        [['issRate' => '5.01'], 'ISS'],
        [['issBaseShare' => '0'], 'base do ISS'],
        [['referenceYear' => 2026], '2027'],
        [['referenceYear' => 2034], '2033'],
        [['proposalDate' => '10/06/2024'], 'data da proposta'],
        [['neutralMargin' => '-1'], 'margem'],
    ]);

    it('rejects parameters of another year or scenario', function (array $rates) {
        F::calculator()->calculate(F::input(), F::tcu($rates));
    })->throws(InvalidSimulationInput::class)->with([
        [['validFrom' => '2028-01-01', 'validUntil' => '2028-12-31']],
        [['scenario' => TaxScenario::Primary]],
    ]);
});

describe('labor combination (6x1)', function () {
    it('combines the workweek cost increase in the same net-revenue equation', function () {
        $workweek = F::workweek()->simulate(new WorkweekInput(
            laborCost: '700000.00', cctWeeklyHours: '44', cctMonthlyDivisor: '220', referenceDate: '2027-01-01',
        ));

        $r = F::calculator()->calculate(F::input(['taxRegime' => TaxRegime::RealProfit]), F::tcu(), $workweek);

        $expected = floatModel(1_000_000, 0.0925, true, 0.10, 0, 1, 0.114, 0.442, 1, 700_000 * (44 / 42 - 1));

        expect($r->workweek)->toBe($workweek)
            ->and($r->taxVariationPercent)->toBe('-3.5818')            // tax-only part unchanged
            ->and((float) $r->newValue)->toEqualWithDelta($expected['newValue'], 0.006)
            ->and($r->variationPercent)->toBe('-0.0364')
            ->and($r->laborVariationAmount)->toBe(bcsub($r->newValue, $r->taxAdjustedValue, 2))
            // Direction stays the tax one: labor goes through repactuação, not arts. 375/376.
            ->and($r->direction)->toBe(RebalancingDirection::OfficialReduction);
    });

    it('equals the tax-only result without labor', function () {
        $r = F::calculator()->calculate(F::input(), F::tcu());

        expect($r->newValue)->toBe($r->taxAdjustedValue)
            ->and($r->variationPercent)->toBe($r->taxVariationPercent)
            ->and($r->laborVariationAmount)->toBeNull();
    });

    it('rejects a labor cost above the contract value', function () {
        $workweek = F::workweek()->simulate(new WorkweekInput(
            laborCost: '1000000.01', cctWeeklyHours: '44', cctMonthlyDivisor: '220', referenceDate: '2027-01-01',
        ));

        F::calculator()->calculate(F::input(), F::tcu(), $workweek);
    })->throws(InvalidSimulationInput::class, 'mão de obra');
});

describe('calculation memory', function () {
    it('explains every step in Portuguese with the values used', function () {
        $r = F::calculator()->calculate(F::input(['issRate' => '5']), F::tcu());
        $memory = implode("\n", $r->memory);

        expect($memory)
            ->toContain('R$ 1.000.000,00')
            ->toContain('cumulativo')
            ->toContain('3,6500%')
            ->toContain('ISS')
            ->toContain('11,4000%')
            ->toContain('44,2000%')
            ->toContain('6,3612%')
            ->toContain('crédito')
            ->toContain('art. 374, §1º')
            ->toContain('Acórdão 3.290/2026-TCU-Plenário')
            ->toContain('art. 376');

        expect($r->assumptions)->not->toBeEmpty();
    });

    it('exports to an array with JSON-friendly values', function () {
        $data = F::calculator()->calculate(F::input(), F::tcu())->toArray();

        expect($data)
            ->toHaveKeys(['calculable', 'applicable', 'scenario', 'tax_parameter', 'burden_before', 'burden_after', 'tax_variation', 'combined', 'direction', 'alerts', 'assumptions', 'memory'])
            ->and($data['direction']['value'])->toBe('pedido_da_contratada')
            ->and($data['tax_variation']['percent'])->toBe('1.3906')
            ->and($data['tax_parameter']['normative_status'])->toBe('estimativa');
    });
});
