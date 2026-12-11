<?php

namespace App\Jobs;

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Domain\Extraction\Exceptions\ExtractionRefused;
use App\Domain\Extraction\ExtractionBatch;
use App\Enums\ExtractionStatus;
use App\Models\ContractDocument;
use App\Services\Contracts\ContractEnricher;
use App\Services\Contracts\ExtractionRecorder;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Checks a Message Batches API extraction and records the draft when it is
 * done. While the batch is processing, it schedules itself again with a
 * growing delay (60 s, 120 s… up to 15 min); after 26 h it gives up (batches
 * expire in 24 h). A refusal in the batch — where server-side fallback is not
 * offered — is retried once directly, with the fallback.
 */
class CollectExtractionBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $documentId,
        public readonly int $attempt = 1,
    ) {}

    public function handle(TenantContext $tenants, ExtractionBatch $batches, ContractExtractor $extractor, ExtractionRecorder $recorder, ContractEnricher $enricher): void
    {
        $tenants->runAs($this->tenantId, function () use ($batches, $extractor, $recorder, $enricher) {
            $document = ContractDocument::query()->with('contract')->find($this->documentId);

            if ($document === null || $document->extraction_status !== ExtractionStatus::Batched || $document->extraction_batch_id === null) {
                return;
            }

            try {
                $result = $batches->collect($document->extraction_batch_id, $document->batchCustomId());
            } catch (ExtractionRefused) {
                try {
                    $pdf = Storage::disk($document->disk)->get($document->path) ?? '';
                    $result = $extractor->extract(new ExtractionRequest($pdf, $document->type, $document->type_source === 'ia'));
                    $document->extraction_batch_id = null; // charged at the direct price
                } catch (ExtractionFailed $e) {
                    $this->fail($document, $e->getMessage());

                    return;
                }
            } catch (ExtractionFailed $e) {
                $this->fail($document, $e->getMessage());

                return;
            }

            if ($result === null) {
                $this->again($document);

                return;
            }

            $enricher->enrich($recorder->record($document, $result));
        });
    }

    private function again(ContractDocument $document): void
    {
        $config = config('equilibra.extraction');

        if ($document->extraction_batch_submitted_at?->lt(now()->subHours($config['batch_give_up_hours']))) {
            $this->fail($document, 'O lote da API do Claude não terminou em '.$config['batch_give_up_hours'].' h.');

            return;
        }

        $delay = min($config['batch_poll_seconds'] * 2 ** min($this->attempt, 10), $config['batch_max_poll_seconds']);

        self::dispatch($this->tenantId, $this->documentId, $this->attempt + 1)->delay(now()->addSeconds($delay));
    }

    private function fail(ContractDocument $document, string $message): void
    {
        $document->update(['extraction_status' => ExtractionStatus::Failed, 'extraction_error' => $message]);
    }

    public function failed(?Throwable $exception): void
    {
        app(TenantContext::class)->runAs($this->tenantId, function () use ($exception) {
            ContractDocument::query()->whereKey($this->documentId)->update([
                'extraction_status' => ExtractionStatus::Failed,
                'extraction_error' => 'Erro inesperado ao coletar o lote'.($exception ? ': '.$exception->getMessage() : '.'),
            ]);
        });
    }
}
