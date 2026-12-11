<?php

namespace App\Domain\Rebalancing\Data;

use App\Domain\Support\Dates;
use Carbon\CarbonImmutable;

/**
 * Configurable rules of the rebalancing (config/equilibra.php).
 */
final readonly class RebalancingRules
{
    public function __construct(
        /** |variação| ≤ margem (p.p.) → neutro. */
        public string $neutralMargin,
        /** LC 214/2025 publication: proposals after it should already price the reform. */
        public CarbonImmutable $reformPublicationDate,
    ) {}

    /**
     * @param  array{neutral_margin: string, reform_publication_date: string}  $config
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            neutralMargin: (string) $config['neutral_margin'],
            reformPublicationDate: Dates::parse((string) $config['reform_publication_date']),
        );
    }
}
