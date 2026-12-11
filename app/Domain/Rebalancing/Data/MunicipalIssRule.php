<?php

namespace App\Domain\Rebalancing\Data;

/**
 * Whether the municipality charges ISS on a price that includes IBS/CBS
 * ("ISS com") or not ("ISS sem"), and whether its treasury confirmed it.
 */
final readonly class MunicipalIssRule
{
    public function __construct(
        public bool $includesIbsCbs,
        public bool $confirmed,
        public string $source,
    ) {}
}
