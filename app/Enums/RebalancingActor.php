<?php

namespace App\Enums;

/**
 * Who has to act on the tax rebalancing of a contract (LC 214/2025, arts. 375
 * e 376), as the report and the portfolio show it.
 */
enum RebalancingActor: string
{
    /** Tax burden falls: the public body reviews the price de ofício (art. 375). */
    case PublicBody = 'orgao_de_oficio';

    /** Tax burden rises: the contractor may request it (art. 376). */
    case Contractor = 'contratada_pede';

    case Nobody = 'ninguem';

    /** Not enough data to say. */
    case Undetermined = 'a_definir';

    public function label(): string
    {
        return match ($this) {
            self::PublicBody => 'Órgão, de ofício',
            self::Contractor => 'Contratada, mediante pedido',
            self::Nobody => 'Ninguém',
            self::Undetermined => 'A definir (faltam dados)',
        };
    }
}
