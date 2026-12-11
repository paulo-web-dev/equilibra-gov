<?php

namespace App\Domain\Extraction\Data;

use App\Enums\DocumentType;

final readonly class ExtractionRequest
{
    public function __construct(
        /** Raw bytes of the PDF (text or scanned). */
        public string $pdf,
        /** Informed by the user; null = the AI identifies the type. */
        public ?DocumentType $documentType = null,
    ) {}
}
