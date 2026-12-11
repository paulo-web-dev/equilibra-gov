<?php

namespace App\Domain\Extraction;

use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Data\ExtractionResult;
use App\Domain\Extraction\Exceptions\ExtractionFailed;

/**
 * Reads a contract document and returns every field of the FieldCatalog with
 * value, confidence and the literal evidence (excerpt + page). A field that is
 * not in the document comes back null with the reason — never guessed.
 */
interface ContractExtractor
{
    /**
     * @throws ExtractionFailed
     */
    public function extract(ExtractionRequest $request): ExtractionResult;
}
