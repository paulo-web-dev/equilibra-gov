<?php

namespace App\Domain\Rebalancing\Exceptions;

use App\Enums\TaxScenario;
use RuntimeException;

/** No IBS/CBS parameters for the requested year/scenario: the engine never guesses a rate. */
final class MissingTaxParameters extends RuntimeException
{
    public static function for(int $year, TaxScenario $scenario): self
    {
        return new self(sprintf(
            'Não há parâmetros tributários de %d no %s. Cadastre a vigência em parametros_tributarios antes de simular este ano.',
            $year,
            mb_strtolower($scenario->label()),
        ));
    }
}
