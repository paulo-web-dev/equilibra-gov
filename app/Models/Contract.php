<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ContractCategory;
use App\Enums\ContractStatus;
use App\Support\Cnpj;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * A contract between the tenant and one of its suppliers.
 *
 * Money is kept as decimal strings ("1500000.00"); use bcmath. The supplier
 * must belong to the same tenant — enforced by a composite foreign key
 * (tenant_id, supplier_id) and by request validation.
 *
 * Drafts (status "rascunho", created by an AI extraction) keep their working
 * values in extracted_fields and may have the columns below empty; a reviewed
 * contract ("conferido") always has supplier, number, object, category,
 * total value and start date.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $supplier_id
 * @property ContractStatus $status
 * @property string|null $number
 * @property string|null $procurement_process
 * @property string|null $pncp_control_number
 * @property string|null $object
 * @property ContractCategory|null $category
 * @property string|null $total_value
 * @property string|null $monthly_value
 * @property Carbon|null $signed_on
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property string|null $balance_value
 * @property Carbon|null $balance_reference_date
 * @property Carbon|null $proposal_date
 * @property string|null $ibge_city_code
 * @property string|null $city
 * @property string|null $state
 * @property string|null $iss_rate
 * @property string|null $materials_share
 * @property string|null $bdi_rate
 * @property string|null $pis_rate
 * @property string|null $cofins_rate
 * @property string|null $pis_cofins_rate
 * @property string|null $cprb_rate
 * @property string|null $irpj_csll_rate
 * @property string|null $profit_rate
 * @property string|null $overhead_rate
 * @property string|null $labor_share
 * @property string|null $cct_weekly_hours
 * @property string|null $cct_monthly_divisor
 * @property string|null $adjustment_clause
 * @property string|null $revision_clause
 * @property string|null $risk_matrix_clause
 * @property bool|null $tax_risk_assigned_to_contractor
 * @property bool|null $has_employee contractor has an employee in the execution (null = not informed)
 * @property Carbon|null $reviewed_at
 * @property int|null $reviewed_by
 * @property array<string, mixed>|null $enrichment
 */
class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'supplier_id',
        'contracting_party_name',
        'contracting_party_cnpj',
        'number',
        'procurement_process',
        'pncp_control_number',
        'object',
        'category',
        'total_value',
        'monthly_value',
        'signed_on',
        'starts_on',
        'ends_on',
        'balance_value',
        'balance_reference_date',
        'proposal_date',
        'ibge_city_code',
        'city',
        'state',
        'iss_rate',
        'bdi_rate',
        'pis_rate',
        'cofins_rate',
        'pis_cofins_rate',
        'cprb_rate',
        'irpj_csll_rate',
        'profit_rate',
        'overhead_rate',
        'materials_share',
        'labor_share',
        'cct_weekly_hours',
        'cct_monthly_divisor',
        'adjustment_clause',
        'revision_clause',
        'risk_matrix_clause',
        'tax_risk_assigned_to_contractor',
        'has_employee',
        'employee_count',
        'real_profit_cumulative_revenue',
    ];

    /** Manually typed contracts are reviewed by definition; drafts are set explicitly. */
    protected $attributes = [
        'status' => 'conferido',
        'contracting_party_name' => null,
        'contracting_party_cnpj' => null,
        'employee_count' => null,
        'real_profit_cumulative_revenue' => null,
    ];

    protected function casts(): array
    {
        return [
            'category' => ContractCategory::class,
            'total_value' => 'decimal:2',
            'monthly_value' => 'decimal:2',
            'signed_on' => DateOnly::class,
            'starts_on' => DateOnly::class,
            'ends_on' => DateOnly::class,
            'status' => ContractStatus::class,
            'balance_value' => 'decimal:2',
            'balance_reference_date' => DateOnly::class,
            'proposal_date' => DateOnly::class,
            'iss_rate' => 'decimal:4',
            'bdi_rate' => 'decimal:4',
            'pis_rate' => 'decimal:4',
            'cofins_rate' => 'decimal:4',
            'pis_cofins_rate' => 'decimal:4',
            'cprb_rate' => 'decimal:4',
            'irpj_csll_rate' => 'decimal:4',
            'profit_rate' => 'decimal:4',
            'overhead_rate' => 'decimal:4',
            'materials_share' => 'decimal:4',
            'labor_share' => 'decimal:4',
            'cct_weekly_hours' => 'decimal:2',
            'cct_monthly_divisor' => 'decimal:2',
            'tax_risk_assigned_to_contractor' => 'boolean',
            'has_employee' => 'boolean',
            'employee_count' => 'integer',
            'real_profit_cumulative_revenue' => 'boolean',
            'enrichment' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Contract $contract): void {
            $contract->assertConsistent();
        });
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return HasMany<ContractDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ContractDocument::class);
    }

    /**
     * @return HasMany<ExtractedField, $this>
     */
    public function extractedFields(): HasMany
    {
        return $this->hasMany(ExtractedField::class);
    }

    /**
     * @return HasMany<ContractorClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(ContractorClaim::class);
    }

    /**
     * @return HasMany<Analysis, $this>
     */
    public function analyses(): HasMany
    {
        return $this->hasMany(Analysis::class);
    }

    public function isDraft(): bool
    {
        return $this->status === ContractStatus::Draft;
    }

    /**
     * Contracts in force on the given date.
     *
     * @param  Builder<Contract>  $query
     */
    public function scopeActiveOn(Builder $query, CarbonInterface|string $date): void
    {
        $day = Carbon::parse($date)->toDateString();

        $query->whereDate('starts_on', '<=', $day)
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day));
    }

    public function isActiveOn(CarbonInterface|string $date): bool
    {
        $day = Carbon::parse($date)->startOfDay();

        return $this->starts_on !== null && $this->starts_on->lte($day) && ($this->ends_on === null || $this->ends_on->gte($day));
    }

    public function hasDedicatedLabor(): bool
    {
        return $this->category?->hasDedicatedLabor() ?? false;
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function contractingPartyCnpj(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null || trim($value) === '' ? null : Cnpj::normalize($value));
    }

    private function assertConsistent(): void
    {
        if ($this->contracting_party_cnpj !== null && ! Cnpj::isValid($this->contracting_party_cnpj)) {
            throw new InvalidArgumentException("CNPJ do órgão contratante inválido: {$this->contracting_party_cnpj}.");
        }

        if ($this->employee_count !== null && $this->employee_count < 0) {
            throw new InvalidArgumentException('A quantidade de empregados não pode ser negativa.');
        }

        if ($this->status === ContractStatus::Reviewed) {
            foreach (['supplier_id', 'number', 'object', 'category', 'total_value', 'starts_on'] as $required) {
                if ($this->getAttribute($required) === null) {
                    throw new InvalidArgumentException("Contrato conferido sem {$required}.");
                }
            }
        }

        foreach (['total_value', 'monthly_value', 'balance_value'] as $field) {
            $value = $this->getAttribute($field);

            if ($value !== null && bccomp((string) $value, '0', 2) < 0) {
                throw new InvalidArgumentException("{$field} não pode ser negativo.");
            }
        }

        if ($this->starts_on !== null && $this->ends_on !== null && $this->ends_on->lt($this->starts_on)) {
            throw new InvalidArgumentException('O fim da vigência não pode ser anterior ao início.');
        }
    }
}
