<?php

namespace App\Domain\Workweek;

use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Domain\Support\Decimal;
use App\Domain\Support\Format;
use App\Domain\Workweek\Data\WorkweekInput;
use App\Domain\Workweek\Data\WorkweekResult;
use App\Domain\Workweek\Data\WorkweekRules;
use App\Enums\AlertLevel;

/**
 * Impact of the end of the 6x1 schedule (EC 141/2026) on the labor cost of a
 * dedicated-labor post, with no salary reduction.
 *
 * The post keeps the coverage it was priced for (the CCT weekly hours). With
 * a lower legal limit, covering the same hours takes proportionally more
 * labor, so the cost grows by the hours factor:
 *
 *   nova jornada  = min(jornada CCT, limite legal na data)
 *   fator         = jornada CCT / nova jornada
 *   novo divisor  = divisor CCT × nova jornada / jornada CCT
 *   novo custo    = custo × fator
 *
 * Pure: no framework, no database.
 */
final class WorkweekSimulator
{
    public function __construct(private readonly WorkweekRules $rules) {}

    public function simulate(WorkweekInput $input): WorkweekResult
    {
        $date = $input->referenceDate;
        $stage = $this->rules->stageOn($date);
        $legalMax = $this->rules->maxWeeklyHoursOn($date);
        $previous = $input->cctWeeklyHours;
        $new = Decimal::min($previous, $legalMax);

        $factor = Decimal::div($previous, $new);
        $newDivisor = Decimal::div(Decimal::mul($input->cctMonthlyDivisor, $new), $previous);
        $costAfter = Decimal::mul($input->laborCost, $factor);
        $increase = Decimal::sub($costAfter, $input->laborCost);
        $variation = Decimal::percent(Decimal::sub($factor, '1'));

        $source = $stage?->legalSource ?? $this->rules->baselineSource;
        $alerts = [];

        $memory = [
            sprintf('Jornada (EC 141/2026) — data de referência %s.', $date->format('d/m/Y')),
            sprintf('1. Limite constitucional em vigor na data: %sh semanais (%s).', Format::decimal($legalMax, 0), $source),
            sprintf('2. Jornada da convenção coletiva usada no preço: %sh semanais; divisor mensal %s.', Format::decimal($previous, 2), Format::decimal($input->cctMonthlyDivisor, 4)),
            sprintf('3. Nova jornada = mín(%sh; %sh) = %sh.', Format::decimal($previous, 2), Format::decimal($legalMax, 2), Format::decimal($new, 2)),
            sprintf('4. Fator de horas = %s ÷ %s = %s (%s de horas para manter a cobertura do posto).', Format::decimal($previous, 2), Format::decimal($new, 2), Format::decimal($factor, 6), Format::signedPercent($variation)),
            sprintf('5. Novo divisor = %s × %s ÷ %s = %s; sem redução salarial, o valor da hora sobe na mesma proporção.', Format::decimal($input->cctMonthlyDivisor, 4), Format::decimal($new, 2), Format::decimal($previous, 2), Format::decimal($newDivisor, 4)),
            sprintf('6. Custo de mão de obra: %s × %s = %s (acréscimo de %s).', Format::money($input->laborCost), Format::decimal($factor, 6), Format::money($costAfter), Format::money($increase)),
        ];

        if (Decimal::isZero($increase)) {
            $alerts[] = new RebalancingAlert(
                'no_workweek_impact',
                AlertLevel::Info,
                'A jornada da convenção coletiva já está dentro do limite em vigor na data: sem impacto de jornada.',
            );
        }

        return new WorkweekResult(
            laborCostBefore: Decimal::round($input->laborCost, 2),
            previousWeeklyHours: Decimal::round($previous, 2),
            newWeeklyHours: Decimal::round($new, 2),
            previousMonthlyDivisor: Decimal::round($input->cctMonthlyDivisor, 4),
            newMonthlyDivisor: Decimal::round($newDivisor, 4),
            hoursFactor: Decimal::round($factor, 6),
            hoursVariationPercent: Decimal::round($variation, 4),
            laborCostAfter: Decimal::round($costAfter, 2),
            costIncrease: Decimal::round($increase, 2),
            costIncreaseExact: $increase,
            legalSource: $stage?->legalSource,
            alerts: $alerts,
            memory: $memory,
        );
    }
}
