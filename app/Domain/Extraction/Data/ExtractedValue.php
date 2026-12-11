<?php

namespace App\Domain\Extraction\Data;

use App\Enums\Confidence;

/**
 * One field as returned by the extraction: the normalized value (or null with
 * a reason), how sure it is, and the literal excerpt + page that supports it.
 */
final readonly class ExtractedValue
{
    public function __construct(
        public string $key,
        public ?string $value,
        public ?Confidence $confidence,
        public ?string $excerpt,
        public ?int $page,
        public ?string $reason,
        /** What the model wrote before normalization (audit). */
        public ?string $rawValue = null,
    ) {}

    public static function missing(string $key, string $reason, ?string $rawValue = null): self
    {
        return new self($key, null, null, null, null, $reason, $rawValue);
    }

    public function found(): bool
    {
        return $this->value !== null;
    }
}
