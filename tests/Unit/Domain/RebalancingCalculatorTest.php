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

/*
| Engine tests with explicit parameters (Senado = PRS 76/2026, 10,5%; TCU =
| Acórdão 3.290/2026, CBS 11,2% + IBS 0,1% = 11,3%). Exact strings were computed by a separate bcmath
| script; floatAcordao() re-implements the method with floats as a
| cross-check. Default case: Acórdão 3.290/2026, Tabela B.1 premises.
*/

/**
 * Independent float implementation of the Acórdão 3.290/2026 method.
 *
 * @return array{P0: float, P1: float, burdenBefore: float, burdenAfter: float, combined: float}
 */
function floatAcordao(
    float $V, float $k, bool $nc, float $mu, float $s, float $t, float $r,
    bool $issWithIbs = true, float $K = 1.15, float $icms = 0.18, float $b = 1, float $f = 1, float $laborIncrease = 0,
): array {
    $te = $t * (1 - $r);
    $c26 = $nc ? $k * (1 - $icms) * $mu : 0;
    $cr = (1 - $icms) * $mu * $t / (1 + $t);
    $D0 = (1 - $s * $b) * (1 - $k);
    $C = $V * $D0 / ($K - $c26);
    $s1 = $s * $f * $b;
    $g = $issWithIbs ? (1 + $te) / (1 - $s1) : (1 + $te * (1 - $s1)) / (1 - $s1);
    $A1 = $C * ($K - $cr);
    $P1 = $A1 * $g;
    $cbs = $te * $A1;
    $iss1 = $issWithIbs ? $s1 * $P1 : $s1 * ($P1 - $cbs);

    return [
        'P1' => $P1,
        'burdenBefore' => $s * $b * $V + $k * (1 - $s * $b) * $V - $c26 * $C,
        'burdenAfter' => $cbs - $cr * $C + $iss1,
        'combined' => $P1 + $laborIncrease * $D0 * $g,
    ];
}

describe('Acórdão 3.290/2026 method — typical cases (ISS 5% com IBS/CBS, K 1,15, ICMS 18%)', function () {
    it('lucro presumido (cumulativo), 10% de materiais, Senado', function () {
        $r = F::calculator()->calculate(F::input(), F::senado());

        expect($r->calculable)->toBeTrue()
            ->and($r->pisCofinsRegime)->toBe(PisCofinsRegime::Cumulative)
            ->and($r->burdenBefore)->toBe('84675.00')      // ISS 50.000 + PIS/Cofins 3,65% × 950.000
            ->and($r->burdenBeforeRate)->toBe('8.4675')
            ->and($r->burdenAfter)->toBe('102237.45')
            ->and($r->burdenAfterRate)->toBe('10.0473')
            ->and($r->taxAdjustedValue)->toBe('1017562.45')
            ->and($r->taxVariationAmount)->toBe('17562.45')
            ->and($r->taxVariationPercent)->toBe('1.7562')
            ->and($r->direction)->toBe(RebalancingDirection::ContractorRequest);
    });

    it('lucro presumido (cumulativo), 10% de materiais, TCU', function () {
        $r = F::calculator()->calculate(F::input(['scenario' => TaxScenario::Alternative]), F::tcu());

        expect($r->taxAdjustedValue)->toBe('1016837.61')
            ->and($r->taxVariationPercent)->toBe('1.6838');
    });

    it('lucro real (não cumulativo), 10% de materiais, Senado', function () {
        $r = F::calculator()->calculate(F::input(['taxRegime' => TaxRegime::RealProfit]), F::senado());

        expect($r->pisCofinsRegime)->toBe(PisCofinsRegime::NonCumulative)
            ->and($r->burdenBefore)->toBe('132150.97')
            ->and($r->taxAdjustedValue)->toBe('964783.64')
            ->and($r->taxVariationPercent)->toBe('-3.5216')
            ->and($r->direction)->toBe(RebalancingDirection::OfficialReduction);
    });

    it('lucro real (não cumulativo), 10% de materiais, TCU', function () {
        $r = F::calculator()->calculate(
            F::input(['taxRegime' => TaxRegime::RealProfit, 'scenario' => TaxScenario::Alternative]),
            F::tcu(),
        );

        expect($r->taxVariationPercent)->toBe('-3.5904');
    });

    it('reproduces the TCU column of the compilado', function (TaxRegime $regime, string $materials, string $expected) {
        $r = F::calculator()->calculate(
            F::input(['taxRegime' => $regime, 'materialsShare' => $materials, 'scenario' => TaxScenario::Alternative]),
            F::tcu(),
        );

        expect($r->taxVariationPercent)->toBe($expected);
    })->with([
        [TaxRegime::PresumedProfit, '0', '2.4253'],
        [TaxRegime::PresumedProfit, '10', '1.6838'],
        [TaxRegime::PresumedProfit, '100', '-4.9897'],
        [TaxRegime::RealProfit, '0', '-3.5278'],
        [TaxRegime::RealProfit, '10', '-3.5904'],
    ]);

    it('records the parameter used', function () {
        $r = F::calculator()->calculate(F::input(['scenario' => TaxScenario::Alternative]), F::tcu());

        expect($r->taxParameterId)->toBe(2)
            ->and($r->scenario)->toBe(TaxScenario::Alternative)
            ->and($r->normativeStatus)->toBe(NormativeStatus::Estimate)
            ->and($r->referenceYear)->toBe(2027);
    });
});

