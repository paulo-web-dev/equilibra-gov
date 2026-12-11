<?php

namespace App\Domain\Workweek\Data;

use Carbon\CarbonImmutable;

/** From `from` on, the constitutional weekly limit is `maxWeeklyHours`. */
final readonly class WorkweekStage
{
    public function __construct(
        public CarbonImmutable $from,
        public string $maxWeeklyHours,
        public string $legalSource,
    ) {}
}
