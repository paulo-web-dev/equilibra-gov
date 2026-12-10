<?php

namespace App\Tenancy;

use App\Http\Middleware\SetCurrentTenant;
use App\Models\Tenant;
use App\Tenancy\Exceptions\TenantNotResolvedException;

/**
 * Holds the tenant of the current request/job. Registered as a scoped
 * singleton, so it is reset between requests and queued jobs.
 *
 * HTTP: set by {@see SetCurrentTenant} from the
 * authenticated user. Jobs/commands: wrap the work in {@see self::runAs()}.
 */
final class TenantContext
{
    private ?int $tenantId = null;

    public function set(Tenant|int $tenant): void
    {
        $this->tenantId = $tenant instanceof Tenant ? $tenant->getKey() : $tenant;
    }

    public function forget(): void
    {
        $this->tenantId = null;
    }

    public function has(): bool
    {
        return $this->tenantId !== null;
    }

    public function id(): ?int
    {
        return $this->tenantId;
    }

    public function idOrFail(string $for = 'dado de tenant'): int
    {
        return $this->tenantId ?? throw TenantNotResolvedException::forModel($for);
    }

    /**
     * Runs the callback as the given tenant and restores the previous context.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAs(Tenant|int $tenant, callable $callback): mixed
    {
        $previous = $this->tenantId;
        $this->set($tenant);

        try {
            return $callback();
        } finally {
            $this->tenantId = $previous;
        }
    }
}
