<?php

namespace App\Services\Company;

use App\Domain\Claims\Data\Deadline;
use App\Enums\ClaimKind;
use App\Enums\ReportCategory;
use App\Enums\TenantType;
use App\Models\Contract;
use App\Models\ContractorClaim;
use App\Models\Tenant;
use App\Services\Claims\ClaimService;
use App\Services\Reports\PortfolioReportBuilder;
use Illuminate\Support\Carbon;

/**
 * The company's dashboard (Business module), over the same portfolio the
 * public body sees, in the contractor's words: contracts, amount to request
 * (tax burden rises), amount at risk of a reduction de ofício, and the
 * filings with their deadlines (pressing = overdue or due within 30 days).
 */
final class CompanyDashboardMetrics
{
    public function __construct(
        private readonly PortfolioReportBuilder $portfolio,
        private readonly ClaimService $claims,
    ) {}

    /** @return array<string, mixed> */
    public function build(Tenant $tenant, ?Carbon $today = null): array
    {
        $today ??= Carbon::today();
        $portfolio = $this->portfolio->build($tenant);
        $groups = collect($portfolio['groups'])->keyBy('category');
        $claims = ContractorClaim::query()->with('contract')->get()->groupBy('contract_id');

        $followUp = [];

        foreach ([ReportCategory::AwaitRequest, ReportCategory::Reduce] as $category) {
            $kind = ClaimKind::forCategory($category);

            foreach ($groups[$category->value]['contracts'] as $row) {
                $claim = ($claims[$row['contract_id']] ?? collect())->firstWhere('kind', $kind);
                $deadlines = $claim !== null
                    ? $this->claims->deadlines($claim, $today)
                    : $this->claims->pendingDeadlines(Contract::query()->findOrFail($row['contract_id']), $kind, $today);

                $followUp[] = [
                    ...$row,
                    'kind' => $kind->value,
                    'kind_label' => $kind->label(),
                    'kind_slug' => $kind->slug(),
                    'claim_status' => $claim?->status->value,
                    'claim_status_label' => $claim?->status->label() ?? 'Não iniciado',
                    'claim_status_tone' => $claim?->status->tone() ?? 'neutral',
                    'protocol_number' => $claim?->protocol_number,
                    'filed_on' => $claim?->filed_on?->toDateString(),
                    'deadlines' => array_map(fn (Deadline $d) => $d->toArray(), $deadlines),
                    'next_deadline' => collect($deadlines)->first(fn (Deadline $d) => $d->due !== null)?->toArray(),
                    'pressing' => count(array_filter($deadlines, fn (Deadline $d) => $d->isPressing())),
                ];
            }
        }

        usort($followUp, fn (array $a, array $b) => [$a['next_deadline'] === null, $a['next_deadline']['due'] ?? ''] <=> [$b['next_deadline'] === null, $b['next_deadline']['due'] ?? '']);

        $pressing = [];

        foreach ($followUp as $row) {
            foreach ($row['deadlines'] as $deadline) {
                if (in_array($deadline['level'], [Deadline::OVERDUE, Deadline::URGENT, Deadline::SOON], true)) {
                    $pressing[] = [...$deadline, 'contract_id' => $row['contract_id'], 'number' => $row['number'], 'kind_slug' => $row['kind_slug'], 'kind_label' => $row['kind_label']];
                }
            }
        }

        usort($pressing, fn (array $a, array $b) => $a['due'] <=> $b['due']);

        return [
            'kpis' => [
                'contracts' => $portfolio['totals']['contracts'],
                'to_request' => $groups[ReportCategory::AwaitRequest->value]['total_impact_amount'],
                'to_request_count' => $groups[ReportCategory::AwaitRequest->value]['count'],
                'at_risk' => ltrim($groups[ReportCategory::Reduce->value]['total_impact_amount'], '-'),
                'at_risk_count' => $groups[ReportCategory::Reduce->value]['count'],
                'pressing_deadlines' => count($pressing),
                'filed' => $claims->flatten()->filter(fn (ContractorClaim $c) => $c->status->isFiled() && ! $c->status->isDecided())->count(),
            ],
            'groups' => collect($portfolio['groups'])->map(fn (array $g) => [
                ...$g,
                'label' => ReportCategory::from($g['category'])->labelFor(TenantType::Company),
                'description' => ReportCategory::from($g['category'])->contractorDescription(),
            ])->values()->all(),
            'follow_up' => $followUp,
            'pressing' => $pressing,
        ];
    }
}
