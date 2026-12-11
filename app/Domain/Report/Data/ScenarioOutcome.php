<?php

namespace App\Domain\Report\Data;

use App\Enums\RebalancingDirection;
use App\Enums\TaxScenario;

/** The part of one stored analysis (scenario × year) the recommendation reads. */
final readonly class ScenarioOutcome
{
    /**
     * @param  list<string>  $blockingCodes  codes of the "impeditivo" alerts
     */
    public function __construct(
        public TaxScenario $scenario,
        public int $year,
        public bool $calculable,
        /** False: proposal after LC 214/2025 — numbers are only a reference. */
        public ?bool $applicable = null,
        public ?RebalancingDirection $direction = null,
        public ?string $taxVariationPercent = null,
        public ?string $taxVariationAmount = null,
        public ?string $materialsBreakEven = null,
        public array $blockingCodes = [],
    ) {}
}
