<?php

namespace App\Enums;

/** Esfera de governo of a public-body client. */
enum GovernmentSphere: string
{
    case Municipal = 'municipal';
    case State = 'estadual';
    case Federal = 'federal';

    public function label(): string
    {
        return match ($this) {
            self::Municipal => 'Municipal',
            self::State => 'Estadual',
            self::Federal => 'Federal',
        };
    }
}
