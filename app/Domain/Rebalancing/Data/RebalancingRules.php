<?php

namespace App\Domain\Rebalancing\Data;

use App\Domain\Support\Dates;
use Carbon\CarbonImmutable;

/**
 * Configurable rules and default premises of the rebalancing
 * (config/equilibra.php).
 */
final readonly class RebalancingRules
{
    public function __construct(
        /** |variação| ≤ margem (p.p.) → neutro. */
        public string $neutralMargin,
        /** LC 214/2025 publication: proposals after it should already price the reform. */
        public CarbonImmutable $reformPublicationDate,
        /** K = 1 + custos indiretos + lucro, applied on direct costs (Acórdão 3.290/2026, Tabela B.1). */
        public string $defaultMarkup,
        /** Average ICMS embedded in material purchases in 2026 (%). */
        public string $defaultMaterialsIcmsRate,
        /** Where the method and the default premises come from. */
        public string $methodSource,
    ) {}

    /**
     * @param  array{neutral_margin: string, reform_publication_date: string, default_markup: string, materials_icms_rate: string, method_source: string}  $config
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            neutralMargin: (string) $config['neutral_margin'],
            reformPublicationDate: Dates::parse((string) $config['reform_publication_date']),
            defaultMarkup: (string) $config['default_markup'],
            defaultMaterialsIcmsRate: (string) $config['materials_icms_rate'],
            methodSource: (string) $config['method_source'],
        );
    }
}
