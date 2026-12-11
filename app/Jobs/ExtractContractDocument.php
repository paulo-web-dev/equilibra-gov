<?php

namespace App\Jobs;

use App\Domain\Extraction\ContractExtractor;
use App\Domain\Extraction\Data\ExtractionRequest;
use App\Domain\Extraction\Exceptions\ExtractionFailed;
use App\Domain\Extraction\ExtractionBatch;
use App\Enums\ContractStatus;
use App\Enums\ExtractionStatus;
use App\Models\ContractDocument;
use App\Services\Contracts\ContractEnricher;
use App\Services\Contracts\ExtractionRecorder;
use App\Services\Extraction\DocumentScreener;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Extracts one uploaded document:
 *
 * 1. triage (small model, first page) when the user did not inform the type —
 *    engineering projects, memorials, opinions and session notices are skipped
 *    ("pulado_triagem") unless $force;
 * 2. full extraction — through the Message Batches API when enabled (half the
 *    price; CollectExtractionBatch picks the result up), or directly;
 * 3. the draft is recorded and enriched (Receita via BrasilAPI, IBGE) — the
 *    enrichment never fails the job.
 *
 * Carries ids, not models: restoring a tenant-scoped model happens before the
 * tenant is in context and would fail closed. The SDK already retries
 * transient API errors, so a failed extraction is final (status "falhou")
 * and the user can force it again or fill the fields by hand.
 */
class ExtractContractDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $documentId,
        /** Extract even when the triage says the document has no contract data. */
        public readonly bool $force = false,
    ) {}

    public function handle(
        TenantContext $tenants,
        DocumentScreener $screener,
        ContractExtractor $extractor,
        ExtractionBatch $batches,
        ExtractionRecorder $recorder,
        ContractEnricher $enricher,
    ): void {
        $tenants->runAs($this->tenantId, function () use ($screener, $extractor, $batches, $recorder, $enricher) {
            $document = ContractDocument::query()->with('contract')->find($this->documentId);

            if ($document === null || in_array($document->extraction_status, [ExtractionStatus::Completed, ExtractionStatus::Batched], true)) {
                return;
            }

            if ($document->contract?->status === ContractStatus::Reviewed) {
                $document->update(['extraction_status' => ExtractionStatus::Skipped]);

                return;
            }

            $document->update(['extraction_status' => ExtractionStatus::Processing, 'extraction_error' => null]);
            $pdf = Storage::disk($document->disk)->get($document->path) ?? '';
            $typeFromTriage = false;

            if ($document->type === null && $document->triage_category !== null) {
                // Forced after a triage: reuse it (no second call), keep only its type hint.
                $type = $document->triage_category->documentType();
                $document->fill(['type' => $type, 'type_source' => 'ia'])->save();
                $typeFromTriage = $type !== null;
            } elseif ($document->type === null) {
                $screening = $screener->screen($pdf, $document->original_name);
                $triage = $screening->result;

                $document->fill([
                    'triage_category' => $triage?->category,
                    'triage_reason' => $triage?->reason ?? $screening->note,
                    'triage_method' => $triage?->method,
                    'triage_model' => $triage?->model,
                    'triage_input_tokens' => $triage->inputTokens ?? 0,
                    'triage_output_tokens' => $triage->outputTokens ?? 0,
                ]);

                if ($screening->skip() && ! $this->force) {
                    $document->fill(['extraction_status' => ExtractionStatus::SkippedByTriage])->save();

                    return;
                }

                if ($triage?->category->documentType() !== null) {
                    $document->fill(['type' => $triage->category->documentType(), 'type_source' => 'ia']);
                    $typeFromTriage = true;
                }

                $document->save();
            }

            $request = new ExtractionRequest($pdf, $document->type, $typeFromTriage);

            try {
                if (config('equilibra.extraction.batch')) {
                    $document->update([
                        'extraction_batch_id' => $batches->submit($document->batchCustomId(), $request),
                        'extraction_batch_submitted_at' => now(),
                        'extraction_status' => ExtractionStatus::Batched,
                    ]);

                    CollectExtractionBatch::dispatch($this->tenantId, $document->id)
                        ->delay(now()->addSeconds(config('equilibra.extraction.batch_poll_seconds')));

                    return;
                }

                $result = $extractor->extract($request);
            } catch (ExtractionFailed $e) {
                $document->update(['extraction_status' => ExtractionStatus::Failed, 'extraction_error' => $e->getMessage()]);

                return;
            }

            $enricher->enrich($recorder->record($document, $result)); // the enrichment catches its own failures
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
