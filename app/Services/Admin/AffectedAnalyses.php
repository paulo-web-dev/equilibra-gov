<?php

namespace App\Services\Admin;

use App\Enums\ContractStatus;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\MunicipalParameter;
use App\Models\TaxParameter;
use App\Models\User;
use App\Services\Contracts\ContractAnalyzer;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Platform task (admin): finds the reviewed contracts, in every tenant, whose
 * latest analysis depends on a global parameter, and runs a new analysis for
 * each one in its own tenant (append-only: the old runs stay).
 *
 * - Tax parameter: latest run with a row of the same scenario in a reference
 *   year inside the parameter's validity (rows that used it), or a run of the
 *   scenario of a contract still in force when the parameter starts (the
 *   analysis only covers years that have parameters: a new validity adds one).
 * - Municipal parameter: contracts of that IBGE code (the ISS base rule).
 */
class AffectedAnalyses
{
    public function __construct(
        private readonly ContractAnalyzer $analyzer,
        private readonly TenantContext $tenants,
    ) {}

    /** @return Collection<int, Contract> */
    public function forTax(TaxParameter $parameter): Collection
    {
        $fromYear = (int) $parameter->valid_from->format('Y');
        $untilYear = $parameter->valid_until !== null ? (int) $parameter->valid_until->format('Y') : PHP_INT_MAX;

        $scenarioRows = $this->latestRuns()->where('scenario', $parameter->scenario->value);
        $inRange = (clone $scenarioRows)->whereBetween('reference_year', [$fromYear, min($untilYear, 9999)])->pluck('contract_id')->unique();
        $withScenario = $scenarioRows->pluck('contract_id')->unique();
        $from = $parameter->valid_from->format('Y-m-d');

        return $this->reviewed(fn ($query) => $query->where(fn ($q) => $q
            ->whereIn('id', $inRange)
            ->orWhere(fn ($q) => $q->whereIn('id', $withScenario)
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from)))));
    }

    /** @return Collection<int, Contract> */
    public function forMunicipal(MunicipalParameter $parameter): Collection
    {
        return $this->reviewed(fn ($query) => $query->where('ibge_city_code', $parameter->ibge_city_code));
    }

    /**
     * @param  Collection<int, Contract>  $contracts
     * @return array{rerun: int, failed: int}
     */
    public function rerun(Collection $contracts, User $admin): array
    {
        $rerun = 0;
        $failed = 0;

        foreach ($contracts as $contract) {
            try {
                $this->tenants->runAs($contract->tenant_id, function () use ($contract, $admin) {
                    $this->analyzer->run(Contract::query()->findOrFail($contract->id), $admin);
                });
                $rerun++;
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        return ['rerun' => $rerun, 'failed' => $failed];
    }

    /** Analysis rows of the latest run of each contract, in every tenant. */
    private function latestRuns()
    {
        $latest = Analysis::withoutGlobalScope(TenantScope::class)
            ->selectRaw('max(id)')
            ->groupBy('contract_id');

        $runs = Analysis::withoutGlobalScope(TenantScope::class)
            ->whereIn('id', $latest)
            ->pluck('run_uuid');

        return Analysis::withoutGlobalScope(TenantScope::class)->whereIn('run_uuid', $runs);
    }

    /** @return Collection<int, Contract> */
    private function reviewed(callable $filter): Collection
    {
        $query = Contract::withoutGlobalScope(TenantScope::class)
            ->where('status', ContractStatus::Reviewed->value)
            ->orderBy('tenant_id')
            ->orderBy('id');

        $filter($query);

        return $query->get(['id', 'tenant_id', 'number', 'ibge_city_code']);
    }
}
