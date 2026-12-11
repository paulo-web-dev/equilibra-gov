<?php

namespace App\Http\Resources;

use App\Models\ExtractedField;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A field under review: current value, the AI answer with its evidence, and
 * who reviewed it. Booleans travel as JSON booleans; everything else as string.
 *
 * @mixin ExtractedField
 */
class ExtractedFieldResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $definition = $this->definition();

        return [
            'field' => $this->field,
            'label' => $definition->label,
            'type' => $definition->type->value,
            'choices' => $definition->choices === [] ? null : $definition->choices,
            'value' => ExtractedField::present($definition, $this->value),
            'source' => $this->source->value,
            'source_label' => $this->source->label(),
            'source_detail' => $this->source_detail,
            'confidence' => $this->confidence?->value,
            'confidence_label' => $this->confidence?->label(),
            'ai' => [
                'value' => ExtractedField::present($definition, $this->ai_value),
                'raw_value' => $this->ai_raw_value,
                'confidence' => $this->ai_confidence?->value,
                'confidence_label' => $this->ai_confidence?->label(),
                'excerpt' => $this->ai_excerpt,
                'page' => $this->ai_page,
                'reason' => $this->ai_reason,
                'document_id' => $this->contract_document_id,
            ],
            'corrected' => $this->corrected,
            'reviewed' => $this->isReviewed(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $this->reviewer ? ['id' => $this->reviewer->id, 'name' => $this->reviewer->name] : null),
            'revisions' => $this->whenLoaded('revisions', fn () => $this->revisions->map(fn ($r) => [
                'source' => $r->source->value,
                'source_label' => $r->source->label(),
                'source_detail' => $r->source_detail,
                'confidence' => $r->confidence?->value,
                'user_id' => $r->user_id,
                'previous_value' => ExtractedField::present($definition, $r->previous_value),
                'new_value' => ExtractedField::present($definition, $r->new_value),
                'created_at' => $r->created_at?->toIso8601String(),
            ])->all()),
        ];
    }
}
