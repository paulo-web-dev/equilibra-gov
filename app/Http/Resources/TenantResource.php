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
            'sphere' => $this->sphere?->value,
            'sphere_label' => $this->sphere?->label(),
            'plan' => $this->plan?->value,
            'plan_label' => $this->plan?->label(),
            'subscription_status' => $this->subscriptionStatus()->value,
            'subscription_status_label' => $this->subscriptionStatus()->label(),
            'subscription_ends_on' => $this->subscription_ends_on?->toDateString(),
            'read_only' => $this->isReadOnly(),
            // Business module: the company's own tax profile.
            'tax_regime' => $this->tax_regime?->value,
            'tax_regime_label' => $this->tax_regime?->label(),
            'cnae_code' => $this->cnae_code,
            'cnae_description' => $this->cnae_description,
            'max_contracts' => $this->max_contracts,
        ];
    }
}