describe('formula', function () {
    it('matches an independent float implementation', function (array $case) {
        [$regime, $mu, $s, $b, $issWithIbs, $K, $icms, $scenario] = $case;
        $rates = $scenario === 'tcu' ? F::tcu() : F::senado();

        $r = F::calculator()->calculate(F::input([
            'taxRegime' => $regime,
            'materialsShare' => (string) $mu,
            'issRate' => (string) $s,
            'issBaseShare' => (string) $b,
            'issIncludesIbsCbs' => $issWithIbs,
            'markup' => (string) $K,
            'materialsIcmsRate' => (string) $icms,
            'scenario' => $rates->scenario,
        ]), $rates);

        $nc = $regime === TaxRegime::RealProfit;
        $t = ((float) $rates->cbsRate + (float) $rates->ibsRate) / 100;
        $e = floatAcordao(1_000_000, $nc ? 0.0925 : 0.0365, $nc, $mu / 100, $s / 100, $t, (float) $rates->reducer / 100, $issWithIbs, $K, $icms / 100, $b / 100);

        expect((float) $r->taxAdjustedValue)->toEqualWithDelta($e['P1'], 0.006)
            ->and((float) $r->burdenBefore)->toEqualWithDelta($e['burdenBefore'], 0.006)
            ->and((float) $r->burdenAfter)->toEqualWithDelta($e['burdenAfter'], 0.006);
    })->with([
        'presumido, sem materiais, ISS com' => [[TaxRegime::PresumedProfit, 0, 5, 100, true, 1.15, 18, 'tcu']],
        'presumido, 40% materiais, ISS sem' => [[TaxRegime::PresumedProfit, 40, 5, 100, false, 1.15, 18, 'senado']],
        'real, 25%, ISS 3% base 60%, K 1,30' => [[TaxRegime::RealProfit, 25, 3, 60, true, 1.30, 12, 'tcu']],
        'real, 100% materiais, sem ISS' => [[TaxRegime::RealProfit, 100, 0, 100, true, 1.0, 0, 'senado']],
    ]);

    it('uses the effective government rate t × (1 − redutor)', function () {
        expect(F::calculator()->calculate(F::input(), F::senado())->effectiveGovernmentRate)->toBe('6.3315');
    });

    it('charges ISS on the price including IBS/CBS ("ISS com") unless told otherwise', function () {
        $with = F::calculator()->calculate(F::input(), F::senado());
        $without = F::calculator()->calculate(F::input(['issIncludesIbsCbs' => false]), F::senado());

        expect($with->taxVariationPercent)->toBe('1.7562')
            ->and($without->taxVariationPercent)->toBe('1.4533');
    });

    it('applies the ISS phase-out factor of the year after the reform', function () {
        $phased = F::calculator()->calculate(F::input(), F::senado(['issIcmsFactor' => '90.0000']));
        $e = floatAcordao(1_000_000, 0.0365, false, 0.10, 0.05, 0.105, 0.397, f: 0.90);

        expect((float) $phased->taxAdjustedValue)->toEqualWithDelta($e['P1'], 0.006)
            ->and((float) $phased->taxAdjustedValue)->toBeLessThan(1017562.45);
    });

    it('is linear in the contract value', function () {
        $one = F::calculator()->calculate(F::input(['contractValue' => '1000000.00']), F::senado());
        $ten = F::calculator()->calculate(F::input(['contractValue' => '10000000.00']), F::senado());

        expect($ten->taxVariationPercent)->toBe($one->taxVariationPercent);
    });

    it('computes the cumulative break-even materials share', function (array $overrides, string $expected) {
        $rates = ($overrides['scenario'] ?? null) === TaxScenario::Alternative ? F::tcu() : F::senado();
        $r = F::calculator()->calculate(F::input($overrides), $rates);

        expect($r->materialsBreakEven)->toBe($expected);

        $at = F::calculator()->calculate(F::input([...$overrides, 'materialsShare' => $expected]), $rates);
        expect(abs((float) $at->taxVariationPercent))->toBeLessThan(0.0001);
    })->with([
        'Senado, ISS com' => [[], '35.3005'],
        'Senado, ISS sem' => [['issIncludesIbsCbs' => false], '30.9986'],
        'TCU, ISS com' => [['scenario' => TaxScenario::Alternative], '32.7078'],
        'TCU, ISS sem' => [['scenario' => TaxScenario::Alternative, 'issIncludesIbsCbs' => false], '28.6962'],
    ]);

    it('has no break-even when the variation never changes sign in 0–100%', function () {
        $r = F::calculator()->calculate(F::input(['taxRegime' => TaxRegime::RealProfit]), F::senado());

        expect($r->materialsBreakEven)->toBeNull();
    });
});

