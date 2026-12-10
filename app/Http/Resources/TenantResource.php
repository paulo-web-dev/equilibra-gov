<?php

namespace App\Http\Resources;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Tenant
 */
class TenantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'subtype' => $this->subtype?->value,
            'subtype_label' => $this->subtype?->label(),
            'legal_name' => $this->legal_name,
            'cnpj' => $this->formattedCnpj(),
            'city' => $this->city,
            'ibge_city_code' => $this->ibge_city_code,
            'state' => $this->state->value,
        ];
    }
}
