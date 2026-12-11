<?php

use App\Enums\ContractStatus;
use App\Enums\TaxRegime;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\Tenant;
use App\Services\Reports\ContractReportBuilder;
use App\Tenancy\TenantContext;
use Database\Seeders\DemoMoncoesSeeder;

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
        expect($contract->monthly_value)->toBe('2000.00')
            ->and($contract->supplier->cnpj)->toBe('55988060000156')
            ->and($contract->supplier->tax_regime)->toBe(TaxRegime::Mei);
    });
    expect($recommendation($council, '03/2026')['category'])->toBe('sem_efeito');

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
