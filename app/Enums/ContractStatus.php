<?php

namespace App\Enums;

/**
 * Review state of a contract. Contracts created from an AI extraction start as
 * drafts; the engine only runs on contracts a person has reviewed.
 */
enum ContractStatus: string
{
    case Draft = 'rascunho';
    case Reviewed = 'conferido';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho (aguardando conferência)',
            self::Reviewed => 'Conferido',
        };
    }
}
