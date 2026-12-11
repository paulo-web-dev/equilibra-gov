<?php

namespace App\Jobs;

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Enums\ContractStatus;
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
 * Extracts the data of one uploaded document, records the contract draft and
 * enriches it (Receita via BrasilAPI, IBGE) — the enrichment never fails the job.
 *
 * Carries ids, not models: restoring a tenant-scoped model happens before the
 * tenant is in context and would fail closed. The SDK already retries
 * transient API errors, so a failed extraction is final (status "falhou")
 * and the user can upload again or fill the fields by hand.
 */
class ExtractContractDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $documentId,
    ) {}

    public function handle(TenantContext $tenants, ContractExtractor $extractor, ExtractionRecorder $recorder, ContractEnricher $enricher): void
    {
        $tenants->runAs($this->tenantId, function () use ($extractor, $recorder, $enricher) {
            $document = ContractDocument::query()->with('contract')->find($this->documentId);

            if ($document === null || $document->extraction_status === ExtractionStatus::Completed) {
                return;
            }

            if ($document->contract?->status === ContractStatus::Reviewed) {
                $document->update(['extraction_status' => ExtractionStatus::Skipped]);

                return;
            }

            $document->update(['extraction_status' => ExtractionStatus::Processing, 'extraction_error' => null]);

            try {
                $result = $extractor->extract(new ExtractionRequest(
                    pdf: Storage::disk($document->disk)->get($document->path) ?? '',
                    documentType: $document->type,
                ));
            } catch (ExtractionFailed $e) {
                $document->update(['extraction_status' => ExtractionStatus::Failed, 'extraction_error' => $e->getMessage()]);

                return;
            }

            $contract = $recorder->record($document, $result);

            $enricher->enrich($contract); // catches its own failures (they become alerts)
        });
    }

    public function failed(?Throwable $exception): void
    {
        app(TenantContext::class)->runAs($this->tenantId, function () use ($exception) {
            ContractDocument::query()->whereKey($this->documentId)->update([
                'extraction_status' => ExtractionStatus::Failed,
                'extraction_error' => 'Erro inesperado na extração'.($exception ? ': '.$exception->getMessage() : '.'),
            ]);
        });
    }
}
