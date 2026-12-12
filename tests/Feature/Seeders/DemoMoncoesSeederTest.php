<?php

use App\Enums\ContractCategory;
use App\Enums\ContractStatus;
use App\Enums\SubscriptionPlan;
use App\Enums\TaxRegime;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Reports\ContractReportBuilder;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoMoncoesSeeder;
use Database\Seeders\PlatformAdminSeeder;

it('seeds the Prefeitura and the Câmara de Monções with three reviewed, analyzed contracts (idempotent)', function () {
    $this->seed(DemoMoncoesSeeder::class);
    $this->seed(DemoMoncoesSeeder::class); // second run changes nothing

    $cityHall = Tenant::where('cnpj', '59854927000131')->sole();
    $council = Tenant::where('cnpj', '51345890000104')->sole();

    expect($cityHall->legal_name)->toBe('Prefeitura Municipal de Monções')
        ->and($council->legal_name)->toBe('Câmara Municipal de Monções')
        ->and([$cityHall->ibge_city_code, $cityHall->city, $cityHall->state->value])->toBe(['3531001', 'Monções', 'SP'])
        ->and(Contract::withoutGlobalScopes()->count())->toBe(3);

    $recommendation = function (Tenant $tenant, string $number): array {
        return app(TenantContext::class)->runAs($tenant, function () use ($number) {
            $contract = Contract::where('number', $number)->sole();
            expect($contract->status)->toBe(ContractStatus::Reviewed)
                ->and($contract->analyses()->distinct()->count('run_uuid'))->toBe(1);

            return app(ContractReportBuilder::class)->build($contract)['recommendation'];
        });
    };

    // Câmara: MEI cleaning, R$ 2.000/month, the CNPJ given; no reform effect.
    app(TenantContext::class)->runAs($council, function () {
        $contract = Contract::where('number', '03/2026')->with('supplier')->sole();
        // Values read from the signed contract (pages cited in the seeder).
        expect($contract->monthly_value)->toBe('2000.00')
            ->and($contract->total_value)->toBe('24000.00')
            ->and([$contract->signed_on->format('Y-m-d'), $contract->starts_on->format('Y-m-d'), $contract->ends_on->format('Y-m-d')])->toBe(['2026-01-16', '2026-01-16', '2027-01-15'])
            ->and($contract->proposal_date)->toBeNull()
            ->and($contract->object)->toStartWith('Prestação de serviços de limpeza, conservação e higienização nas dependências da Câmara Municipal')
            ->and($contract->category)->toBe(ContractCategory::DedicatedLaborService)
            ->and($contract->tax_risk_assigned_to_contractor)->toBeTrue()
            ->and($contract->supplier->cnpj)->toBe('55988060000156')
            ->and($contract->supplier->tax_regime)->toBe(TaxRegime::Mei);
    });
    expect($recommendation($council, '03/2026')['category'])->toBe('sem_efeito');

    // MEI: no tax rebalancing; dedicated labor (cleaning), but no employee informed: no workweek.
    $workweek = app(TenantContext::class)->runAs($council, fn () => app(ContractReportBuilder::class)->build(Contract::where('number', '03/2026')->sole())['workweek']);
    expect($workweek['has_employee'])->toBeNull()
        ->and($workweek['stages'])->toBe([])
        ->and($workweek['not_applicable'])->toStartWith('Jornada não se aplica sem empregado. Contratada MEI, e o contrato não informa');

    // Prefeitura: the two fictitious ones, marked as such.
    app(TenantContext::class)->runAs($cityHall, function () {
        expect(Contract::pluck('object')->every(fn ($o) => str_contains($o, 'FICTÍCIO DE DEMONSTRAÇÃO')))->toBeTrue()
            ->and(Contract::with('supplier')->get()->map(fn ($c) => $c->supplier->tax_regime)->all())
            ->toEqualCanonicalizing([TaxRegime::RealProfit, TaxRegime::PresumedProfit]);
    });
    expect($recommendation($cityHall, 'DEMO-01/2025')['category'])->toBe('reduzir_de_oficio')
        // lucro presumido with 50% materials: above the break-even point, so a reduction
        ->and($recommendation($cityHall, 'DEMO-02/2025')['category'])->toBe('reduzir_de_oficio')
        ->and(Analysis::withoutGlobalScopes()->distinct()->count('run_uuid'))->toBe(3);
});

it('seeds the platform super admin and the Monções profiles, each signing in to its place', function () {
    $this->seed(DemoMoncoesSeeder::class);
    $this->seed(DemoMoncoesSeeder::class);

    $council = Tenant::where('cnpj', '51345890000104')->sole();
    $cityHall = Tenant::where('cnpj', '59854927000131')->sole();
    $profiles = fn (Tenant $t) => $t->users()->orderBy('email')->get()->mapWithKeys(fn (User $u) => [$u->email => $u->role->value])->all();

    expect($profiles($council))->toBe([
        'analista.camara@moncoes.demo.test' => 'analista',
        'gestor.camara@moncoes.demo.test' => 'gestor',
        'leitor.camara@moncoes.demo.test' => 'leitor',
    ])->and($profiles($cityHall))->toBe([
        'analista.prefeitura@moncoes.demo.test' => 'analista',
        'gestor.prefeitura@moncoes.demo.test' => 'gestor',
    ])->and($council->plan)->toBe(SubscriptionPlan::CityCouncil)
        ->and($council->max_users)->toBe(4)
        ->and($cityHall->plan)->toBe(SubscriptionPlan::UpTo10k);

    $admin = User::where('email', PlatformAdminSeeder::EMAIL)->sole();
    expect($admin->isSuperAdmin())->toBeTrue()->and($admin->tenant_id)->toBeNull();

    $this->post('/entrar', ['email' => PlatformAdminSeeder::EMAIL, 'password' => 'password'])->assertRedirect('/admin');
    $this->post('/sair');
    $this->post('/entrar', ['email' => 'leitor.camara@moncoes.demo.test', 'password' => 'password'])->assertRedirect('/');
    $this->get('/')->assertOk()->assertSee('Câmara Municipal de Monções')->assertSee('Leitor');
});
