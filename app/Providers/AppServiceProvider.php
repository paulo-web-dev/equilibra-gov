<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Domain\Balance\BalanceEstimator;
use App\Domain\Claims\ClaimDeadlines;
use App\Domain\Enrichment\CompanyRegistry;
use App\Domain\Extraction\ClaudeContractExtractor;
use App\Domain\Extraction\ClaudeDocumentTriage;
use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\DocumentTriage;
use App\Domain\Extraction\ExtractionBatch;
use App\Domain\Extraction\ExtractionTokenCounter;
use App\Domain\Rebalancing\Data\LegacyTaxRates;
use App\Domain\Rebalancing\Data\RebalancingRules;
use App\Domain\Rebalancing\RebalancingCalculator;
use App\Domain\Report\Data\ReportRules;
use App\Domain\Report\RecommendationEngine;
use App\Domain\Workweek\Data\WorkweekRules;
use App\Domain\Workweek\WorkweekSimulator;
use App\Services\Contracts\ContractAnalyzer;
use App\Services\Contracts\DocumentIntake;
use App\Services\Enrichment\BrasilApiCompanyRegistry;
use App\Services\Extraction\DocumentScreener;
use App\Services\ImpactSimulator;
use App\Services\Platform\PlanUsage;
use App\Services\Reports\ContractReportBuilder;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Factory as HttpFactory;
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

        $this->app->bind(ContractAnalyzer::class, fn ($app) => new ContractAnalyzer(
            $app->make(ImpactSimulator::class),
            (int) $app['config']['equilibra.analysis.first_year'],
            (int) $app['config']['equilibra.analysis.last_year'],
            $app->make(BalanceEstimator::class),
        ));

        $this->app->bind(BalanceEstimator::class, fn ($app) => new BalanceEstimator(
            (string) $app['config']['equilibra.report.reform_start'],
        ));

        $this->app->bind(RecommendationEngine::class, fn ($app) => new RecommendationEngine(
            ReportRules::fromConfig($app['config']['equilibra.report'], $app['config']['equilibra.rebalancing']),
        ));

        $this->app->bind(ClaimDeadlines::class, fn ($app) => new ClaimDeadlines(
            reformStart: $app['config']['equilibra.report.reform_start'],
            decisionDays: (int) $app['config']['equilibra.claims.decision_days'],
            laborAmendmentDeadline: $app['config']['equilibra.report.labor_amendment_deadline'],
            laborAmendmentSource: $app['config']['equilibra.report.labor_amendment_source'],
            decisionSource: $app['config']['equilibra.claims.decision_source'],
            appealWorkingDays: (int) $app['config']['equilibra.claims.appeal_working_days'],
            appealSource: $app['config']['equilibra.claims.appeal_source'],
            estimateLabel: $app['config']['equilibra.claims.estimate_label'],
        ));

        $this->app->bind(ContractReportBuilder::class, fn ($app) => new ContractReportBuilder(
            $app->make(RecommendationEngine::class),
            $app->make(WorkweekSimulator::class),
            $app->make(BalanceEstimator::class),
            WorkweekRules::fromConfig($app['config']['equilibra.workweek']),
            $app['config']['equilibra'],
        ));

        $this->app->bind(DocumentIntake::class, fn ($app) => new DocumentIntake(
            $app['config']['equilibra.extraction.disk'],
            $app['config']['equilibra.extraction.queue'],
            $app->make(PlanUsage::class),
        ));

        $this->app->bind(CompanyRegistry::class, fn ($app) => new BrasilApiCompanyRegistry(
            $app->make(HttpFactory::class),
            $app->make('cache')->store(),
            $app['config']['equilibra.enrichment.cnpj.url'],
            $app['config']['equilibra.enrichment.cnpj.timeout'],
            $app['config']['equilibra.enrichment.cnpj.connect_timeout'],
            $app['config']['equilibra.enrichment.cnpj.cache_days'],
        ));

        // Built lazily: the API client is only created when an extraction runs.
        $this->app->bind(ClaudeContractExtractor::class, function ($app) {
            $config = $app['config']['equilibra.extraction'];

            return new ClaudeContractExtractor(
                client: new AnthropicClient(apiKey: $config['api_key'] ?: null),
                model: $config['model'],
                maxTokens: $config['max_tokens'],
                effort: $config['effort'] ?: null,
                serverSideFallback: $config['server_side_fallback'],
            );
        });
        $this->app->bind(ContractExtractor::class, ClaudeContractExtractor::class);
        $this->app->bind(ExtractionBatch::class, ClaudeContractExtractor::class);
        $this->app->bind(ExtractionTokenCounter::class, ClaudeContractExtractor::class);

        $this->app->bind(DocumentTriage::class, function ($app) {
            $config = $app['config']['equilibra.triage'];

            return new ClaudeDocumentTriage(
                client: new AnthropicClient(apiKey: $app['config']['equilibra.extraction.api_key'] ?: null),
                model: $config['model'],
                maxTokens: $config['max_tokens'],
                effort: $config['effort'] ?: null,
            );
        });

        $this->app->bind(DocumentScreener::class, fn ($app) => new DocumentScreener(
            triage: $app->make(DocumentTriage::class),
            enabled: (bool) $app['config']['equilibra.triage.enabled'],
            maxTextBytes: $app['config']['equilibra.triage.max_text_mb'] * 1024 * 1024,
            minTextChars: $app['config']['equilibra.triage.min_text_chars'],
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
