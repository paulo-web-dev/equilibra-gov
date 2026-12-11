<?php

namespace App\Models;

use App\Enums\NormativeStatus;
use App\Enums\RebalancingDirection;
use App\Enums\TaxScenario;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One engine result for a reviewed contract (scenario × reference year), with
 * the inputs used and the full result, calculation memory included. Rows of
 * the same run share run_uuid; reruns append, they never overwrite.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $contract_id
 * @property string $run_uuid
 * @property TaxScenario $scenario
 * @property int $reference_year
 * @property int|null $tax_parameter_id
 * @property NormativeStatus|null $normative_status
 * @property bool $calculable
 * @property bool|null $applicable
 * @property RebalancingDirection|null $direction
 * @property string|null $base_value
 * @property string|null $tax_variation_percent
 * @property string|null $tax_variation_amount
 * @property string|null $labor_variation_amount
 * @property string|null $variation_percent
 * @property string|null $variation_amount
 * @property array<string, mixed> $inputs
 * @property list<string> $missing
 * @property array<string, mixed>|null $result
 * @property int|null $created_by
 */
class Analysis extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'contract_id', 'run_uuid', 'scenario', 'reference_year', 'tax_parameter_id', 'normative_status',
        'calculable', 'applicable', 'direction', 'base_value', 'tax_variation_percent', 'tax_variation_amount',
        'labor_variation_amount', 'variation_percent', 'variation_amount', 'inputs', 'missing', 'result', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'scenario' => TaxScenario::class,
            'normative_status' => NormativeStatus::class,
            'direction' => RebalancingDirection::class,
            'calculable' => 'boolean',
            'applicable' => 'boolean',
            'reference_year' => 'integer',
            'base_value' => 'decimal:2',
            'tax_variation_percent' => 'decimal:4',
            'tax_variation_amount' => 'decimal:2',
            'labor_variation_amount' => 'decimal:2',
            'variation_percent' => 'decimal:4',
            'variation_amount' => 'decimal:2',
            'inputs' => 'array',
            'missing' => 'array',
            'result' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
