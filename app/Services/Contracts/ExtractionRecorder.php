<?php

namespace App\Services\Contracts;

use App\Domain\Extraction\Data\ExtractedValue;
use App\Domain\Extraction\Data\ExtractionResult;
use App\Domain\Extraction\FieldConsolidator;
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
 * catalog field, each with the evidence of the document it came from.
 *
 * Several documents of the same draft are consolidated with FieldConsolidator
 * (the document best suited to each field wins). A field reviewed or changed
 * by a person is never touched. A field missing from every document says
 * which documents were read. When the current value came from another
 * source (Receita, IBGE, BDI, ECF), only the AI evidence is updated — the
 * enrichment that runs next applies the priority between sources.
 */
final class ExtractionRecorder
{
    public function record(ContractDocument $document, ExtractionResult $result): Contract
    {
        return DB::transaction(function () use ($document, $result) {
            $this->recordType($document, $result);

            $contract = $document->contract;

            if ($contract === null) {
                $contract = new Contract;
                $contract->status = ContractStatus::Draft; // not mass assignable
                $contract->save();
            }

            if ($document->contract_id === null) {
                $document->contract()->associate($contract);
            }

            $existing = $contract->extractedFields()->with('document')->get()->keyBy('field');

            foreach ($result->values as $key => $extracted) {
                $this->recordField($contract, $document, $key, $extracted, $existing->get($key));
            }

            $this->listDocumentsOfMissingFields($contract, $document);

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

    /**
     * A field no document has: its reason names every document read, not the
     * reason given by the first one.
     */
    private function listDocumentsOfMissingFields(Contract $contract, ContractDocument $current): void
    {
        $read = $contract->documents()
            ->where('extraction_status', ExtractionStatus::Completed)
            ->whereKeyNot($current->id)
            ->orderBy('id')
            ->get()
            ->push($current);

        if ($read->count() < 2) {
            return;
        }

        $contract->extractedFields()
            ->whereNull('ai_value')
            ->whereNull('ai_raw_value') // an unreadable value keeps its own explanation
            ->whereNull('reviewed_at')
            ->where('source', FieldSource::Ai->value)
            ->update(['ai_reason' => FieldConsolidator::missingReason(
                $read->map(fn (ContractDocument $d) => ['name' => $d->original_name, 'type' => $d->type])->all(),
            )]);
    }

    private function recordType(ContractDocument $document, ExtractionResult $result): void
    {
        $document->detected_type = $result->detectedType;
        $document->detected_type_reason = $result->detectedTypeReason;

        if ($document->type === null && $result->detectedType !== null) {
            $document->type = $result->detectedType;
            $document->type_source = 'ia';
        }
    }

    private function recordField(Contract $contract, ContractDocument $document, string $key, ExtractedValue $extracted, ?ExtractedField $field): void
    {
        $evidence = [
            'contract_document_id' => $document->id,
            'ai_value' => $extracted->value,
            'ai_raw_value' => $extracted->rawValue,
            'ai_confidence' => $extracted->confidence,
            'ai_excerpt' => $extracted->excerpt,
            'ai_page' => $extracted->page,
            'ai_reason' => $extracted->reason,
        ];
        $origin = ['source' => FieldSource::Ai, 'source_detail' => self::detail($document, $extracted->page), 'confidence' => $extracted->confidence];

        if ($field === null) {
            $field = ExtractedField::create(['contract_id' => $contract->id, 'field' => $key, 'value' => $extracted->value, ...$evidence, ...$origin]);
            $this->revision($field, null, $extracted, $origin);

            return;
        }

        if ($field->isReviewed() || $field->source === FieldSource::User) {
            return;
        }

        $better = FieldConsolidator::prefers(
            $key,
            $extracted,
            $document->type,
            $field->ai_value !== null,
            $field->document?->type,
            $field->ai_confidence,
        );

        if (! $better) {
            return;
        }

        if ($field->source !== FieldSource::Ai && $field->value !== null) {
            $field->update($evidence); // another source holds the value; the enrichment decides

            return;
        }

        $previous = $field->value;
        $field->update(['value' => $extracted->value, ...$evidence, ...$origin]);

        if ($previous !== $extracted->value) {
            $this->revision($field, $previous, $extracted, $origin);
        }
    }

    /** @param array<string, mixed> $origin */
    private function revision(ExtractedField $field, ?string $previous, ExtractedValue $extracted, array $origin): void
    {
        if (! $extracted->found()) {
            return;
        }

        ExtractedFieldRevision::create([
            'extracted_field_id' => $field->id,
            'user_id' => null,
            'previous_value' => $previous,
            'new_value' => $extracted->value,
            ...$origin,
        ]);
    }

    private static function detail(ContractDocument $document, ?int $page): string
    {
        $type = $document->type?->label() ?? 'tipo não identificado';

        return "Documento \"{$document->original_name}\" ({$type})".($page === null ? '' : ", p. {$page}");
    }
}
