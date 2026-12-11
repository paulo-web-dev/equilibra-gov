<?php

namespace App\Services\Contracts;

use App\Domain\Extraction\Data\ExtractionResult;
use App\Enums\ContractStatus;
use App\Enums\ExtractionStatus;
use App\Enums\FieldSource;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\ExtractedField;
use App\Models\ExtractedFieldRevision;
use Illuminate\Support\Facades\DB;

/**
 * Turns an extraction result into a contract draft with one ExtractedField per
 * catalog field. When the document belongs to an existing draft, it only fills
 * fields that are still empty and unreviewed — it never overwrites what a
 * person already checked or what another document already answered.
 */
final class ExtractionRecorder
{
    public function record(ContractDocument $document, ExtractionResult $result): Contract
    {
        return DB::transaction(function () use ($document, $result) {
            $contract = $document->contract;

            if ($contract === null) {
                $contract = new Contract;
                $contract->status = ContractStatus::Draft; // not mass assignable
                $contract->save();
            }

            if ($document->contract_id === null) {
                $document->contract()->associate($contract);
            }

            $existing = $contract->extractedFields()->get()->keyBy('field');

            foreach ($result->values as $key => $extracted) {
                $field = $existing->get($key);

                $evidence = [
                    'contract_document_id' => $document->id,
                    'ai_value' => $extracted->value,
                    'ai_raw_value' => $extracted->rawValue,
                    'ai_confidence' => $extracted->confidence,
                    'ai_excerpt' => $extracted->excerpt,
                    'ai_page' => $extracted->page,
                    'ai_reason' => $extracted->reason,
                ];

                $origin = ['source' => FieldSource::Ai, 'source_detail' => self::detail($document, $extracted->page)];

                if ($field === null) {
                    $field = ExtractedField::create(['contract_id' => $contract->id, 'field' => $key, 'value' => $extracted->value, ...$evidence, ...$origin]);
                    $previous = null;
                } elseif (! $field->isReviewed() && $field->value === null && $extracted->found()) {
                    $previous = $field->value;
                    $field->update(['value' => $extracted->value, ...$evidence, ...$origin]);
                } else {
                    continue;
                }

                if ($extracted->found()) {
                    ExtractedFieldRevision::create([
                        'extracted_field_id' => $field->id,
                        'user_id' => null,
                        'previous_value' => $previous,
                        'new_value' => $extracted->value,
                        ...$origin,
                    ]);
                }
            }

            $document->fill([
                'extraction_status' => ExtractionStatus::Completed,
                'extraction_error' => null,
                'extraction_model' => $result->model,
                'input_tokens' => $result->inputTokens,
                'output_tokens' => $result->outputTokens,
                'cache_read_tokens' => $result->cacheReadTokens,
                'cache_creation_tokens' => $result->cacheCreationTokens,
                'extracted_at' => now(),
            ])->save();

            return $contract;
        });
    }

    private static function detail(ContractDocument $document, ?int $page): string
    {
        return "Documento \"{$document->original_name}\" ({$document->type->label()})".($page === null ? '' : ", p. {$page}");
    }
}
