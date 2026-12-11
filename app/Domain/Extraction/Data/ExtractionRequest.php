<?php

namespace App\Domain\Extraction\Data;

use App\Enums\DocumentType;

final readonly class ExtractionRequest
{
    public function __construct(
        /** Raw bytes of the PDF (text or scanned). */
        public string $pdf,
        public DocumentType $documentType,
    ) {}
}
