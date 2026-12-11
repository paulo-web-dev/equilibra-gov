<?php

namespace App\Enums;

/**
 * Where the current value of an extracted field came from. Recorded on the
 * field and on every audit entry.
 */
enum FieldSource: string
{
    case Ai = 'ia';
    case Registry = 'receita';
    case Ibge = 'ibge';
    case User = 'usuario';

    public function label(): string
    {
        return match ($this) {
            self::Ai => 'IA (leitura do documento)',
            self::Registry => 'Receita Federal (via BrasilAPI)',
            self::Ibge => 'IBGE',
            self::User => 'Usuário',
        };
    }

    public function isAutomatic(): bool
    {
        return $this !== self::User;
    }
}
