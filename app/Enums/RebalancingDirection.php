<?php

namespace App\Enums;

/**
 * Which way the tax rebalancing goes (LC 214/2025, arts. 375 e 376).
 */
enum RebalancingDirection: string
{
    case OfficialReduction = 'reducao_de_oficio';
    case ContractorRequest = 'pedido_da_contratada';
    case Neutral = 'neutro';

    public function label(): string
    {
        return match ($this) {
            self::OfficialReduction => 'Redução de ofício',
            self::ContractorRequest => 'Pedido da contratada',
            self::Neutral => 'Neutro',
        };
    }

    public function legalBasis(): string
    {
        return match ($this) {
            self::OfficialReduction => 'Redução da carga: reequilíbrio de ofício pela Administração (LC 214/2025, art. 375).',
            self::ContractorRequest => 'Aumento da carga: reequilíbrio mediante pedido da contratada (LC 214/2025, art. 376).',
            self::Neutral => 'Variação dentro da margem de neutralidade: sem reequilíbrio tributário.',
        };
    }
}
