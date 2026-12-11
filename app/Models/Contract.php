<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\ContractCategory;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * A contract between the tenant and one of its suppliers.
 *
 * Money is kept as decimal strings ("1500000.00"); use bcmath. The supplier
 * must belong to the same tenant — enforced by a composite foreign key
 * (tenant_id, supplier_id) and by request validation.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $supplier_id
 * @property string $number
 * @property string|null $procurement_process
 * @property string|null $pncp_control_number
 * @property string $object
 * @property ContractCategory $category
 * @property string $total_value
 * @property string|null $monthly_value
 * @property Carbon|null $signed_on
 * @property Carbon $starts_on
 * @property Carbon|null $ends_on
 */
class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'supplier_id',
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

        return $this->starts_on->lte($day) && ($this->ends_on === null || $this->ends_on->gte($day));
    }

    public function hasDedicatedLabor(): bool
    {
        return $this->category->hasDedicatedLabor();
    }

    private function assertConsistent(): void
    {
        foreach (['total_value', 'monthly_value'] as $field) {
            $value = $this->getAttribute($field);

            if ($value !== null && bccomp((string) $value, '0', 2) < 0) {
                throw new InvalidArgumentException("{$field} não pode ser negativo.");
            }
        }

        if ($this->ends_on !== null && $this->ends_on->lt($this->starts_on)) {
            throw new InvalidArgumentException('O fim da vigência não pode ser anterior ao início.');
        }
    }
}
