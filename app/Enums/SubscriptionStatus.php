<?php

namespace App\Enums;

/**
 * Situation of a client's subscription. Suspended or expired = read only.
 * "vencido" is also reached by date: an active or trial subscription whose
 * end date has passed (see Tenant::subscriptionStatus()).
 */
enum SubscriptionStatus: string
{
    case Active = 'ativo';
    case Trial = 'em_teste';
    case Suspended = 'suspenso';
    case Expired = 'vencido';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Ativo',
            self::Trial => 'Em teste',
            self::Suspended => 'Suspenso',
            self::Expired => 'Vencido',
        };
    }

    public function isReadOnly(): bool
    {
        return $this === self::Suspended || $this === self::Expired;
    }
}
