<?php

namespace Tests\Support;

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Data\ExtractionResult;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Domain\Extraction\Exceptions\ExtractionRefused;
use App\Domain\Extraction\ExtractionBatch;

/**
 * Batch API stand-in: answers with the bound extractor after $pendingPolls
 * checks that return "still processing"; can refuse or fail instead.
 */
final class FakeExtractionBatch implements ExtractionBatch
{
    /** @var array<string, ExtractionRequest> batch id → request */
    public array $submitted = [];

    public int $polls = 0;

    public function __construct(
        private readonly ContractExtractor $extractor,
        public int $pendingPolls = 1,
        public bool $refuse = false,
        public ?string $failWith = null,
    ) {}

    public function submit(string $customId, ExtractionRequest $request): string
    {
        $id = 'msgbatch_'.count($this->submitted).'_'.$customId;
        $this->submitted[$id] = $request;

        return $id;
    }

    public function collect(string $batchId, string $customId): ?ExtractionResult
    {
        $this->polls++;

        if ($this->polls <= $this->pendingPolls) {
            return null;
        }

        if ($this->refuse) {
            throw new ExtractionRefused('A IA recusou a leitura do documento.');
        }

        if ($this->failWith !== null) {
            throw new ExtractionFailed($this->failWith);
        }

        return $this->extractor->extract($this->submitted[$batchId]);
    }
}
