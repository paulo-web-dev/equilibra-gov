<?php

namespace App\Domain\Extraction\Data;

/**
 * Every field of the catalog, found or not, plus what the call cost.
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
    ) {}

    public function get(string $key): ?ExtractedValue
    {
        return $this->values[$key] ?? null;
    }
}
