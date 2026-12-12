<?php

use App\Enums\ClaimStatus;
use App\Enums\SubscriptionPlan;
use App\Enums\TaxRegime;
use App\Enums\TenantType;
use App\Enums\UserRole;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\ContractorClaim;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Reports\ContractReportBuilder;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoCompanySeeder;

it('seeds the fictitious cleaning company with one contract per verdict and a filed request (idempotent)', function () {
    $this->seed(DemoCompanySeeder::class);
    $this->seed(DemoCompanySeeder::class); // second run changes nothing

    $company = Tenant::where('cnpj', DemoCompanySeeder::cnpj(DemoCompanySeeder::COMPANY_BASE))->sole();
    expect($company->type)->toBe(TenantType::Company)
        ->and($company->tax_regime)->toBe(TaxRegime::RealProfit)
        ->and($company->plan)->toBe(SubscriptionPlan::CompanyPro)
        ->and($company->cnae_code)->toBe('8121400')
        ->and(User::where('tenant_id', $company->id)->pluck('role', 'email')->map->value->all())->toBe([
            DemoCompanySeeder::MANAGER_EMAIL => UserRole::Manager->value,
            DemoCompanySeeder::ANALYST_EMAIL => UserRole::Analyst->value,
        ]);

    app(TenantContext::class)->runAs($company, function () {
        $verdicts = Contract::query()->orderBy('number')->get()->mapWithKeys(fn (Contract $c) => [
            $c->number => app(ContractReportBuilder::class)->build($c)['recommendation']['category'],
        ])->all();

        expect($verdicts)->toBe([
            'DEMO-EMP-01/2024' => 'aguardar_pedido',
            'DEMO-EMP-02/2024' => 'reduzir_de_oficio',
            'DEMO-EMP-03/2025' => 'sem_efeito',
        ]);
        // One analysis run per contract, even after the second seeding.
        expect(Analysis::query()->distinct()->count('run_uuid'))->toBe(3);
        expect(Contract::query()->pluck('object')->every(fn ($o) => str_contains($o, 'CONTRATO FICTÍCIO DE DEMONSTRAÇÃO')))->toBeTrue();

        $claim = ContractorClaim::query()->sole();
        expect($claim->status)->toBe(ClaimStatus::Filed)
            ->and($claim->protocol_number)->toBe('DEMO-2026/004571')
            ->and($claim->filed_on->toDateString())->toBe('2026-12-01')
            ->and($claim->fields['proofs_done'])->toHaveCount(3);
    });

    // The gestor signs in and lands on the company dashboard.
    signIn(User::where('email', DemoCompanySeeder::MANAGER_EMAIL)->sole());
    $this->get('/')->assertOk()->assertSee('Valor a pleitear')->assertSee('DEMO-2026/004571');
});
