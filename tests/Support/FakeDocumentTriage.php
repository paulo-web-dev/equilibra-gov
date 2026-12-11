<?php

namespace Tests\Support;

use App\Domain\Extraction\Data\TriageRequest;
use App\Domain\Extraction\Data\TriageResult;
use App\Domain\Extraction\DocumentTriage;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Enums\TriageCategory;

/**
 * Triage by file name: the first rule whose key appears in the name wins
 * (e.g. ['projeto' => TriageCategory::EngineeringProject]); otherwise $default.
 */
final class FakeDocumentTriage implements DocumentTriage
{
    /** @var list<TriageRequest> */
    public array $calls = [];

    /** @param array<string, TriageCategory> $rules */
    public function __construct(
        public array $rules = [],
        public TriageCategory $default = TriageCategory::Contract,
        public ?string $failWith = null,
    ) {}

    public function triage(TriageRequest $request): TriageResult
    {
        $this->calls[] = $request;

        if ($this->failWith !== null) {
            throw new ExtractionFailed($this->failWith);
        }

        $category = $this->default;

        foreach ($this->rules as $needle => $rule) {
            if (str_contains(mb_strtolower($request->fileName), $needle)) {
                $category = $rule;
                break;
            }
        }

        return new TriageResult(
            category: $category,
            reason: "\"{$request->fileName}\": {$category->label()}",
            method: $request->firstPageText !== null ? TriageResult::METHOD_TEXT : TriageResult::METHOD_PDF,
            model: 'claude-haiku-5-5',
            inputTokens: 1200,
            outputTokens: 150,
        );
    }
}
