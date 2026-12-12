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
use InvalidArgumentException;

/**
 * "demo-moncoes": Prefeitura and Câmara Municipal de Monções-SP (public
 * registration data: name, CNPJ, IBGE code) with three reviewed contracts.
 *
 * - Câmara, 03/2026: cleaning by an MEI contractor, read from the signed
 *   contract (object, value, signature, term: page cited next to each value).
 *   The labor share and the 44h week are demo premises (the contract has no
 *   cost sheet nor CCT). The contractor's name is not stored (an MEI's legal
 *   name is a person's name): the enrichment fetches it.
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
        $this->call([TaxParameterSeeder::class, PlatformAdminSeeder::class]);

        // Prefeitura: plan of a municipality up to 10 thousand inhabitants, in trial until 31/12/2026
        // (shows on the ADM dashboard among the subscriptions ending within 30 days).
        $cityHall = $this->tenant(self::CITY_HALL_CNPJ, PublicBodySubtype::CityHall, 'Prefeitura Municipal de Monções', [
            'plan' => SubscriptionPlan::UpTo10k, 'subscription_status' => SubscriptionStatus::Trial,
            'subscription_starts_on' => '2026-12-01', 'subscription_ends_on' => '2026-12-31',
        ], [
            ['gestor.prefeitura@moncoes.demo.test', 'Gestor da Prefeitura (demonstração)', UserRole::Manager],
            ['analista.prefeitura@moncoes.demo.test', 'Analista da Prefeitura (demonstração)', UserRole::Analyst],
        ]);
        app(TenantContext::class)->runAs($cityHall, fn () => $this->cityHallContracts());

        // Câmara: council plan, 4 users (3 taken: one invitation left before the limit).
        $council = $this->tenant(self::COUNCIL_CNPJ, PublicBodySubtype::CityCouncil, 'Câmara Municipal de Monções', [
            'plan' => SubscriptionPlan::CityCouncil, 'subscription_status' => SubscriptionStatus::Active,
            'subscription_starts_on' => '2026-12-01', 'subscription_ends_on' => '2027-11-30',
        ], [
            ['gestor.camara@moncoes.demo.test', 'Gestora da Câmara (demonstração)', UserRole::Manager],
            ['analista.camara@moncoes.demo.test', 'Analista da Câmara (demonstração)', UserRole::Analyst],
            ['leitor.camara@moncoes.demo.test', 'Leitor da Câmara (demonstração)', UserRole::Reader],
        ]);
        app(TenantContext::class)->runAs($council, fn () => $this->councilContracts());

        // Demo users of earlier versions (one user per body): kept for the history, but
        // deactivated, so they neither sign in nor take a seat of the plan.
        User::query()->whereIn('email', ['prefeitura@moncoes.demo.test', 'camara@moncoes.demo.test'])
            ->whereNull('deactivated_at')->update(['deactivated_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $subscription
     * @param  list<array{0: string, 1: string, 2: UserRole}>  $users  e-mail, name, profile (password "password")
     */
    private function tenant(string $cnpj, PublicBodySubtype $subtype, string $name, array $subscription, array $users): Tenant
    {
        $tenant = Tenant::updateOrCreate(['cnpj' => $cnpj], [
            'type' => TenantType::PublicBody,
            'subtype' => $subtype,
            'sphere' => GovernmentSphere::Municipal,
            'legal_name' => $name,
            'city' => 'Monções',
            'ibge_city_code' => self::IBGE_CODE,
            'state' => BrazilianState::SP,
        ]);

        $plan = $subscription['plan'];
        $tenant->forceFill([...$subscription, ...$plan->defaultLimits()])->save();

        foreach ($users as [$email, $userName, $role]) {
            $user = User::firstOrNew(['email' => $email]);

            if ($user->exists && $user->tenant_id !== $tenant->id) {
                throw new InvalidArgumentException("O e-mail {$email} já pertence a outro órgão.");
            }

            $user->forceFill([
                'tenant_id' => $tenant->id,
                'role' => $role,
                'name' => $userName,
                'password' => Hash::make(DemoPassword::value()),
                'email_verified_at' => now(),
                'invitation_accepted_at' => $user->invitation_accepted_at ?? now(),
                'deactivated_at' => null,
            ])->save();
        }

        return $tenant;
    }

    private function councilContracts(): void
    {
        $supplier = Supplier::updateOrCreate(['cnpj' => self::MEI_CNPJ], [
            // Placeholder on purpose: the legal name comes from the Receita (enrichment).
            'legal_name' => 'Prestadora MEI de limpeza (razão social na Receita Federal)',
            'tax_regime' => TaxRegime::Mei,
        ]);

        // Read from the signed contract (2026_Contrato_03-2026_LIMPEZA_conservacao_MEI_doc1.pdf)
        // with equilibra:extrair on 11/12/2026; page of each value in the comment.
        $this->contract('03/2026', $supplier, [
            // p. 1, cláusula primeira (objeto)
            'object' => 'Prestação de serviços de limpeza, conservação e higienização nas dependências da Câmara Municipal, incluindo salas administrativas, gabinetes, plenário, banheiros, áreas comuns, corredores, copa/cozinha e áreas externas (garagem), conforme necessidade do órgão, por 12 meses, conforme o Termo de Referência.',
            // Cleaning is labor assignment (cessão de mão de obra): dedicated labor, so the 6x1 shows.
            'category' => ContractCategory::DedicatedLaborService,
            // p. 2: "R$ 24.000,00 (...) dividido em 12 (doze) parcelas mensais e sucessivas de R$ 2.000,00"
            'total_value' => '24000.00',
            'monthly_value' => '2000.00',
            // p. 6: "Monções-SP, 16 de janeiro de 2026."
            'signed_on' => '2026-01-16',
            // p. 4: "12 (doze) meses a contar de sua data de assinatura e de publicação no Diário Oficial"
            'starts_on' => '2026-01-16',
            'ends_on' => '2027-01-15',
            // The contract has no proposal date: left empty, as the extraction found.
            'proposal_date' => null,
            // p. 1: "em Monções, Estado de São Paulo"
            'city' => 'Monções',
            'state' => 'SP',
            'ibge_city_code' => self::IBGE_CODE,
            // p. 2, cláusula 2.1: price includes "todas as despesas tributárias incidentes"
            'tax_risk_assigned_to_contractor' => true,
            // NOT in the contract (no cost sheet, no CCT): demo premises so the 6x1 stages
            // are calculated — 80% of the price in labor, legal 44h week (CF, art. 7º, XIII)
            // with divisor 220. Replace with the cost sheet / CCT when available.
            'labor_share' => '80.0000',
            'cct_weekly_hours' => '44.00',
            'cct_monthly_divisor' => '220.00',
            // The contract does not say whether the MEI has an employee: not informed, so the
            // workweek does not apply until the Câmara confirms it (eSocial/CAGED).
            'has_employee' => null,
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

    /** Reviewed contract, analyzed when new or changed (append-only: older runs stay). */
    private function contract(string $number, Supplier $supplier, array $attributes): void
    {
        $contract = Contract::updateOrCreate(['number' => $number], ['supplier_id' => $supplier->id, ...$attributes]);

        if ($contract->wasChanged() || ! $contract->analyses()->exists()) {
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
