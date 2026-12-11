<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Domain\Rebalancing\Data\TaxRates;
use App\Enums\NormativeStatus;
use App\Enums\TaxScenario;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\TaxParameterFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * IBS/CBS parameters valid for a period and scenario. Values live only in the
 * database — the calculation engine must never hardcode a rate.
 *
 * Global reference data (not tenant-scoped). Rates are percentages kept as
 * decimal strings ("10.4000"); do the math with bcmath, never floats.
 *
 * @property int $id
 * @property TaxScenario $scenario
 * @property string $description
 * @property Carbon $valid_from
 * @property Carbon|null $valid_until
 * @property string $cbs_rate
 * @property string $ibs_rate
 * @property string $government_purchase_reducer
 * @property string $iss_icms_factor
 * @property NormativeStatus $normative_status
 * @property string $legal_source
 */
class TaxParameter extends Model
{
    /** @use HasFactory<TaxParameterFactory> */
    use HasFactory;

    protected $table = 'parametros_tributarios';

    protected $fillable = [
        'scenario',
        'description',
        'valid_from',
        'valid_until',
        'cbs_rate',
        'ibs_rate',
        'government_purchase_reducer',
        'iss_icms_factor',
        'normative_status',
        'legal_source',
    ];

    protected function casts(): array
    {
        return [
            'scenario' => TaxScenario::class,
            'normative_status' => NormativeStatus::class,
            'valid_from' => DateOnly::class,
            'valid_until' => DateOnly::class,
            'cbs_rate' => 'decimal:4',
            'ibs_rate' => 'decimal:4',
            'government_purchase_reducer' => 'decimal:4',
            'iss_icms_factor' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (TaxParameter $parameter): void {
            $parameter->assertConsistent();
        });
    }

    /**
     * Parameters in force on the given date for the given scenario.
     *
     * @param  Builder<TaxParameter>  $query
     */
    public function scopeEffectiveOn(Builder $query, CarbonInterface|string $date, TaxScenario $scenario = TaxScenario::Primary): void
    {
        $day = Carbon::parse($date)->toDateString();

        $query->where('scenario', $scenario->value)
            ->whereDate('valid_from', '<=', $day)
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $day));
    }

    public static function findEffective(CarbonInterface|string $date, TaxScenario $scenario = TaxScenario::Primary): ?self
    {
        return static::query()->effectiveOn($date, $scenario)->first();
    }

    /** Combined IBS + CBS nominal rate, as a percentage string. */
    public function combinedRate(): string
    {
        return bcadd($this->cbs_rate, $this->ibs_rate, 4);
    }

    /** Immutable snapshot for the pure calculation engine (no Eloquent inside the math). */
    public function toTaxRates(): TaxRates
    {
        return new TaxRates(
            id: $this->id,
            scenario: $this->scenario,
            normativeStatus: $this->normative_status,
            description: $this->description,
            legalSource: $this->legal_source,
            validFrom: CarbonImmutable::instance($this->valid_from),
            validUntil: $this->valid_until === null ? null : CarbonImmutable::instance($this->valid_until),
            cbsRate: $this->cbs_rate,
            ibsRate: $this->ibs_rate,
            reducer: $this->government_purchase_reducer,
            issIcmsFactor: $this->iss_icms_factor,
        );
    }

    public function isProvisional(): bool
    {
        return $this->normative_status !== NormativeStatus::InForce;
    }

    private function assertConsistent(): void
    {
        foreach (['cbs_rate', 'ibs_rate', 'government_purchase_reducer', 'iss_icms_factor'] as $field) {
            $value = (string) $this->getAttribute($field);

            if (bccomp($value, '0', 4) < 0 || bccomp($value, '100', 4) > 0) {
                throw new InvalidArgumentException("{$field} deve estar entre 0 e 100 (percentual).");
            }
        }

        if ($this->valid_until !== null && $this->valid_until->lt($this->valid_from)) {
            throw new InvalidArgumentException('A vigência final não pode ser anterior à inicial.');
        }

        $overlaps = static::query()
            ->where('scenario', $this->scenario->value)
            ->when($this->exists, fn (Builder $q) => $q->whereKeyNot($this->getKey()))
            ->when($this->valid_until !== null, fn (Builder $q) => $q->whereDate('valid_from', '<=', $this->valid_until->toDateString()))
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $this->valid_from->toDateString()))
            ->exists();

        if ($overlaps) {
            throw new InvalidArgumentException(sprintf(
                'Já existe parâmetro do cenário "%s" com vigência sobreposta a partir de %s.',
                $this->scenario->value,
                $this->valid_from->toDateString(),
            ));
        }
    }
}
