<?php

namespace App\Domain\Extraction;

use App\Domain\Extraction\Data\TriageRequest;
use App\Domain\Extraction\Data\TriageResult;
use App\Domain\Extraction\Exceptions\ExtractionFailed;

/**
 * Cheap classification of a file from its first page, before the full
 * extraction: what kind of document it is and whether it is worth reading.
 */
interface DocumentTriage
{
    /**
     * @throws ExtractionFailed
     */
    public function triage(TriageRequest $request): TriageResult;
}
