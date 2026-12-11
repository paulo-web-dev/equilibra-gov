<?php

namespace App\Enums;

/**
 * Object category of a public contract, following the vocabulary of
 * Lei 14.133/2021 (art. 6º).
 */
enum ContractCategory: string
{
    case Purchase = 'compra';
    case Service = 'servico';
    case DedicatedLaborService = 'servico_dedicacao_exclusiva';
    case Engineering = 'obra_servico_engenharia';
    case Lease = 'locacao';
    case Other = 'outro';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Compra',
            self::Service => 'Serviço',
            self::DedicatedLaborService => 'Serviço contínuo com dedicação exclusiva de mão de obra',
            self::Engineering => 'Obra ou serviço de engenharia',
            self::Lease => 'Locação',
            self::Other => 'Outro',
        };
    }

    /** Labor cost is part of the price: subject to the 6x1 analysis (EC 141/2026). */
    public function hasDedicatedLabor(): bool
    {
        return $this === self::DedicatedLaborService;
    }
}
