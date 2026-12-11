<?php

namespace Tests\Support;

use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\ExtractionTokenCounter;

/** 10.000 input tokens per document, plus 1 per byte (so files differ). */
final class FakeTokenCounter implements ExtractionTokenCounter
{
    /** @var list<ExtractionRequest> */
    public array $calls = [];

    public function countInputTokens(ExtractionRequest $request): int
    {
        $this->calls[] = $request;

        return 10000 + strlen($request->pdf);
    }
}
