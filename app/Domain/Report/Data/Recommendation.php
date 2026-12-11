<?php

namespace App\Domain\Report\Data;

use App\Enums\RebalancingActor;
use App\Enums\ReportCategory;

/**
 * How to proceed with one contract: who acts, the three-line executive
 * summary, the reasons, the rite step by step and the documents to request.
 */
final readonly class Recommendation
{
    public const PRIORITY_HIGH = 'prioritario';

    public const PRIORITY_LOW = 'baixa';

    /**
     * @param  array{who: string, impact: string, deadline: string}  $summary
     * @param  list<string>  $rationale
     * @param  list<string>  $steps
     * @param  list<string>  $documents
     * @param  list<string>  $notes
     * @param  list<array{action: string, due: string|null, when: string, nature: string, nature_label: string}>  $nextSteps  checklist with dates
     */
    public function __construct(
        public ReportCategory $category,
        public RebalancingActor $actor,
        public array $summary,
        public array $rationale,
        public array $steps,
        public array $documents,
        public ?string $priority = null,
        public ?string $priorityReason = null,
        public array $notes = [],
        public array $nextSteps = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'actor' => $this->actor->value,
            'actor_label' => $this->actor->label(),
            'summary' => $this->summary,
            'rationale' => $this->rationale,
            'steps' => $this->steps,
            'documents' => $this->documents,
            'priority' => $this->priority,
            'priority_label' => match ($this->priority) {
                self::PRIORITY_HIGH => 'Prioritário',
                self::PRIORITY_LOW => 'Prioridade baixa',
                default => null,
            },
            'priority_reason' => $this->priorityReason,
            'notes' => $this->notes,
            'next_steps' => $this->nextSteps,
        ];
    }
}
