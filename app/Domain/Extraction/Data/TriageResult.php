<?php

namespace App\Domain\Extraction\Data;

use App\Enums\TriageCategory;

final readonly class TriageResult
{
    public const METHOD_TEXT = 'texto_1a_pagina';

    public const METHOD_PDF = 'pdf_inteiro';

    /** Recognized without the model (a report made by Equilibra.gov itself): no tokens. */
    public const METHOD_LOCAL = 'reconhecido_sem_ia';

    public function __construct(
        public TriageCategory $category,
        /** Title or heading the classification was based on. */
        public string $reason,
        public string $method,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}

    public function skip(): bool
    {
        return $this->category->skip();
    }
}
