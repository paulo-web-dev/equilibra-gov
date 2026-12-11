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
use App\Services\Contracts\ContractAnalyzer;
use App\Support\Cnpj;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * "demo-moncoes": Prefeitura and Câmara Municipal de Monções-SP (public
 * registration data: name, CNPJ, IBGE code) with three reviewed contracts.
 *
 * - Câmara, 03/2026: cleaning by an MEI contractor, R$ 2.000,00/month (CNPJ
 *   given by the product owner). Only the number, the monthly value and the
 *   CNPJ come from that information; the term (12 months from 01/03/2026),
 *   the dates and the object text are ASSUMED for the demo and must be
 *   replaced by the contract's own. The contractor's name is not stored
 *   (an MEI's legal name is a person's name): the enrichment fetches it.
 * - Prefeitura, DEMO-01/2025 and DEMO-02/2025: fictitious, marked as such
 *   (lucro real with dedicated labor; lucro presumido with 50% materials).
 *
 * Idempotent: php artisan db:seed --class=DemoMoncoesSeeder
 */
class DemoMoncoesSeeder extends Seeder
{
    public const IBGE_CODE = '3531001';

    public const CITY_HALL_CNPJ = '59854927000131';

    public const COUNCIL_CNPJ = '51345890000104';

    public const MEI_CNPJ = '55988060000156';

    public function run(): void
    {
        $this->call(TaxParameterSeeder::class);

        $cityHall = $this->tenant(self::CITY_HALL_CNPJ, PublicBodySubtype::CityHall, 'Prefeitura Municipal de Monções', 'prefeitura@moncoes.demo.test');
        app(TenantContext::class)->runAs($cityHall, fn () => $this->cityHallContracts());

        $council = $this->tenant(self::COUNCIL_CNPJ, PublicBodySubtype::CityCouncil, 'Câmara Municipal de Monções', 'camara@moncoes.demo.test');
        app(TenantContext::class)->runAs($council, fn () => $this->councilContracts());
    }

    private function tenant(string $cnpj, PublicBodySubtype $subtype, string $name, string $email): Tenant
    {
        $tenant = Tenant::updateOrCreate(['cnpj' => $cnpj], [
            'type' => TenantType::PublicBody,
            'subtype' => $subtype,
            'legal_name' => $name,
            'city' => 'Monções',
            'ibge_city_code' => self::IBGE_CODE,
            'state' => BrazilianState::SP,
        ]);

        $user = User::firstOrNew(['email' => $email]);

        if ($user->exists && $user->tenant_id !== $tenant->id) {
            throw new InvalidArgumentException("O e-mail {$email} já pertence a outro órgão.");
        }

        $user->forceFill([
            'tenant_id' => $tenant->id,
            'name' => 'Usuário Demo Monções',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ])->save();

        return $tenant;
    }

    private function councilContracts(): void
    {
        $supplier = Supplier::updateOrCreate(['cnpj' => self::MEI_CNPJ], [
            // Placeholder on purpose: the legal name comes from the Receita (enrichment).
            'legal_name' => 'Prestadora MEI de limpeza (razão social na Receita Federal)',
            'tax_regime' => TaxRegime::Mei,
        ]);

        $this->contract('03/2026', $supplier, [
            'object' => 'Limpeza e conservação da sede da Câmara Municipal de Monções (vigência e datas ilustrativas)',
            'category' => ContractCategory::Service,
            'total_value' => '24000.00',      // 12 × R$ 2.000,00 (assumed 12-month term)
            'monthly_value' => '2000.00',
            'signed_on' => '2026-03-01',
            'starts_on' => '2026-03-01',
            'ends_on' => '2027-02-28',
            'proposal_date' => '2026-02-20',
            'city' => 'Monções',
            'state' => 'SP',
            'ibge_city_code' => self::IBGE_CODE,
        ]);
    }

    private function cityHallContracts(): void
    {
        $realProfit = $this->demoSupplier('666666660001', 'Vigilância Modelo Ltda. (demonstração)', TaxRegime::RealProfit);
        $presumed = $this->demoSupplier('777777770001', 'Manutenção Modelo Ltda. (demonstração)', TaxRegime::PresumedProfit);

        $this->contract('DEMO-01/2025', $realProfit, [
            'object' => 'CONTRATO FICTÍCIO DE DEMONSTRAÇÃO — vigilância patrimonial desarmada, 4 postos, com dedicação exclusiva de mão de obra',
            'category' => ContractCategory::DedicatedLaborService,
            'total_value' => '1800000.00',
            'monthly_value' => '75000.00',
            'signed_on' => '2025-03-01',
            'starts_on' => '2025-03-01',
            'ends_on' => '2027-02-28',
            'proposal_date' => '2024-11-20',
            'city' => 'Monções',
            'state' => 'SP',
            'ibge_city_code' => self::IBGE_CODE,
            'iss_rate' => '5.0000',
            'materials_share' => '5.0000',
            'labor_share' => '80.0000',
            'pis_rate' => '1.6500',
            'cofins_rate' => '7.6000',
            'cct_weekly_hours' => '44.00',
            'cct_monthly_divisor' => '220.00',
            'tax_risk_assigned_to_contractor' => false,
        ]);

        $this->contract('DEMO-02/2025', $presumed, [
            'object' => 'CONTRATO FICTÍCIO DE DEMONSTRAÇÃO — manutenção predial preventiva e corretiva com fornecimento de materiais',
            'category' => ContractCategory::Service,
            'total_value' => '960000.00',
            'monthly_value' => '40000.00',
            'signed_on' => '2025-07-01',
            'starts_on' => '2025-07-01',
            'ends_on' => '2027-06-30',
            'proposal_date' => '2025-01-10',
            'city' => 'Monções',
            'state' => 'SP',
            'ibge_city_code' => self::IBGE_CODE,
            'iss_rate' => '3.0000',
            'materials_share' => '50.0000',
            'pis_rate' => '0.6500',
            'cofins_rate' => '3.0000',
            'tax_risk_assigned_to_contractor' => false,
        ]);
    }

    /** Reviewed contract, analyzed the first time only (later runs append). */
    private function contract(string $number, Supplier $supplier, array $attributes): void
    {
        $contract = Contract::updateOrCreate(['number' => $number], ['supplier_id' => $supplier->id, ...$attributes]);

        if (! $contract->analyses()->exists()) {
            app(ContractAnalyzer::class)->run($contract->load('supplier'));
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
