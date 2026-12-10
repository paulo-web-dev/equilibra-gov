<?php

namespace App\Tenancy\Exceptions;

use LogicException;

/**
 * Thrown when code tries to create a record for another tenant, or to move a
 * record between tenants.
 */
final class CrossTenantViolationException extends LogicException
{
    public static function onCreate(string $model, int|string $given, int $current): self
    {
        return new self("Tentativa de criar [{$model}] para o tenant {$given} estando no contexto do tenant {$current}.");
    }

    public static function onReassign(string $model): self
    {
        return new self("O tenant_id de [{$model}] é imutável.");
    }
}
