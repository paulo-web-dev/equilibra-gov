<?php

namespace App\Enums;

/**
 * Federal income-tax regime of a supplier. It drives how the current taxes are
 * embedded in the price (cumulative PIS/Cofins in lucro presumido, DAS in the
 * Simples Nacional, non-cumulative in lucro real), so the effective tax burden
 * cannot be computed without it.
 */
enum TaxRegime: string
{
    case Mei = 'mei';
    case SimplesNacional = 'simples_nacional';
    case PresumedProfit = 'lucro_presumido';
    case RealProfit = 'lucro_real';

    public function label(): string
    {
        return match ($this) {
            self::Mei => 'Microempreendedor individual (MEI)',
            self::SimplesNacional => 'Simples Nacional',
            self::PresumedProfit => 'Lucro presumido',
            self::RealProfit => 'Lucro real',
        };
    }

    /**
     * Regimes under the Simples Nacional umbrella, which may opt to collect
     * IBS/CBS under the regular regime (LC 214/2025, art. 41).
     */
    public function isSimples(): bool
    {
        return $this === self::Mei || $this === self::SimplesNacional;
    }
}
