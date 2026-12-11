<?php

namespace App\Domain\Extraction;

use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Exceptions\ExtractionFailed;

/** Input tokens an extraction would use (free counting endpoint), for estimates. */
interface ExtractionTokenCounter
{
    /**
     * @throws ExtractionFailed
     */
    public function countInputTokens(ExtractionRequest $request): int;
}
