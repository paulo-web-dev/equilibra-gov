<?php

namespace App\Services\Company;

use App\Domain\Enrichment\CompanyRegistry;
use App\Domain\Enrichment\Data\CompanyRegistration;
use App\Domain\Enrichment\Exceptions\CompanyNotFound;
use App\Domain\Enrichment\Exceptions\RegistryUnavailable;
use App\Enums\AuditAction;
use App\Enums\TaxRegime;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Platform\AuditTrail;
use App\Tenancy\TenantContext;

/**
 * The company's own tax profile (Business module): the Receita Federal data
 * (situation, CNAE, Simples/MEI, ECF) and the regime the company informs.
 * The regime informed is the company's word about itself: it fills the
 * supplier record of the company's own CNPJ (the contractor of its
 * contracts), which the engine reads. Contracts already analyzed are not
 * re-run here: the screen says so.
 */
final class CompanyProfile
{
    public function __construct(
        private readonly CompanyRegistry $registry,
        private readonly AuditTrail $audit,
        private readonly TenantContext $context,
    ) {}

    /** Fetches the Receita Federal data; a failure becomes a message, never a broken screen. */
    public function refresh(Tenant $tenant, User $user, bool $fresh = false): CompanyRegistration
    {
        $this->assertCompany($tenant);

        try {
            $registration = $this->registry->find($tenant->cnpj, $fresh);
        } catch (CompanyNotFound) {
            throw new BusinessRuleViolation('CNPJ não encontrado na Receita Federal (BrasilAPI). Confira o cadastro com o suporte.', 422);
        } catch (RegistryUnavailable) {
            throw new BusinessRuleViolation('Receita Federal indisponível agora (BrasilAPI). Tente de novo em alguns minutos.', 503);
        }

        $before = [$tenant->cnae_code, $tenant->cnae_description];
        $tenant->forceFill([
            'registry' => $registration->toArray(),
            'cnae_code' => $registration->cnaeCode ?? $tenant->cnae_code,
            'cnae_description' => $registration->cnaeDescription ?? $tenant->cnae_description,
        ])->save();

        if ($before !== [$tenant->cnae_code, $tenant->cnae_description]) {
            $this->audit->record($tenant, AuditAction::CompanyProfileUpdated, $user, 'Dados da Receita Federal atualizados (CNAE '.($tenant->cnae_code ?? 'não informado').').', $tenant,
                ['cnae_code' => ['from' => $before[0], 'to' => $tenant->cnae_code]]);
        }

        $this->syncSupplier($tenant);

        return $registration;
    }

    /** The regime informed by the company (null = not informed). */
    public function updateRegime(Tenant $tenant, ?TaxRegime $regime, User $user): void
    {
        $this->assertCompany($tenant);
        $from = $tenant->tax_regime;

        if ($from === $regime) {
            return;
        }

        $tenant->forceFill(['tax_regime' => $regime])->save();
        $this->audit->record($tenant, AuditAction::CompanyProfileUpdated, $user,
            'Regime tributário informado: '.($regime?->label() ?? 'não informado').'.', $tenant,
            ['tax_regime' => ['from' => $from?->value, 'to' => $regime?->value]]);

        $this->syncSupplier($tenant);
    }

    /**
     * Regime suggested by the Receita data: MEI or Simples Nacional are
     * certain; otherwise the last ECF (presumido/real), as a hint only.
     *
     * @return array{regime: TaxRegime|null, detail: string}|null
     */
    public function suggestion(Tenant $tenant): ?array
    {
        $data = $tenant->registry;

        if ($data === null) {
            return null;
        }

        if (($data['mei']['opted'] ?? null) === true) {
            return ['regime' => TaxRegime::Mei, 'detail' => 'optante pelo MEI, segundo a Receita Federal'];
        }

        if (($data['simples']['opted'] ?? null) === true) {
            return ['regime' => TaxRegime::SimplesNacional, 'detail' => 'optante pelo Simples Nacional, segundo a Receita Federal'];
        }

        $last = collect($data['declared_taxation'] ?? [])->sortBy('year')->last();
        $regime = match (mb_strtoupper((string) ($last['form'] ?? ''))) {
            'LUCRO REAL' => TaxRegime::RealProfit,
            'LUCRO PRESUMIDO' => TaxRegime::PresumedProfit,
            default => null,
        };

        return $regime === null
            ? ['regime' => null, 'detail' => 'a Receita não distingue lucro presumido de lucro real e não há ECF publicada: informe o regime']
            : ['regime' => $regime, 'detail' => sprintf('ECF do ano-calendário %d (%s): confirme', $last['year'], mb_strtolower($last['form']))];
    }

    /**
     * The supplier of the company's own CNPJ, created if missing, takes the
     * informed regime (contracts executed by it use this regime).
     */
    public function syncSupplier(Tenant $tenant): ?Supplier
    {
        if (! $tenant->isCompany()) {
            return null;
        }

        return $this->context->runAs($tenant, function () use ($tenant) {
            $supplier = Supplier::query()->firstOrNew(['cnpj' => $tenant->cnpj]);

            if (! $supplier->exists) {
                $supplier->legal_name = $tenant->registry['legal_name'] ?? $tenant->legal_name;
                $supplier->city = $tenant->city;
                $supplier->state = $tenant->state;
            }

            if ($tenant->tax_regime !== null) {
                $supplier->tax_regime = $tenant->tax_regime;

                if (! $tenant->tax_regime->isSimples()) {
                    $supplier->opts_regular_ibs_cbs = null;
                }
            }

            $supplier->save();

            return $supplier;
        });
    }

    private function assertCompany(Tenant $tenant): void
    {
        if (! $tenant->isCompany()) {
            throw new BusinessRuleViolation('Perfil fiscal próprio só se aplica a cliente empresa.', 404);
        }
    }
}
