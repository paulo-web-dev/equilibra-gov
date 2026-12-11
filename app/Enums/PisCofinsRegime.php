<?php

namespace App\Enums;

/**
 * PIS/Cofins regime of the revenue under the current system (the "antes" of
 * the reform). Derived from the income-tax regime, except for lucro real
 * revenues kept in the cumulative regime (art. 10 da Lei 10.833/2003).
 */
enum PisCofinsRegime: string
{
    case Cumulative = 'cumulativo';
    case NonCumulative = 'nao_cumulativo';

    public function label(): string
    {
        return match ($this) {
            self::Cumulative => 'Cumulativo',
            self::NonCumulative => 'Não cumulativo',
        };
    }
}
