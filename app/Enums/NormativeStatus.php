<?php

namespace App\Enums;

/**
 * Legal standing of the source behind a tax parameter. Reports must surface
 * anything that is not {@see self::InForce}.
 */
enum NormativeStatus: string
{
    case InForce = 'vigente';
    case PendingEnactment = 'pendente_promulgacao';
    case Estimate = 'estimativa';

    public function label(): string
    {
        return match ($this) {
            self::InForce => 'Vigente',
            self::PendingEnactment => 'Pendente de promulgação',
            self::Estimate => 'Estimativa',
        };
    }
}
