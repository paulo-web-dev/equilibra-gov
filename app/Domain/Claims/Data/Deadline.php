<?php

namespace App\Domain\Claims\Data;

/**
 * One deadline of a company's filing, with the countdown from "today".
 */
final readonly class Deadline
{
    public const OVERDUE = 'vencido';

    public const URGENT = 'urgente';    // up to 7 days

    public const SOON = 'proximo';      // up to 30 days

    public const LATER = 'futuro';

    public const UNDATED = 'sem_data';

    public function __construct(
        public string $key,
        public string $label,
        /** Legal basis or where the date comes from. */
        public string $rule,
        /** legal | orgao | contrato | estimado | sem_data */
        public string $nature,
        public ?string $due = null,
        public ?int $daysLeft = null,
        public string $level = self::UNDATED,
    ) {}

    /** Overdue or due within 30 days: shows on the dashboard. */
    public function isPressing(): bool
    {
        return in_array($this->level, [self::OVERDUE, self::URGENT, self::SOON], true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'rule' => $this->rule,
            'nature' => $this->nature,
            'due' => $this->due,
            'days_left' => $this->daysLeft,
            'level' => $this->level,
        ];
    }
}
