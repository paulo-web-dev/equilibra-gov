<?php

namespace App\Http\Resources;

use App\Models\Contract;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Money is serialized as decimal strings ("1500000.00"), dates as "Y-m-d".
 *
 * @mixin Contract
 */
class ContractResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'supplier' => SupplierResource::make($this->whenLoaded('supplier')),
            'number' => $this->number,
            'procurement_process' => $this->procurement_process,
            'pncp_control_number' => $this->pncp_control_number,
            'object' => $this->object,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'has_dedicated_labor' => $this->hasDedicatedLabor(),
            'total_value' => $this->total_value,
            'monthly_value' => $this->monthly_value,
            'signed_on' => $this->signed_on?->toDateString(),
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
