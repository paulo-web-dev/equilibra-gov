<?php

namespace App\Http\Resources;

use App\Enums\ExtractionStatus;
use App\Models\ContractDocument;
use App\Support\ExtractionCost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Never exposes the storage path: the file is downloaded through the API.
 *
 * @mixin ContractDocument
 */
class ContractDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'contract_id' => $this->contract_id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'type_source' => $this->type_source,
            'detected_type' => $this->detected_type?->value,
            'detected_type_label' => $this->detected_type?->label(),
            'detected_type_reason' => $this->detected_type_reason,
            'type_mismatch' => $this->type !== null && $this->detected_type !== null && $this->type !== $this->detected_type,
            'original_name' => $this->original_name,
            'size' => $this->size,
            'mime_type' => $this->mime_type,
            'sha256' => $this->sha256,
            'extraction' => [
                'status' => $this->extraction_status->value,
                'status_label' => $this->extraction_status->label(),
                'error' => $this->extraction_error,
                'model' => $this->extraction_model,
                'extracted_at' => $this->extracted_at?->toIso8601String(),
                'batch' => $this->extraction_batch_id !== null,
                'usage' => $this->input_tokens === null ? null : [
                    'input_tokens' => $this->input_tokens,
                    'output_tokens' => $this->output_tokens,
                    'cache_read_tokens' => $this->cache_read_tokens,
                    'cache_creation_tokens' => $this->cache_creation_tokens,
                    'estimated_cost_usd' => $this->estimatedCost(),
                ],
            ],
            'triage' => $this->triage_category === null && $this->triage_reason === null ? null : [
                'category' => $this->triage_category?->value,
                'category_label' => $this->triage_category?->label(),
                'skipped' => $this->extraction_status === ExtractionStatus::SkippedByTriage,
                'reason' => $this->triage_reason,
                'method' => $this->triage_method,
                'model' => $this->triage_model,
                'estimated_cost_usd' => ExtractionCost::triage($this->triage_input_tokens, $this->triage_output_tokens),
            ],
            'download_url' => route('api.contract-documents.file', $this->id),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    private function estimatedCost(): string
    {
        return ExtractionCost::estimate(
            (int) $this->input_tokens,
            (int) $this->output_tokens,
            (int) $this->cache_read_tokens,
            (int) $this->cache_creation_tokens,
            batch: $this->extraction_batch_id !== null,
        );
    }
}
