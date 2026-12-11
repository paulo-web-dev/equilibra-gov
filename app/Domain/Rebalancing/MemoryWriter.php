<?php

namespace App\Domain\Rebalancing;

/**
 * Builds the numbered, human-readable calculation memory (pt-BR) that goes
 * into the report. Steps are numbered continuously across sections.
 */
final class MemoryWriter
{
    /** @var list<string> */
    private array $lines = [];

    private int $step = 0;

    public function header(string $text): void
    {
        $this->lines[] = $text;
    }

    public function section(string $title): void
    {
        $this->lines[] = "— {$title} —";
    }

    public function step(string $format, string ...$values): void
    {
        $this->lines[] = sprintf('%d. ', ++$this->step).sprintf($format, ...$values);
    }

    /** @return list<string> */
    public function lines(): array
    {
        return $this->lines;
    }
}
