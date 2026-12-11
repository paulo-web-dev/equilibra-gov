<?php

namespace App\Providers;

use App\Domain\Rebalancing\Data\LegacyTaxRates;
use App\Domain\Rebalancing\Data\RebalancingRules;
use App\Domain\Rebalancing\RebalancingCalculator;
use App\Domain\Workweek\Data\WorkweekRules;
use App\Domain\Workweek\WorkweekSimulator;
use App\Services\ImpactSimulator;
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

        // The pure calculation engine gets its legal parameters from config/equilibra.php.
        $this->app->bind(RebalancingCalculator::class, fn ($app) => new RebalancingCalculator(
            LegacyTaxRates::fromConfig($app['config']['equilibra.legacy_taxes']),
            RebalancingRules::fromConfig($app['config']['equilibra.rebalancing']),
        ));

        $this->app->bind(WorkweekSimulator::class, fn ($app) => new WorkweekSimulator(
            WorkweekRules::fromConfig($app['config']['equilibra.workweek']),
        ));

        $this->app->bind(ImpactSimulator::class, fn ($app) => new ImpactSimulator(
            $app->make(RebalancingCalculator::class),
            $app->make(WorkweekSimulator::class),
            (bool) $app['config']['equilibra.rebalancing.default_iss_includes_ibs_cbs'],
        ));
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
