<?php

use App\Enums\TaxRegime;
use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Contracts\ContractAnalyzer;
use App\Services\Contracts\ContractReview;
use App\Services\Contracts\DocumentIntake;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakeContractExtractor;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Authenticates a user of the given (or a new) tenant through Sanctum and
 * sets the tenant context, so factories create data for that tenant.
 */
function actingAsTenantUser(?Tenant $tenant = null): User
{
    $user = User::factory()->for($tenant ?? Tenant::factory())->create();

    Sanctum::actingAs($user);
    app(TenantContext::class)->set($user->tenant_id);

    return $user;
}

/* Web interface helpers (session guard), shared by tests/Feature/Web. */

/** Signs in through the session guard, as the browser does. */
function signIn(?User $user = null): User
{
    $user ??= test()->user;
    test()->actingAs($user, 'web');

    return $user;
}

/** A reviewed and analyzed contract of the current tenant (reference cleaning case). */
function webAnalyzedContract(Tenant $tenant, string $number = '015/2024'): Contract
{
    return app(TenantContext::class)->runAs($tenant, function () use ($number) {
        $contract = Contract::factory()->dedicatedLabor()->for(Supplier::factory()->regime(TaxRegime::RealProfit))->create([
            'number' => $number,
            'object' => 'Serviços contínuos de limpeza e conservação',
            'total_value' => '3000000.00',
            'monthly_value' => '83333.33',
            'starts_on' => '2025-01-01',
            'ends_on' => '2027-12-31',
            'proposal_date' => '2024-06-10',
            'iss_rate' => '5.0000',
            'materials_share' => '10.0000',
            'labor_share' => '75.0000',
            'cct_weekly_hours' => '44.00',
            'cct_monthly_divisor' => '220.00',
        ]);
        app(ContractAnalyzer::class)->run($contract);

        return $contract;
    });
}

/* Administration in two levels, shared by tests/Feature/Platform. */

/** A draft of the tenant, extracted from an upload by the fake extractor (queue is synchronous). */
function platformDraft(Tenant $tenant, User $uploader, string $marker = 'rascunho'): Contract
{
    return app(TenantContext::class)->runAs($tenant, function () use ($uploader, $marker) {
        $document = app(DocumentIntake::class)->receive(FakeContractExtractor::upload($marker, "{$marker}.pdf"), null, $uploader);

        return $document->refresh()->contract;
    });
}

/** Confirms every field of a draft (so it can be marked as reviewed). */
function platformConfirmFields(Contract $contract, User $user): void
{
    app(TenantContext::class)->runAs($contract->tenant_id, function () use ($contract, $user) {
        foreach ($contract->extractedFields()->whereNull('reviewed_at')->get() as $field) {
            app(ContractReview::class)->reviewField($field->setRelation('contract', $contract), $user, false);
        }
    });
}
/*
| Business module helpers: analyzed contracts of a company, one per verdict
| (same figures as the DemoCompanySeeder and the reference values).
*/

/** Lucro real, 10% materials, 75% labor (reference cleaning): the public body can reduce ex officio. */
function businessReductionContract(Tenant $company, string $number = 'EMP-RED/2024'): Contract
{
    return businessContract($company, $number, TaxRegime::RealProfit, [
        'materials_share' => '10.0000',
        'labor_share' => '75.0000',
        'contracting_party_name' => 'Câmara Municipal de Lago Claro',
        'employee_count' => 20,
        'has_employee' => true,
    ]);
}

/** Lucro real with the revenue of the contract in the cumulative regime, no materials: right to ask. */
function businessIncreaseContract(Tenant $company, string $number = 'EMP-AUM/2024'): Contract
{
    return businessContract($company, $number, TaxRegime::RealProfit, [
        'materials_share' => '0.0000',
        'labor_share' => '80.0000',
        'contracting_party_name' => 'Prefeitura Municipal de Vale Verde',
        'real_profit_cumulative_revenue' => true,
        'employee_count' => 12,
        'has_employee' => true,
    ]);
}

/** @param array<string, mixed> $attributes */
function businessContract(Tenant $company, string $number, TaxRegime $regime, array $attributes): Contract
{
    return app(TenantContext::class)->runAs($company, function () use ($number, $regime, $attributes) {
        $contract = Contract::factory()->dedicatedLabor()->for(Supplier::factory()->regime($regime))->create([
            'number' => $number,
            'object' => 'Serviços contínuos de limpeza e conservação',
            'total_value' => '3000000.00',
            'monthly_value' => '83333.33',
            'starts_on' => '2025-01-01',
            'ends_on' => '2027-12-31',
            'proposal_date' => '2024-06-10',
            'iss_rate' => '5.0000',
            'cct_weekly_hours' => '44.00',
            'cct_monthly_divisor' => '220.00',
            ...$attributes,
        ]);
        app(ContractAnalyzer::class)->run($contract);

        return $contract;
    });
}
