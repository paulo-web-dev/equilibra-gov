<?php

namespace App\Domain\Extraction\Data;

use App\Enums\DocumentType;

/**
 * Every field of the catalog, found or not, the document type the AI
 * identified, and what the call cost.
 */
final readonly class ExtractionResult
{
    /**
     * @param  array<string, ExtractedValue>  $values  keyed by field key, one per catalog field
     */
    public function __construct(
        public array $values,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $cacheReadTokens = 0,
        public int $cacheCreationTokens = 0,
        /** Type identified by the AI (may differ from the informed one). */
        public ?DocumentType $detectedType = null,
        public ?string $detectedTypeReason = null,
    ) {}

    public function get(string $key): ?ExtractedValue
    {
        return $this->values[$key] ?? null;
    }
}
