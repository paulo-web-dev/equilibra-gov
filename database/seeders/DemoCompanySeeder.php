<?php

namespace Database\Seeders;

use App\Enums\BrazilianState;
use App\Enums\ClaimKind;
use App\Enums\ClaimStatus;
use App\Enums\ContractCategory;
use App\Enums\SubscriptionPlan;
use App\Enums\SubscriptionStatus;
use App\Enums\TaxRegime;
use App\Enums\TenantType;
use App\Enums\UserRole;
use App\Models\Contract;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Claims\ClaimDocumentBuilder;
use App\Services\Claims\ClaimService;
use App\Services\Company\CompanyProfile;
use App\Services\Contracts\ContractAnalyzer;
use App\Support\Cnpj;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * Business module demo (idempotent): a FICTITIOUS cleaning company, lucro
 * real, with three contracts with public bodies (also fictitious), one per
 * verdict seen from the contractor:
 *
 *  - DEMO-EMP-01: revenue of the contract in the cumulative PIS/Cofins regime
 *    (art. 10 of Lei 10.833/2003), no materials → tax increase: right to ask
 *    (art. 376); the request is seeded as filed, with date and number;
 *  - DEMO-EMP-02: non-cumulative, 10% materials, 75% labor (the reference
 *    cleaning case) → the public body can reduce ex officio (art. 375);
 *  - DEMO-EMP-03: executed by another fictitious company of the group, in the
 *    Simples Nacional and without employees (the partners do the work) →
 *    missing data: the share of PIS/Cofins and ISS inside the DAS is needed;
 *    the workweek does not apply without an employee.
 *
 * No external call: the Receita data is a fixed snapshot in the BrasilAPI
 * format. Password of every user: "password".
 */
class DemoCompanySeeder extends Seeder
{
    public const COMPANY_BASE = '888888880001';

    public const SIMPLES_BASE = '919191910001';

    /** Executor of the earlier demo (MEI), removed: an MEI holder cannot be a partner of another company. */
    private const FORMER_MEI_BASE = '999999990001';

    public const MANAGER_EMAIL = 'gestor@brilho.demo.test';

    public const ANALYST_EMAIL = 'analista@brilho.demo.test';

    public function run(): void
    {
        $this->call([TaxParameterSeeder::class, PlatformAdminSeeder::class]);

        $cnpj = self::cnpj(self::COMPANY_BASE);
        $company = Tenant::updateOrCreate(['cnpj' => $cnpj], [
            'type' => TenantType::Company,
            'subtype' => null,
            'sphere' => null,
            'legal_name' => 'Brilho Limpeza e Conservação Ltda. (demonstração)',
            'city' => 'Exemplo',
            'state' => BrazilianState::SP,
        ]);

        $plan = SubscriptionPlan::CompanyPro;
        $company->forceFill([
            ...$plan->defaultLimits(),
            'plan' => $plan,
            'subscription_status' => SubscriptionStatus::Active,
            'subscription_starts_on' => '2026-12-01',
            'subscription_ends_on' => '2027-11-30',
            'tax_regime' => TaxRegime::RealProfit,
            'cnae_code' => '8121400',
            'cnae_description' => 'Limpeza em prédios e em domicílios',
            'registry' => $this->registrySnapshot($cnpj),
        ])->save();

        $manager = $this->user($company, self::MANAGER_EMAIL, 'Gestora da Brilho (demonstração)', UserRole::Manager);
        $this->user($company, self::ANALYST_EMAIL, 'Analista da Brilho (demonstração)', UserRole::Analyst);

        $own = app(CompanyProfile::class)->syncSupplier($company);

        app(TenantContext::class)->runAs($company, fn () => $this->contracts($own, $manager));
    }

