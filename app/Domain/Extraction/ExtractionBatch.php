<?php

namespace App\Domain\Extraction;

use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Data\ExtractionResult;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Domain\Extraction\Exceptions\ExtractionRefused;

/**
 * The same extraction through the Message Batches API (half the price,
 * answer within 24 h). Used by the queue, never by the interactive command.
 */
interface ExtractionBatch
{
    /**
     * Submits one document; returns the batch id.
     *
     * @throws ExtractionFailed
     */
    public function submit(string $customId, ExtractionRequest $request): string;

    /**
     * The result, or null while the batch is still processing.
     *
     * @throws ExtractionRefused the model declined (retry directly, with fallback)
     * @throws ExtractionFailed errored, expired or canceled
     */
    public function collect(string $batchId, string $customId): ?ExtractionResult;
}
