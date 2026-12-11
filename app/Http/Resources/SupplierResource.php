<?php

namespace App\Http\Resources;

use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Supplier
 */
class SupplierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cnpj' => $this->formattedCnpj(),
            'legal_name' => $this->legal_name,
            'trade_name' => $this->trade_name,
            'tax_regime' => $this->tax_regime?->value,
            'tax_regime_label' => $this->tax_regime?->label() ?? 'Não informado',
            'opts_regular_ibs_cbs' => $this->opts_regular_ibs_cbs,
            'city' => $this->city,
            'state' => $this->state?->value,
            'contracts_count' => $this->whenCounted('contracts'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
