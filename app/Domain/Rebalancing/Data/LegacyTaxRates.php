<?php

namespace App\Domain\Rebalancing\Data;

use App\Domain\Support\Decimal;
use App\Enums\PisCofinsRegime;

/**
 * PIS/Cofins of the current system (the "antes"), percentage points. Comes
 * from config/equilibra.php — law, not code.
 */
final readonly class LegacyTaxRates
{
    public function __construct(
        public string $pisCumulative,
        public string $cofinsCumulative,
        public string $cumulativeSource,
        public string $pisNonCumulative,
        public string $cofinsNonCumulative,
        public string $nonCumulativeSource,
    ) {}

    /**
     * @param  array{cumulative: array{pis: string, cofins: string, source: string}, non_cumulative: array{pis: string, cofins: string, source: string}}  $config
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            pisCumulative: (string) $config['cumulative']['pis'],
            cofinsCumulative: (string) $config['cumulative']['cofins'],
            cumulativeSource: (string) $config['cumulative']['source'],
            pisNonCumulative: (string) $config['non_cumulative']['pis'],
            cofinsNonCumulative: (string) $config['non_cumulative']['cofins'],
            nonCumulativeSource: (string) $config['non_cumulative']['source'],
        );
    }

    public function pis(PisCofinsRegime $regime): string
    {
        return $regime === PisCofinsRegime::Cumulative ? $this->pisCumulative : $this->pisNonCumulative;
    }

    public function cofins(PisCofinsRegime $regime): string
    {
        return $regime === PisCofinsRegime::Cumulative ? $this->cofinsCumulative : $this->cofinsNonCumulative;
    }

    /** PIS + Cofins, percentage points. */
    public function combined(PisCofinsRegime $regime): string
    {
        return Decimal::add($this->pis($regime), $this->cofins($regime));
    }

    public function source(PisCofinsRegime $regime): string
    {
        return $regime === PisCofinsRegime::Cumulative ? $this->cumulativeSource : $this->nonCumulativeSource;
    }
}