    private function contracts(Supplier $own, User $manager): void
    {
        $simples = Supplier::updateOrCreate(['cnpj' => self::cnpj(self::SIMPLES_BASE)], [
            'legal_name' => 'Verde Vivo Conservação de Áreas Ltda. (demonstração)',
            'tax_regime' => TaxRegime::SimplesNacional,
            'opts_regular_ibs_cbs' => false,
            'city' => 'Exemplo',
            'state' => BrazilianState::SP,
        ]);

        $common = [
            'category' => ContractCategory::DedicatedLaborService,
            'state' => 'SP',
            'tax_risk_assigned_to_contractor' => false,
            'cct_weekly_hours' => '44.00',
            'cct_monthly_divisor' => '220.00',
        ];

        // Increase: lucro real company, but the revenue of this contract stays cumulative (3,65%).
        $increase = $this->contract('DEMO-EMP-01/2024', $own, [...$common,
            'object' => 'CONTRATO FICTÍCIO DE DEMONSTRAÇÃO — limpeza e conservação de unidades básicas de saúde, 12 postos, com dedicação exclusiva de mão de obra',
            'contracting_party_name' => 'Prefeitura Municipal de Vale Verde (demonstração)',
            'contracting_party_cnpj' => self::cnpj('111111110001'),
            'city' => 'Vale Verde',
            'total_value' => '2160000.00',
            'monthly_value' => '60000.00',
            'signed_on' => '2024-09-01',
            'starts_on' => '2024-09-01',
            'ends_on' => '2027-08-31',
            'proposal_date' => '2024-07-15',
            'iss_rate' => '5.0000',
            'materials_share' => '0.0000',
            'labor_share' => '80.0000',
            'pis_rate' => '0.6500',
            'cofins_rate' => '3.0000',
            'employee_count' => 12,
            'has_employee' => true,
            'real_profit_cumulative_revenue' => true,
        ]);

        // Reduction: the reference cleaning case (lucro real, non-cumulative, 10% materials, 75% labor).
        $this->contract('DEMO-EMP-02/2024', $own, [...$common,
            'object' => 'CONTRATO FICTÍCIO DE DEMONSTRAÇÃO — limpeza e conservação da sede administrativa, 20 postos, com dedicação exclusiva de mão de obra e fornecimento de materiais',
            'contracting_party_name' => 'Câmara Municipal de Lago Claro (demonstração)',
            'contracting_party_cnpj' => self::cnpj('222222220001'),
            'city' => 'Lago Claro',
            'total_value' => '3000000.00',
            'monthly_value' => '83333.33',
            'signed_on' => '2024-12-20',
            'starts_on' => '2025-01-01',
            'ends_on' => '2027-12-31',
            'proposal_date' => '2024-06-10',
            'iss_rate' => '5.0000',
            'materials_share' => '10.0000',
            'labor_share' => '75.0000',
            'pis_rate' => '1.6500',
            'cofins_rate' => '7.6000',
            'employee_count' => 20,
            'has_employee' => true,
            'real_profit_cumulative_revenue' => false,
        ]);

        // Simples Nacional without employees: the partners keep the green areas themselves.
        $this->contract('DEMO-EMP-03/2025', $simples, [...$common,
            'category' => ContractCategory::Service,
            'object' => 'CONTRATO FICTÍCIO DE DEMONSTRAÇÃO — conservação das áreas verdes da sede do serviço autônomo de água, executada pelos sócios da contratada, sem empregados',
            'contracting_party_name' => 'Serviço Autônomo de Água de Monte Alto do Sul (demonstração)',
            'contracting_party_cnpj' => self::cnpj('333333330001'),
            'city' => 'Monte Alto do Sul',
            'total_value' => '36000.00',
            'monthly_value' => '3000.00',
            'signed_on' => '2025-01-02',
            'starts_on' => '2025-01-02',
            'ends_on' => '2027-06-30',
            'proposal_date' => '2024-11-30',
            'iss_rate' => '2.0000',
            'materials_share' => '20.0000',
            'labor_share' => '70.0000',
            'employee_count' => 0,
            'has_employee' => false,
        ]);

        // The MEI executor of the earlier demo goes away once no contract points to it.
        Supplier::query()->where('cnpj', self::cnpj(self::FORMER_MEI_BASE))->whereDoesntHave('contracts')->delete();

        $this->filedRequest($increase, $manager);
    }

