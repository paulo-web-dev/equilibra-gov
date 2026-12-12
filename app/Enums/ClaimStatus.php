<?php

namespace App\Enums;

/**
 * Follow-up of a company's filing before the public body.
 */
enum ClaimStatus: string
{
    case ToFile = 'a_protocolar';
    case Filed = 'protocolado';
    case UnderReview = 'em_analise';
    case Granted = 'deferido';
    case Denied = 'indeferido';

    public function label(): string
    {
        return match ($this) {
            self::ToFile => 'A protocolar',
            self::Filed => 'Protocolado',
            self::UnderReview => 'Em análise',
            self::Granted => 'Deferido',
            self::Denied => 'Indeferido',
        };
    }

    /** Badge tone (design tokens: neutral, info, warn, ok, bad). */
    public function tone(): string
    {
        return match ($this) {
            self::ToFile => 'warn',
            self::Filed, self::UnderReview => 'info',
            self::Granted => 'ok',
            self::Denied => 'bad',
        };
    }

    public function isFiled(): bool
    {
        return $this !== self::ToFile;
    }

    public function isDecided(): bool
    {
        return $this === self::Granted || $this === self::Denied;
    }
}
