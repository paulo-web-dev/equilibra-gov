<?php

namespace App\Services\Reports;

use App\Domain\Report\RecommendationEngine;
use App\Enums\ContractStatus;
use App\Enums\ReportCategory;
use App\Models\Contract;
use App\Models\Tenant;
use App\Support\Cnpj;
use Illuminate\Support\Carbon;

/**
 * The public body's portfolio: every contract of the current tenant with the
 * recommendation of its latest analysis, grouped as "reduzir de ofício",
 * "aguardar pedido", "sem efeito" and "faltam dados", each group ordered by
 * the impact in R$ (absolute value of the tax variation, largest first).
 */
final class PortfolioReportBuilder
{
    public function __construct(
        private readonly ContractReportBuilder $contracts,
        private readonly RecommendationEngine $engine,
    ) {}

    /** @return array<string, mixed> */
    public function build(Tenant $tenant): array
    {
        $groups = array_fill_keys(array_map(fn (ReportCategory $c) => $c->value, ReportCategory::cases()), []);

        foreach (Contract::query()->with('supplier')->orderBy('id')->get() as $contract) {
            $row = $this->row($contract, $tenant);
            $groups[$row['category']][] = $row;
        }

        $result = [];

        foreach (ReportCategory::cases() as $category) {
            $rows = $groups[$category->value];
            usort($rows, fn (array $a, array $b) => bccomp($this->abs($b['impact_amount']), $this->abs($a['impact_amount']), 2) ?: $a['contract_id'] <=> $b['contract_id']);

            $result[] = [
                'category' => $category->value,
                'label' => $category->label(),
                'description' => $category->description(),
                'count' => count($rows),
                'total_impact_amount' => array_reduce($rows, fn (string $sum, array $r) => bcadd($sum, $r['impact_amount'] ?? '0', 2), '0.00'),
                'total_base_value' => array_reduce($rows, fn (string $sum, array $r) => bcadd($sum, $r['base_value'] ?? '0', 2), '0.00'),
                'contracts' => $rows,
            ];
        }

        return [
            'meta' => ['generated_at' => Carbon::now()->toIso8601String()],
            'public_body' => [
                'name' => $tenant->legal_name,
                'subtype_label' => $tenant->subtype?->label(),
                'cnpj' => Cnpj::format($tenant->cnpj),
            ],
            'totals' => [
                'contracts' => array_sum(array_column($result, 'count')),
                'reduction_amount' => $result[0]['total_impact_amount'],
                'increase_amount' => $result[1]['total_impact_amount'],
            ],
            'groups' => $result,
            'disclaimer' => ContractReportBuilder::DISCLAIMER,
        ];
    }

    /** @return array<string, mixed> */
    private function row(Contract $contract, Tenant $tenant): array
    {
        $analyses = $contract->status === ContractStatus::Reviewed ? ContractReportBuilder::latestRun($contract) : collect();
        $input = $this->contracts->recommendationInput($contract, $tenant, $analyses);
        $recommendation = $this->engine->recommend($input);
        $main = $input->principal !== null && $input->principal->calculable ? $input->principal : ($input->alternative?->calculable ? $input->alternative : null);
        $counts = in_array($recommendation->category, [ReportCategory::Reduce, ReportCategory::AwaitRequest], true);

        return [
            'contract_id' => $contract->id,
            'number' => $contract->number,
            'object' => $contract->object,
            'status' => $contract->status->value,
            'supplier' => $contract->supplier?->legal_name,
            'contracting_party' => $contract->contracting_party_name,
            'tax_regime' => $contract->supplier?->tax_regime?->value,
            'tax_regime_label' => $contract->supplier?->tax_regime?->label() ?? 'Não informado',
            'ends_on' => $contract->ends_on?->toDateString(),
            'base_value' => $input->baseValue,
            'base_value_source' => $input->baseValueSource,
            'category' => $recommendation->category->value,
            'actor' => $recommendation->actor->value,
            'actor_label' => $recommendation->actor->label(),
            'scenario' => $main?->scenario->value,
            'reference_year' => $main?->year,
            // Only contracts with something to do carry an impact; reference values elsewhere.
            'impact_percent' => $counts ? $main?->taxVariationPercent : null,
            'impact_amount' => $counts ? $main?->taxVariationAmount : null,
            'reference_percent' => $counts ? null : $main?->taxVariationPercent,
            'labor_increase_percent' => $input->laborIncreasePercent,
            'priority' => $recommendation->priority,
            'summary' => $recommendation->summary,
        ];
    }

    private function abs(?string $amount): string
    {
        return $amount === null ? '0' : ltrim($amount, '-');
    }
}