    /** Reviewed contract, analyzed when new or changed (append-only: older runs stay). */
    private function contract(string $number, Supplier $supplier, array $attributes): Contract
    {
        $contract = Contract::updateOrCreate(['number' => $number], ['supplier_id' => $supplier->id, ...$attributes]);

        if ($contract->wasChanged() || ! $contract->analyses()->exists()) {
            app(ContractAnalyzer::class)->run($contract->load('supplier'));
        }

        return $contract;
    }

    /** The request of the increase contract, filed on 01/12/2026 (only the first time). */
    private function filedRequest(Contract $contract, User $manager): void
    {
        $claims = app(ClaimService::class);

        if ($claims->find($contract, ClaimKind::Request) !== null) {
            return;
        }

        $claim = $claims->open($contract, ClaimKind::Request, $manager);
        // The first attachments of the list (contract, proposal, cost sheet) already gathered.
        $gathered = array_column(array_slice(app(ClaimDocumentBuilder::class)->build($claim)['checklist'], 0, 3), 'key');
        $claims->updateFields($claim, [
            'process_number' => 'DEMO-PA 2024/0815',
            'place' => 'Exemplo-SP',
            'signatory_name' => 'Gestora da Brilho (demonstração)',
            'signatory_role' => 'Sócia-administradora',
            'proofs_done' => $gathered,
        ], $manager);
        $claims->updateStatus($claim, [
            'status' => ClaimStatus::Filed->value,
            'filed_on' => '2026-12-01',
            'protocol_number' => 'DEMO-2026/004571',
            'note' => 'Protocolado no setor de contratos (demonstração).',
        ], $manager);
    }

    private function user(Tenant $tenant, string $email, string $name, UserRole $role): User
    {
        $user = User::firstOrNew(['email' => $email]);

        if ($user->exists && $user->tenant_id !== $tenant->id) {
            throw new InvalidArgumentException("O e-mail {$email} já pertence a outro cliente.");
        }

        $user->forceFill([
            'tenant_id' => $tenant->id,
            'role' => $role,
            'name' => $name,
            'password' => Hash::make(DemoPassword::value()),
            'email_verified_at' => now(),
            'invitation_accepted_at' => $user->invitation_accepted_at ?? now(),
            'deactivated_at' => null,
        ])->save();

        return $user;
    }

    /** @return array<string, mixed> Receita data in the CompanyRegistration format (fictitious). */
    private function registrySnapshot(string $cnpj): array
    {
        return [
            'cnpj' => $cnpj,
            'legal_name' => 'BRILHO LIMPEZA E CONSERVACAO LTDA (DEMONSTRACAO)',
            'registration_status' => 'ATIVA',
            'registration_status_date' => '2015-03-10',
            'simples' => ['opted' => false, 'since' => null, 'until' => null],
            'mei' => ['opted' => false, 'since' => null, 'until' => null],
            'declared_taxation' => [['year' => 2024, 'form' => 'LUCRO REAL'], ['year' => 2025, 'form' => 'LUCRO REAL']],
            'consulted_at' => '2026-12-01T09:00:00-03:00',
            'source' => 'Dados fictícios de demonstração (formato da BrasilAPI)',
            'city' => 'EXEMPLO',
            'state' => 'SP',
            'ibge_city_code' => null,
            'cnae_code' => '8121400',
            'cnae_description' => 'Limpeza em prédios e em domicílios',
        ];
    }

    public static function cnpj(string $base): string
    {
        return $base.Cnpj::checkDigits($base);
    }
}
