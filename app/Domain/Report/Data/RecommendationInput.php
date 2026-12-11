<?php

namespace App\Domain\Report\Data;

use App\Enums\TaxRegime;

/** Everything the deterministic recommendation looks at (no AI). */
final readonly class RecommendationInput
{
    /**
     * @param  list<string>  $missingFields  contract fields the analysis lacked (materials_share, iss_rate, tax_regime, …)
     * @param  list<string>  $missingMessages  the analysis' own description of what is missing
     */
    public function __construct(
        public string $publicBodyName,
        public bool $hasAnalysis,
        public ?TaxRegime $taxRegime,
        public ?ScenarioOutcome $principal,
        public ?ScenarioOutcome $alternative,
        public ?string $baseValue = null,
        /** "saldo a executar" or "valor global". */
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
    ) {}
}
