<?php

namespace App\Domain\Enrichment\Data;

use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Enums\TaxRegime;

/**
 * What the registry allows us to say about the tax regime.
 *
 * - $regime set: the Receita confirms Simples Nacional or MEI.
 * - $regime null and $notSimples: not in the Simples — lucro presumido or real,
 *   which the registry does not tell apart; the user chooses.
 * - $regime null and not $notSimples: the registry did not inform the option.
 */
final readonly class RegimeDecision
{
    /** @param list<RebalancingAlert> $alerts */
    public function __construct(
        public ?TaxRegime $regime,
        public bool $notSimples,
        /** Why, in pt-BR, for the field's source detail. */
        public string $basis,
        public array $alerts,
    ) {}
}
