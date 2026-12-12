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
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'category' => $this->category?->value,
            'category_label' => $this->category?->label(),
            'has_dedicated_labor' => $this->hasDedicatedLabor(),
            'total_value' => $this->total_value,
            'monthly_value' => $this->monthly_value,
            'signed_on' => $this->signed_on?->toDateString(),
            'starts_on' => $this->starts_on?->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'balance_value' => $this->balance_value,
            'balance_reference_date' => $this->balance_reference_date?->toDateString(),
            'proposal_date' => $this->proposal_date?->toDateString(),
            'ibge_city_code' => $this->ibge_city_code,
            'city' => $this->city,
            'state' => $this->state,
            'iss_rate' => $this->iss_rate,
            'bdi_rate' => $this->bdi_rate,
            'pis_rate' => $this->pis_rate,
            'cofins_rate' => $this->cofins_rate,
            'pis_cofins_rate' => $this->pis_cofins_rate,
            'cprb_rate' => $this->cprb_rate,
            'irpj_csll_rate' => $this->irpj_csll_rate,
            'profit_rate' => $this->profit_rate,
            'overhead_rate' => $this->overhead_rate,
            'materials_share' => $this->materials_share,
            'labor_share' => $this->labor_share,
            'cct_weekly_hours' => $this->cct_weekly_hours,
            'cct_monthly_divisor' => $this->cct_monthly_divisor,
            'adjustment_clause' => $this->adjustment_clause,
            'revision_clause' => $this->revision_clause,
            'risk_matrix_clause' => $this->risk_matrix_clause,
            'tax_risk_assigned_to_contractor' => $this->tax_risk_assigned_to_contractor,
            'has_employee' => $this->has_employee,
            'has_employee_label' => match ($this->has_employee) {
                true => 'Sim', false => 'Não', default => 'Não informado'
            },
            // Business module: what the company keeps about the contract it executes.
            'contracting_party_name' => $this->contracting_party_name,
            'contracting_party_cnpj' => $this->contracting_party_cnpj,
            'employee_count' => $this->employee_count,
            'real_profit_cumulative_revenue' => $this->real_profit_cumulative_revenue,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'enrichment' => $this->enrichment,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
