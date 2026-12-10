<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Tenancy\Exceptions\CrossTenantViolationException;
use App\Tenancy\Exceptions\TenantNotResolvedException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mandatory on every business model. Adds the tenant global scope, fills
 * tenant_id on create and forbids moving a record to another tenant.
 *
 * The only sanctioned bypass is explicit and grep-able:
 * Model::withoutGlobalScope(TenantScope::class) — for system/platform tasks only.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);
            $given = $model->getAttribute('tenant_id');

            if ($context->has()) {
                if ($given === null) {
                    $model->setAttribute('tenant_id', $context->id());
                } elseif ((int) $given !== $context->id()) {
                    throw CrossTenantViolationException::onCreate($model::class, $given, $context->id());
                }

                return;
            }

            // No context (seeders, platform tasks): tenant_id must be explicit.
            if ($given === null) {
                throw TenantNotResolvedException::forModel($model::class);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw CrossTenantViolationException::onReassign($model::class);
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