describe('direction and neutral margin', function () {
    it('classifies by the tax variation against the margin, inclusive', function (string $margin, string $materials, RebalancingDirection $expected) {
        $r = F::calculator($margin)->calculate(F::input(['materialsShare' => $materials]), F::senado());

        expect($r->direction)->toBe($expected);
    })->with([
        ['1.7562', '10', RebalancingDirection::Neutral],          // 10% → +1,7562%
        ['1.7561', '10', RebalancingDirection::ContractorRequest],
        ['0.10', '60', RebalancingDirection::OfficialReduction],
        ['50', '60', RebalancingDirection::Neutral],
        ['0', '35.3005', RebalancingDirection::Neutral],          // break-even
    ]);

    it('lets the input override the configured margin', function () {
        $r = F::calculator('0.10')->calculate(F::input(['neutralMargin' => '2']), F::senado());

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
        // 1.234,57 × 1,017562... = 1.256,251... → 1.256,25
        $r = F::calculator()->calculate(F::input(['contractValue' => '1234.57']), F::senado());

        expect($r->taxAdjustedValue)->toBe('1256.25')
            ->and($r->taxVariationAmount)->toBe('21.68')
            ->and($r->taxVariationPercent)->toBe('1.7562');
    });

    it('never returns negative zero', function () {
        $r = F::calculator()->calculate(F::input(['materialsShare' => '35.3005', 'contractValue' => '100.00']), F::senado());

        expect($r->taxVariationAmount)->toBe('0.00');
    });
});

describe('PIS/Cofins regime', function () {
    it('treats lucro real with cumulative revenue (art. 10 da Lei 10.833/2003) as cumulative', function () {
        $r = F::calculator()->calculate(
            F::input(['taxRegime' => TaxRegime::RealProfit, 'realProfitCumulativeRevenue' => true]),
            F::senado(),
        );

        expect($r->pisCofinsRegime)->toBe(PisCofinsRegime::Cumulative)
            ->and($r->taxVariationPercent)->toBe('1.7562')
            ->and($r->hasAlert('real_profit_cumulative_revenue'))->toBeTrue();
    });

    it('rejects the cumulative-revenue flag outside lucro real', function () {
        F::input(['realProfitCumulativeRevenue' => true]);
    })->throws(InvalidSimulationInput::class, 'lucro real');
});

describe('ISS base rule of the municipality', function () {
    it('warns until the municipal treasury confirms the rule, showing the other reading', function () {
        $r = F::calculator()->calculate(F::input(), F::senado());
        $alert = collect($r->alerts)->firstWhere('code', 'iss_base_unconfirmed');

        expect($alert->level)->toBe(AlertLevel::Warning)
            ->and($alert->message)->toContain('Fazenda municipal')
            ->and($alert->message)->toContain('+1,4533%');   // result with "ISS sem"
    });

    it('does not warn once confirmed', function () {
        $r = F::calculator()->calculate(F::input(['issBaseRuleConfirmed' => true]), F::senado());

        expect($r->hasAlert('iss_base_unconfirmed'))->toBeFalse();
    });

    it('does not warn without ISS', function () {
        $r = F::calculator()->calculate(F::input(['issRate' => '0']), F::senado());

        expect($r->hasAlert('iss_base_unconfirmed'))->toBeFalse();
    });
});

