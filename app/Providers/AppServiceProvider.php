<?php

namespace App\Providers;

use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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

        // Token issuance: per e-mail + IP, against password guessing.
        RateLimiter::for('auth-token', fn (Request $request) => Limit::perMinute(5)
            ->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));
    }
}
