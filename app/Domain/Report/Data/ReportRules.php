<?php

namespace App\Domain\Report\Data;

/**
 * Criteria and deadlines used by the recommendation, read from
 * config/equilibra.php (report + rebalancing) with their sources.
 */
final readonly class ReportRules
{
    public function __construct(
        /** Below this balance (R$), the contract is low priority. */
        public string $priorityBalanceThreshold,
        /** Estimated cost (R$) of instructing one rebalancing process. */
        public string $instructionCost,
        public string $prioritySource,
        /** Y-m-d: first competence with CBS/IBS effects. */
        public string $reformStart,
        /** Y-m-d: publication of LC 214/2025 (proposals after it are outside arts. 373–377). */
        public string $proposalCutoff,
        public int $decisionDays,
        /** Y-m-d: deadline of the 6x1 amendment. */
        public string $laborAmendmentDeadline,
        public string $laborAmendmentSource,
    ) {}

    /**
     * @param  array<string, mixed>  $report  config('equilibra.report')
     * @param  array<string, mixed>  $rebalancing  config('equilibra.rebalancing')
     */
    public static function fromConfig(array $report, array $rebalancing): self
    {
        return new self(
            priorityBalanceThreshold: (string) $report['priority_balance_threshold'],
            instructionCost: (string) $report['instruction_cost'],
            prioritySource: (string) $report['priority_source'],
            reformStart: (string) $report['reform_start'],
            proposalCutoff: (string) $rebalancing['reform_publication_date'],
            decisionDays: (int) $report['decision_days'],
            laborAmendmentDeadline: (string) $report['labor_amendment_deadline'],
            laborAmendmentSource: (string) $report['labor_amendment_source'],
        );
    }
}
