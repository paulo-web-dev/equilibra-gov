<?php

namespace App\Services\Platform;

use App\Enums\ExtractionStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Use of a client against its plan: users (active + pending invitations),
 * contracts analyzed in the calendar year, AI cost in the month. Also the
 * guards that block what goes over the limit and what a read-only client
 * cannot do. Platform task: reads across clients without the tenant scope.
 */
final class PlanUsage
{
    /**
     * @return array{users: int, max_users: int|null, analyses: int, max_analyses: int|null, ai_cost_month: string, year: int, contracts: int, max_contracts: int|null}
     */
    public function for(Tenant $tenant): array
    {
        return $this->forTenants(collect([$tenant]))[$tenant->id];
    }

    /**
     * One query per measure for the whole list (no N+1 in the client list).
     *
     * @param  Collection<int, Tenant>  $tenants
     * @return array<int, array{users: int, max_users: int|null, analyses: int, max_analyses: int|null, ai_cost_month: string, year: int, contracts: int, max_contracts: int|null}>
     */
    public function forTenants(Collection $tenants, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $ids = $tenants->pluck('id')->all();

        $users = User::query()->whereIn('tenant_id', $ids)->whereNull('deactivated_at')
            ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');

        $analyses = Analysis::withoutGlobalScope(TenantScope::class)->whereIn('tenant_id', $ids)
            ->whereBetween('created_at', [$now->copy()->startOfYear(), $now->copy()->endOfYear()])
            ->selectRaw('tenant_id, count(distinct contract_id) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');

        $costs = $this->aiCosts($ids, $now->copy()->startOfMonth(), $now->copy()->endOfMonth());

        $contracts = Contract::withoutGlobalScope(TenantScope::class)->whereIn('tenant_id', $ids)
            ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');

        return $tenants->mapWithKeys(fn (Tenant $t) => [$t->id => [
            'users' => (int) ($users[$t->id] ?? 0),
            'max_users' => $t->max_users,
            'analyses' => (int) ($analyses[$t->id] ?? 0),
            'max_analyses' => $t->max_analyses_per_year,
            'ai_cost_month' => $costs[$t->id] ?? '0.0000',
            'year' => $now->year,
            'contracts' => (int) ($contracts[$t->id] ?? 0),
            'max_contracts' => $t->max_contracts,
        ]])->all();
    }

    /**
     * Estimated AI cost (extraction + triage, US$) of the documents received in the period.
     *
     * @param  list<int>  $tenantIds
     * @return array<int, string>
     */
    public function aiCosts(array $tenantIds, Carbon $from, Carbon $until): array
    {
        $costs = [];

        ContractDocument::withoutGlobalScope(TenantScope::class)->whereIn('tenant_id', $tenantIds)
            ->whereBetween('created_at', [$from, $until])
            ->select(['id', 'tenant_id', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_creation_tokens', 'extraction_batch_id', 'triage_input_tokens', 'triage_output_tokens'])
            ->each(function (ContractDocument $document) use (&$costs) {
                $costs[$document->tenant_id] = bcadd($costs[$document->tenant_id] ?? '0', $document->spentUsd() ?? '0', 4);
            });

        return $costs;
    }

    /** Users counted against the plan: everyone not deactivated (pending invitations included). */
    public function seatsTaken(Tenant $tenant): int
    {
        return $tenant->users()->whereNull('deactivated_at')->count();
    }

    /** Message for the invitation form when the plan is full; null when there is room. */
    public function userLimitMessage(Tenant $tenant): ?string
    {
        if ($tenant->max_users === null || $this->seatsTaken($tenant) < $tenant->max_users) {
            return null;
        }

        return "Limite do plano atingido: {$this->seatsTaken($tenant)} de {$tenant->max_users} usuários (ativos e convites pendentes). "
            .'Desative um usuário ou fale com o suporte do Equilibra.gov para ampliar o plano.';
    }

    public function ensureWritable(Tenant $tenant): void
    {
        if ($message = $tenant->readOnlyMessage()) {
            throw new BusinessRuleViolation($message, 403);
        }
    }

    public function ensureCanAddUser(Tenant $tenant): void
    {
        $this->ensureWritable($tenant);

        if ($message = $this->userLimitMessage($tenant)) {
            throw new BusinessRuleViolation($message, 422);
        }
    }

    /**
     * Contracts that take a place in the account: every contract (drafts
     * included) plus documents still waiting to open a draft of their own.
     */
    public function contractsTaken(Tenant $tenant): int
    {
        $contracts = Contract::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->count();
        $waiting = ContractDocument::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->whereNull('contract_id')
            ->whereIn('extraction_status', [ExtractionStatus::Pending, ExtractionStatus::Processing, ExtractionStatus::Batched])->count();

        return $contracts + $waiting;
    }

    /** Message when the account is full of contracts; null when there is room. */
    public function contractLimitMessage(Tenant $tenant): ?string
    {
        if ($tenant->max_contracts === null || ($taken = $this->contractsTaken($tenant)) < $tenant->max_contracts) {
            return null;
        }

        return "Limite do plano atingido: {$taken} de {$tenant->max_contracts} ".($tenant->max_contracts === 1 ? 'contrato cadastrado' : 'contratos cadastrados')
            .' (rascunhos incluídos). Exclua um contrato que não usa ou fale com o suporte do Equilibra.gov para mudar de plano.';
    }

    /** A new contract (or a document that opens one) over the plan is refused. */
    public function ensureCanAddContract(Tenant $tenant): void
    {
        $this->ensureWritable($tenant);

        if ($message = $this->contractLimitMessage($tenant)) {
            throw new BusinessRuleViolation($message, 422);
        }
    }

    /**
     * A new analysis of a contract not yet analyzed this year counts against
     * the plan; re-running one already counted does not.
     */
    public function ensureCanAnalyze(Contract $contract, ?Carbon $now = null): void
    {
        $tenant = Tenant::query()->findOrFail($contract->tenant_id);
        $this->ensureWritable($tenant);

        if ($tenant->max_analyses_per_year === null) {
            return;
        }

        $now ??= Carbon::now();
        $year = [$now->copy()->startOfYear(), $now->copy()->endOfYear()];
        $analyzed = Analysis::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->whereBetween('created_at', $year);

        if ((clone $analyzed)->where('contract_id', $contract->id)->exists()) {
            return;
        }

        $count = (clone $analyzed)->distinct()->count('contract_id');

        if ($count >= $tenant->max_analyses_per_year) {
            throw new BusinessRuleViolation(
                "Limite do plano atingido: {$count} de {$tenant->max_analyses_per_year} contratos analisados em {$now->year}. "
                .'Contratos já analisados no ano podem ser reanalisados; para analisar outros, fale com o suporte do Equilibra.gov para ampliar o plano.',
                422,
            );
        }
    }
}
