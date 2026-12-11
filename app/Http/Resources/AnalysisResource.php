<?php

namespace App\Http\Resources;

use App\Models\Analysis;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Analysis
 */
class AnalysisResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'contract_id' => $this->contract_id,
            'run_uuid' => $this->run_uuid,
            'scenario' => $this->scenario->value,
            'scenario_label' => $this->scenario->label(),
            'reference_year' => $this->reference_year,
            'tax_parameter_id' => $this->tax_parameter_id,
            'normative_status' => $this->normative_status?->value,
            'normative_status_label' => $this->normative_status?->label(),
            'calculable' => $this->calculable,
            'applicable' => $this->applicable,
            'direction' => $this->direction?->value,
            'direction_label' => $this->direction?->label(),
            'base_value' => $this->base_value,
            'tax_variation_percent' => $this->tax_variation_percent,
            'tax_variation_amount' => $this->tax_variation_amount,
            'labor_variation_amount' => $this->labor_variation_amount,
            'variation_percent' => $this->variation_percent,
            'variation_amount' => $this->variation_amount,
            'missing' => $this->missing,
            'inputs' => $this->inputs,
            'result' => $this->result,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
