<?php

namespace Database\Seeders;

use App\Enums\BrazilianState;
use App\Enums\ContractCategory;
use App\Enums\PublicBodySubtype;
use App\Enums\TaxRegime;
use App\Enums\TenantType;
use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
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

    /** Fictitious public body for local development. */
    private function seedDemoTenant(): void
    {
        $base = '123456780001';

        $tenant = Tenant::updateOrCreate(
            ['cnpj' => $base.Cnpj::checkDigits($base)],
            [
                'type' => TenantType::PublicBody,
                'subtype' => PublicBodySubtype::CityHall,
                'legal_name' => 'Prefeitura Municipal de Exemplo (demonstração)',
                'city' => 'Exemplo',
                'state' => BrazilianState::SP,
            ],
        );

        $user = User::firstOrNew(['email' => 'demo@equilibra.gov.test']);
        $user->forceFill([
            'tenant_id' => $tenant->id,
            'name' => 'Usuário Demo',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ])->save();

        app(TenantContext::class)->runAs($tenant, fn () => $this->seedDemoContracts());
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
    }

    private function demoSupplier(string $base, string $legalName, TaxRegime $regime): Supplier
    {
        return Supplier::updateOrCreate(
            ['cnpj' => $base.Cnpj::checkDigits($base)],
            ['legal_name' => $legalName, 'tax_regime' => $regime, 'city' => 'Exemplo', 'state' => BrazilianState::SP],
        );
    }
}
