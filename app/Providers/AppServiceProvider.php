<?php

namespace App\Providers;

use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: one instance per request / queued job, reset in between.
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        // Outside production: fail on lazy loading, missing attributes and
        // silently discarded (non-fillable) attributes.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
