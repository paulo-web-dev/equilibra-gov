<?php

namespace App\Tenancy\Exceptions;

use LogicException;

/**
 * Thrown when tenant-scoped data is read or written without a current tenant.
 * The scope fails closed: no tenant means no data, loudly, instead of "all data".
 */
final class TenantNotResolvedException extends LogicException
{
    public static function forModel(string $model): self
    {
        return new self("Nenhum tenant definido no contexto ao acessar [{$model}].");
    }
}
