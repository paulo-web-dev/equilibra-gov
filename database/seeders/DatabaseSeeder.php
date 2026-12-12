<?php

namespace Database\Seeders;

use App\Enums\BrazilianState;
use App\Enums\ContractCategory;
use App\Enums\GovernmentSphere;
use App\Enums\PublicBodySubtype;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Enums\TaxRegime;
use App\Enums\TenantType;
use App\Enums\UserRole;
use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Contracts\ContractAnalyzer;
use App\Support\Cnpj;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Model events stay ON (no WithoutModelEvents): tenancy and validation hooks
 * must run while seeding too.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([TaxParameterSeeder::class, MunicipalitySeeder::class]);

        if (app()->environment('local')) {
            $this->seedDemoTenant();
        }
    }

    /** Fictitious public bodies for local development (a city hall and a city council). */
    private function seedDemoTenant(): void
    {
        // Platform super admin (no tenant): clients, plans, global parameters.
        $this->call(PlatformAdminSeeder::class);
        // The former "admin" lived in the demo city hall: replaced by the super admin above.
        User::query()->where('email', 'admin@equilibra.gov.test')->whereNull('deactivated_at')->update(['deactivated_at' => now()]);

        $cityHall = $this->demoTenant('123456780001', PublicBodySubtype::CityHall, 'Prefeitura Municipal de Exemplo (demonstração)', 'demo@equilibra.gov.test');
        app(TenantContext::class)->runAs($cityHall, fn () => $this->seedDemoContracts());

        $council = $this->demoTenant('987654320001', PublicBodySubtype::CityCouncil, 'Câmara Municipal de Exemplo (demonstração)', 'demo-camara@equilibra.gov.test');
        app(TenantContext::class)->runAs($council, fn () => $this->seedCouncilContracts());

        // Business module: a fictitious cleaning company (contractor's view).
        $this->call(DemoCompanySeeder::class);
    }

    private function demoTenant(string $base, PublicBodySubtype $subtype, string $name, string $email): Tenant
    {
        $tenant = Tenant::updateOrCreate(
            ['cnpj' => $base.Cnpj::checkDigits($base)],
            ['type' => TenantType::PublicBody, 'subtype' => $subtype, 'sphere' => GovernmentSphere::Municipal, 'legal_name' => $name, 'city' => 'Exemplo', 'state' => BrazilianState::SP],
        );
        // Demo: no limits, active (the plan screens are exercised by the Monções demo).
        $tenant->forceFill(['plan' => SubscriptionPlan::Custom, 'max_users' => null, 'max_analyses_per_year' => null, 'subscription_status' => SubscriptionStatus::Active])->save();

        $user = User::firstOrNew(['email' => $email]);
        $user->forceFill([
            'tenant_id' => $tenant->id,
            'role' => UserRole::Manager,
            'name' => 'Usuário Demo',
            'password' => Hash::make(DemoPassword::value()),
            'email_verified_at' => now(),
            'invitation_accepted_at' => $user->invitation_accepted_at ?? now(),
        ])->save();

        return $tenant;
    }

    /**
     * Reference case of the cleaning contract (Acórdão 3.290/2026, Tabela B.1:
     * lucro real, 10% materials, 75% labor, ISS 5%; balance from 01/01/2027 of
     * 12 × R$ 83.333,33 = R$ 999.999,96, estimated from the monthly value) and the analysis
     * of every demo contract (only the first time: reruns append).
     */
    private function seedReferenceCleaning(): void
    {
        $supplier = $this->demoSupplier('444444440001', 'Limpa Bem Serviços Ltda. (demonstração)', TaxRegime::RealProfit);

        Contract::updateOrCreate(['number' => '015/2024'], [
            'supplier_id' => $supplier->id,
            'object' => 'Serviços contínuos de limpeza e conservação com dedicação exclusiva de mão de obra',
            'category' => ContractCategory::DedicatedLaborService,
            'total_value' => '3000000.00',
            'monthly_value' => '83333.33',
            'balance_value' => null,
            'signed_on' => '2024-12-20',
            'starts_on' => '2025-01-01',
            'ends_on' => '2027-12-31',
            'proposal_date' => '2024-06-10',
            'city' => 'Exemplo',
            'state' => 'SP',
            'iss_rate' => '5.0000',
            'materials_share' => '10.0000',
            'labor_share' => '75.0000',
            'bdi_rate' => '24.5000',
            'pis_rate' => '1.6500',
            'cofins_rate' => '7.6000',
            'cct_weekly_hours' => '44.00',
            'cct_monthly_divisor' => '220.00',
            'revision_clause' => 'Reequilíbrio econômico-financeiro nos termos do art. 124, II, d, da Lei 14.133/2021.',
            'risk_matrix_clause' => 'Alteração de tributos: risco do contratante, com reequilíbrio.',
            'tax_risk_assigned_to_contractor' => false,
        ]);
    }

    /** City council: cleaning by an MEI contractor (fictitious). */
    private function seedCouncilContracts(): void
    {
        $supplier = $this->demoSupplier('555555550001', 'Limpeza Exemplo MEI (demonstração)', TaxRegime::Mei);

        Contract::updateOrCreate(['number' => '003/2025'], [
            'supplier_id' => $supplier->id,
            'object' => 'Limpeza e conservação da sede da Câmara Municipal, 1 posto',
            'category' => ContractCategory::DedicatedLaborService,
            'total_value' => '108000.00',
            'monthly_value' => '3000.00',
            // Balance from 01/01/2027 estimated: 12 × R$ 3.000,00.
            'balance_value' => null,
            'signed_on' => '2025-01-02',
            'starts_on' => '2025-01-02',
            'ends_on' => '2027-12-31',
            'proposal_date' => '2024-12-02',
            'city' => 'Exemplo',
            'state' => 'SP',
            'iss_rate' => '2.0000',
            'materials_share' => '10.0000',
            'labor_share' => '80.0000',
            'cct_weekly_hours' => '44.00',
            'cct_monthly_divisor' => '220.00',
            // MEI: the workweek is calculated only with an employee (one, at most).
            'has_employee' => true,
        ]);

        $this->analyzeDemoContracts();
    }

    private function analyzeDemoContracts(): void
    {
        $analyzer = app(ContractAnalyzer::class);

        foreach (Contract::query()->whereDoesntHave('analyses')->get() as $contract) {
            $analyzer->run($contract);
        }
    }

    /** Fictitious suppliers and contracts covering the main analysis paths. */
    private function seedDemoContracts(): void
    {
        $security = $this->demoSupplier('111111110001', 'Vigilância Exemplo Ltda. (demonstração)', TaxRegime::RealProfit);
        $cleaning = $this->demoSupplier('222222220001', 'Limpeza Exemplo Ltda. (demonstração)', TaxRegime::PresumedProfit);
        $stationery = $this->demoSupplier('333333330001', 'Papelaria Exemplo ME (demonstração)', TaxRegime::SimplesNacional);

        $contracts = [
            [$security, '001/2026', 'Vigilância patrimonial armada, 24 horas, 4 postos', ContractCategory::DedicatedLaborService, '1500000.00', '125000.00', '2026-02-01', '2027-01-31'],
            [$cleaning, '002/2026', 'Limpeza e conservação predial, 12 postos', ContractCategory::DedicatedLaborService, '960000.00', '80000.00', '2026-04-01', '2027-03-31'],
            [$stationery, '003/2026', 'Fornecimento de material de escritório', ContractCategory::Purchase, '48000.00', null, '2026-06-01', '2026-12-31'],
        ];

        foreach ($contracts as [$supplier, $number, $object, $category, $total, $monthly, $startsOn, $endsOn]) {
            Contract::updateOrCreate(
                ['number' => $number],
                [
                    'supplier_id' => $supplier->id,
                    'object' => $object,
                    'category' => $category,
                    'total_value' => $total,
                    'monthly_value' => $monthly,
                    'signed_on' => $startsOn,
                    'starts_on' => $startsOn,
                    'ends_on' => $endsOn,
                ],
            );
        }

        $this->seedReferenceCleaning();
        $this->analyzeDemoContracts();
    }

    private function demoSupplier(string $base, string $legalName, TaxRegime $regime): Supplier
    {
        return Supplier::updateOrCreate(
            ['cnpj' => $base.Cnpj::checkDigits($base)],
            ['legal_name' => $legalName, 'tax_regime' => $regime, 'city' => 'Exemplo', 'state' => BrazilianState::SP],
        );
    }
}
