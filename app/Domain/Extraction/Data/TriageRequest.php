<?php

namespace App\Domain\Extraction\Data;

final readonly class TriageRequest
{
    public function __construct(
        public string $fileName,
        /** Text of the first page; null when the page has no text layer (scanned). */
        public ?string $firstPageText = null,
        /** The whole PDF, sent only when there is no first-page text. */
        public ?string $pdf = null,
    ) {}
}