describe('situations outside the standard logic', function () {
    it('does not calculate for Simples Nacional or MEI and says what is missing', function (TaxRegime $regime, bool $hybrid) {
        $r = F::calculator()->calculate(F::input(['taxRegime' => $regime, 'optsRegularIbsCbs' => $hybrid]), F::senado());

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
        $r = F::calculator()->calculate(F::input(['taxRegime' => null]), F::senado());

        expect($r->calculable)->toBeFalse()
            ->and($r->hasAlert('missing_tax_regime'))->toBeTrue();
    });

    it('rejects the hybrid option outside the Simples Nacional', function () {
        F::input(['optsRegularIbsCbs' => true]);
    })->throws(InvalidSimulationInput::class);

    it('flags proposals after 16/01/2025 as outside arts. 373–377, keeping the numbers as reference', function (string $date, bool $applicable) {
        $r = F::calculator()->calculate(F::input(['proposalDate' => $date]), F::senado());

        expect($r->applicable)->toBe($applicable)
            ->and($r->hasAlert('proposal_after_reform'))->toBe(! $applicable)
            ->and($r->taxVariationPercent)->toBe('1.7562');
    })->with([
        ['2025-01-15', true],
        ['2025-01-16', true],
        ['2025-01-17', false],
    ]);

    it('warns when the proposal date is unknown', function () {
        $r = F::calculator()->calculate(F::input(['proposalDate' => null]), F::senado());

        expect($r->applicable)->toBeTrue()
            ->and($r->hasAlert('proposal_date_missing'))->toBeTrue();
    });

    it('still applies with a risk matrix that assigns the tax risk to the contractor (art. 374, §2º)', function () {
        $r = F::calculator()->calculate(F::input(['taxRiskAssignedToContractor' => true]), F::senado());

        expect($r->applicable)->toBeTrue()
            ->and($r->direction)->toBe(RebalancingDirection::ContractorRequest);

        $alert = collect($r->alerts)->firstWhere('code', 'risk_matrix');
        expect($alert->level)->toBe(AlertLevel::Info)
            ->and($alert->message)->toContain('art. 374, §2º');
    });

    it('warns that credits on inventory are not modelled', function () {
        $r = F::calculator()->calculate(F::input(['hasInventory' => true]), F::senado());

        expect($r->calculable)->toBeTrue()
            ->and(collect($r->alerts)->firstWhere('code', 'inventory')->level)->toBe(AlertLevel::Warning);
    });

    it('flags provisional parameters', function () {
        $r = F::calculator()->calculate(F::input(), F::senado());
        $inForce = F::calculator()->calculate(F::input(), F::senado(['normativeStatus' => NormativeStatus::InForce]));

        expect(collect($r->alerts)->firstWhere('code', 'provisional_parameter')->message)->toContain('Pendente de promulgação')
            ->and($inForce->hasAlert('provisional_parameter'))->toBeFalse();
    });
});

describe('input validation', function () {
    it('rejects invalid inputs with Portuguese messages', function (array $overrides, string $message) {
        expect(fn () => F::input($overrides))->toThrow(InvalidSimulationInput::class, $message);
    })->with([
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
        [['markup' => '0.99'], 'K'],
        [['materialsIcmsRate' => '100'], 'ICMS'],
    ]);

    it('rejects parameters of another year or scenario', function (array $rates) {
        F::calculator()->calculate(F::input(), F::senado($rates));
    })->throws(InvalidSimulationInput::class)->with([
        [['validFrom' => '2028-01-01', 'validUntil' => '2028-12-31']],
        [['scenario' => TaxScenario::Alternative]],
    ]);
});

