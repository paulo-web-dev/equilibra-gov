<?php

namespace App\Domain\Rebalancing\Data;

use App\Domain\Support\Decimal;
use App\Enums\NormativeStatus;
use App\Enums\TaxScenario;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Snapshot of one row of parametros_tributarios, so the engine never touches
 * Eloquent. Rates are percentage points as decimal strings ("10.4000").
 */
final readonly class TaxRates
{
    public function __construct(
        public int $id,
        public TaxScenario $scenario,
        public NormativeStatus $normativeStatus,
        public string $description,
        public string $legalSource,
        public CarbonImmutable $validFrom,
        public ?CarbonImmutable $validUntil,
        public string $cbsRate,
        public string $ibsRate,
        /** Redutor de compras governamentais (%). */
        public string $reducer,
        /** Share of the ISS/ICMS rates still in force in the year (%): 100 until 2028. */
        public string $issIcmsFactor,
    ) {}

    /** CBS + IBS, percentage points. */
    public function combinedRate(): string
    {
        return Decimal::add($this->cbsRate, $this->ibsRate);
    }

    /** (CBS + IBS) × (1 − redutor), percentage points. */
    public function effectiveGovernmentRate(): string
    {
        return Decimal::mul($this->combinedRate(), Decimal::sub('1', Decimal::fraction($this->reducer)));
    }

    public function covers(CarbonInterface $date): bool
    {
        return $this->validFrom->lte($date) && ($this->validUntil === null || $this->validUntil->gte($date));
    }

    public function isProvisional(): bool
    {
        return $this->normativeStatus !== NormativeStatus::InForce;
    }
}
