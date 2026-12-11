<?php

namespace App\Enums;

/** How confident the extraction is about a field value. */
enum Confidence: string
{
    case High = 'alta';
    case Medium = 'media';
    case Low = 'baixa';

    public function label(): string
    {
        return match ($this) {
            self::High => 'Alta',
            self::Medium => 'Média',
            self::Low => 'Baixa',
        };
    }
}
