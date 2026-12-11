<?php

namespace App\Domain\Report\Data;

use App\Enums\TaxRegime;

/** Everything the deterministic recommendation looks at (no AI). */
final readonly class RecommendationInput
{
    /**
     * @param  list<string>  $missingFields  contract fields the analysis lacked (materials_share, iss_rate, tax_regime, …)
     * @param  list<string>  $missingMessages  the analysis' own description of what is missing
     * @param  list<array{from: string, hours: string}>  $laborStages
     */
    public function __construct(
        public string $publicBodyName,
        public bool $hasAnalysis,
        public ?TaxRegime $taxRegime,
        public ?ScenarioOutcome $principal,
        public ?ScenarioOutcome $alternative,
        public ?string $baseValue = null,
        /** How the base reads in a sentence ("saldo estimado a partir de 01/01/2027"). */
        public string $baseValueSource = 'saldo a executar',
        public ?string $materialsShare = null,
        /** Y-m-d */
        public ?string $endsOn = null,
        public bool $hasLabor = false,
        /** Labor increase of the 42h stage, % of the price in the current regime. */
        public ?string $laborIncreasePercent = null,
        public bool $taxRiskOnContractor = false,
        public array $missingFields = [],
        public array $missingMessages = [],
        /** Alert on how the base was estimated (pro rata by days, no end of the term). */
        public ?string $balanceAlert = null,
        /** Some tax parameter used is not in force yet (pending enactment or estimate). */
        public bool $parametersPending = false,
        /** Workweek stages in force during the term: list<array{from: string, hours: string}>. */
        public array $laborStages = [],
        /** The contract has labor, but the workweek does not apply (MEI/Simples without an employee informed): why. */
        public ?string $workweekGap = null,
        /** Workweek alerts to repeat in the recommendation (e.g. "no employee" in dedicated labor). */
        public array $workweekWarnings = [],
    ) {}
}
