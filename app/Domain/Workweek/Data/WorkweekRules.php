<?php

namespace App\Domain\Workweek\Data;

use App\Domain\Support\Dates;
use App\Domain\Support\Decimal;
use Carbon\CarbonInterface;

/**
 * Weekly working-hour limits over time (config/equilibra.php): the baseline
 * (CF, art. 7º, XIII) and the EC 141/2026 stages.
 */
final readonly class WorkweekRules
{
    /**
     * @param  list<WorkweekStage>  $stages
     */
    public function __construct(
        public string $baselineWeeklyHours,
        public string $baselineSource,
        public array $stages,
    ) {}

    /**
     * @param  array{baseline_weekly_hours: string, baseline_source: string, stages: list<array{from: string, max_weekly_hours: string, source: string}>}  $config
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            baselineWeeklyHours: (string) $config['baseline_weekly_hours'],
            baselineSource: (string) $config['baseline_source'],
            stages: array_map(fn (array $stage) => new WorkweekStage(
                Dates::parse((string) $stage['from']),
                (string) $stage['max_weekly_hours'],
                (string) $stage['source'],
            ), $config['stages']),
        );
    }

    /** The stage in force on the date, or null while the baseline applies. */
    public function stageOn(CarbonInterface $date): ?WorkweekStage
    {
        $current = null;

        foreach ($this->stages as $stage) {
            if ($stage->from->lte($date) && ($current === null || $stage->from->gt($current->from))) {
                $current = $stage;
            }
        }

        return $current;
    }

    public function maxWeeklyHoursOn(CarbonInterface $date): string
    {
        $stage = $this->stageOn($date);

        return $stage === null ? $this->baselineWeeklyHours : Decimal::min($stage->maxWeeklyHours, $this->baselineWeeklyHours);
    }
}
