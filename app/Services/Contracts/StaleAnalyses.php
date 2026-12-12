<?php

namespace App\Services\Contracts;

use App\Enums\ContractStatus;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Contract;
use App\Models\User;
use App\Services\Platform\PlanUsage;
use Illuminate\Support\Collection;

/**
 * Contracts of the current tenant whose latest analysis no longer matches
 * the data the client changed afterwards (regime, cumulative revenue,
 * employee: ContractAnalyzer::staleness), and the rerun of all of them
 * (append-only, within the plan limits).
 */
final class StaleAnalyses
{
    public function __construct(
        private readonly ContractAnalyzer $analyzer,
        private readonly PlanUsage $plan,
    ) {}

    /** @return Collection<int, array{contract: Contract, changes: list<array{field: string, label: string, from: string, to: string}>}> */
    public function list(): Collection
    {
        return Contract::query()
            ->with('supplier')
            ->where('status', ContractStatus::Reviewed)
            ->whereHas('analyses')
            ->orderBy('number')
            ->get()
            ->map(fn (Contract $contract) => ['contract' => $contract, 'changes' => $this->analyzer->staleness($contract)])
            ->filter(fn (array $row) => $row['changes'] !== [])
            ->values();
    }

    /** @return array{done: list<string>, refused: list<string>} contract numbers redone, and the refusals with the reason */
    public function rerun(User $user): array
    {
        $done = [];
        $refused = [];

        foreach ($this->list() as ['contract' => $contract]) {
            try {
                $this->plan->ensureCanAnalyze($contract);
            } catch (BusinessRuleViolation $e) {
                $refused[] = "{$contract->number}: {$e->getMessage()}";

                continue;
            }

            $this->analyzer->run($contract, $user);
            $done[] = (string) $contract->number;
        }

        return ['done' => $done, 'refused' => $refused];
    }
}
