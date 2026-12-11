<?php

namespace App\Domain\Workweek\Data;

use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Domain\Support\Decimal;

/**
 * Impact of the weekly-hours reduction on the labor cost. Money rounded to
 * cents; *Exact fields keep full precision for chaining into the rebalancing.
 */
final readonly class WorkweekResult
{
    /**
     * @param  list<RebalancingAlert>  $alerts
     * @param  list<string>  $memory
     */
    public function __construct(
        public string $laborCostBefore,
        public string $previousWeeklyHours,
        public string $newWeeklyHours,
        public string $previousMonthlyDivisor,
        public string $newMonthlyDivisor,
        public string $hoursFactor,
        public string $hoursVariationPercent,
        public string $laborCostAfter,
        public string $costIncrease,
        public string $costIncreaseExact,
        public ?string $legalSource,
        public array $alerts,
        public array $memory,
    ) {}

    public function hasImpact(): bool
    {
        return ! Decimal::isZero($this->costIncreaseExact);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'labor_cost_before' => $this->laborCostBefore,
            'previous_weekly_hours' => $this->previousWeeklyHours,
            'new_weekly_hours' => $this->newWeeklyHours,
            'previous_monthly_divisor' => $this->previousMonthlyDivisor,
            'new_monthly_divisor' => $this->newMonthlyDivisor,
            'hours_factor' => $this->hoursFactor,
            'hours_variation_percent' => $this->hoursVariationPercent,
            'labor_cost_after' => $this->laborCostAfter,
            'cost_increase' => $this->costIncrease,
            'legal_source' => $this->legalSource,
            'alerts' => array_map(fn (RebalancingAlert $a) => $a->toArray(), $this->alerts),
            'memory' => $this->memory,
        ];
    }
}
