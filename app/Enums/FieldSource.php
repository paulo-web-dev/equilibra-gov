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
    case RegistryEcf = 'receita_ecf';
    case Bdi = 'bdi';
    case Ibge = 'ibge';
    case User = 'usuario';

    public function label(): string
    {
        return match ($this) {
            self::Ai => 'IA (leitura do documento)',
            self::Registry => 'Receita Federal (via BrasilAPI)',
            self::RegistryEcf => 'Receita Federal — ECF (via BrasilAPI)',
            self::Bdi => 'Sugerido pelo BDI do contrato',
            self::Ibge => 'IBGE',
            self::User => 'Usuário',
        };
    }

    /** Confidence of a value that comes from this source (null: the AI's own, or the user's). */
    public function confidence(): ?Confidence
    {
        return match ($this) {
            self::Registry, self::Ibge => Confidence::High,
            self::Bdi => Confidence::Medium,
            self::RegistryEcf => Confidence::Low,
            self::Ai, self::User => null,
        };
    }

    public function isAutomatic(): bool
    {
        return $this !== self::User;
    }
}
