<?php

namespace App\Services\Extraction;

use App\Domain\Extraction\Data\TriageResult;

/** Outcome of the triage of one file: the result, or why there was none. */
final readonly class Screening
{
    public function __construct(
        public ?TriageResult $result,
        /** Why the file was not triaged (disabled, too big, failure); null when triaged. */
        public ?string $note = null,
    ) {}

    public function skip(): bool
    {
        return $this->result?->skip() ?? false;
    }
}