describe('labor combination (6x1)', function () {
    beforeEach(function () {
        // Limpeza: 75% do preço é mão de obra (com encargos, K e tributos).
        $this->workweek = F::workweek()->simulate(new WorkweekInput(
            laborCost: '750000.00', cctWeeklyHours: '44', cctMonthlyDivisor: '220', referenceDate: '2027-01-01',
        ));
    });

    it('adds the labor increase to the direct cost and prices it in the new regime', function () {
        $r = F::calculator()->calculate(F::input(['taxRegime' => TaxRegime::RealProfit]), F::senado(), $this->workweek);

        $e = floatAcordao(1_000_000, 0.0925, true, 0.10, 0.05, 0.105, 0.397, laborIncrease: 750_000 * (44 / 42 - 1));

        expect($r->workweek)->toBe($this->workweek)
            ->and($r->taxVariationPercent)->toBe('-3.5216')                  // tax-only part unchanged
            ->and($r->laborCurrentRegimePercent)->toBe('3.5714')             // 75% × 44/42, regime atual
            ->and((float) $r->newValue)->toEqualWithDelta($e['combined'], 0.006)
            ->and($r->newValue)->toBe('999246.44')
            ->and($r->variationPercent)->toBe('-0.0754')
            ->and($r->laborVariationAmount)->toBe(bcsub($r->newValue, $r->taxAdjustedValue, 2))
            // Direction stays the tax one: labor goes through repactuação, not arts. 375/376.
            ->and($r->direction)->toBe(RebalancingDirection::OfficialReduction);
    });

    it('shows the multiplicative approximation in the memory, for comparison only', function () {
        $r = F::calculator()->calculate(F::input(['taxRegime' => TaxRegime::RealProfit]), F::senado(), $this->workweek);
        $memory = implode("\n", $r->memory);

        // (1 + tributária) × (1 + jornada no regime atual) − 1, with exact values:
        // 0,964783639… × 1,035714285… − 1 = −0,0760% (−R$ 759,80).
        expect($memory)->toContain('conta multiplicativa')
            ->toContain('−0,0760% (−R$ 759,80)')
            ->and($r->variationAmount)->toBe('-753.56');
    });

    it('equals the tax-only result without labor', function () {
        $r = F::calculator()->calculate(F::input(), F::senado());

        expect($r->newValue)->toBe($r->taxAdjustedValue)
            ->and($r->variationPercent)->toBe($r->taxVariationPercent)
            ->and($r->laborVariationAmount)->toBeNull()
            ->and($r->laborCurrentRegimePercent)->toBeNull();
    });

    it('rejects a labor cost above the contract value', function () {
        $workweek = F::workweek()->simulate(new WorkweekInput(
            laborCost: '1000000.01', cctWeeklyHours: '44', cctMonthlyDivisor: '220', referenceDate: '2027-01-01',
        ));

        F::calculator()->calculate(F::input(), F::senado(), $workweek);
    })->throws(InvalidSimulationInput::class, 'mão de obra');
});

describe('calculation memory', function () {
    it('explains every step in Portuguese with the values used', function () {
        $r = F::calculator()->calculate(F::input(['scenario' => TaxScenario::Alternative]), F::tcu());
        $memory = implode("\n", $r->memory);

        expect($memory)
            ->toContain('Acórdão 3.290/2026-TCU-Plenário, Apêndice B')
            ->toContain('R$ 1.000.000,00')
            ->toContain('cumulativo')
            ->toContain('3,6500%')
            ->toContain('K = 1,1500')
            ->toContain('ICMS')
            ->toContain('18,0000%')
            ->toContain('custos diretos')
            ->toContain('11,2000%')
            ->toContain('11,3000%')
            ->toContain('44,2000%')
            ->toContain('6,3054%')
            ->toContain('crédito')
            ->toContain('ISS com IBS/CBS na base')
            ->toContain('art. 374, §1º')
            ->toContain('art. 376');

        expect($r->assumptions)->not->toBeEmpty();
    });

    it('exports to an array with JSON-friendly values', function () {
        $data = F::calculator()->calculate(F::input(), F::senado())->toArray();

        expect($data)
            ->toHaveKeys(['calculable', 'applicable', 'scenario', 'tax_parameter', 'premises', 'burden_before', 'burden_after', 'tax_variation', 'combined', 'direction', 'alerts', 'assumptions', 'memory'])
            ->and($data['direction']['value'])->toBe('pedido_da_contratada')
            ->and($data['tax_variation']['percent'])->toBe('1.7562')
            ->and($data['premises'])->toMatchArray(['markup' => '1.1500', 'materials_icms_rate' => '18.0000', 'iss_includes_ibs_cbs' => true])
            ->and($data['tax_parameter']['normative_status'])->toBe('pendente_promulgacao');
    });
});
