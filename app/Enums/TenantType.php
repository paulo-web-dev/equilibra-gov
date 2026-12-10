<?php

namespace App\Enums;

/**
 * Kind of organization that owns a tenant.
 *
 * Persisted values are Portuguese domain vocabulary (they show up in the API);
 * case names are English, like the rest of the code.
 */
enum TenantType: string
{
    case PublicBody = 'orgao_publico';
    case Company = 'empresa';

    public function label(): string
    {
        return match ($this) {
            self::PublicBody => 'Órgão público',
            self::Company => 'Empresa',
        };
    }
}
