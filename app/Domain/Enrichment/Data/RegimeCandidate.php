<?php

namespace App\Domain\Enrichment\Data;

use App\Enums\Confidence;
use App\Enums\FieldSource;
use App\Enums\TaxRegime;

/** A regime proposed by one source, with why. */
final readonly class RegimeCandidate
{
    public function __construct(
        public TaxRegime $regime,
        public FieldSource $source,
        public string $detail,
        public ?Confidence $confidence,
    ) {}
}
