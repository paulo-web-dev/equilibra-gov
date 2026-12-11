<?php

namespace App\Support;

/**
 * Estimated cost (US$) of an extraction from its token usage and the price
 * table in config/equilibra.php (extraction.pricing, per million tokens).
 */
final class ExtractionCost
{
    public static function estimate(int $input, int $output, int $cacheRead = 0, int $cacheWrite = 0): string
    {
        $price = config('equilibra.extraction.pricing');
        $cost = '0';

        foreach (['input' => $input, 'output' => $output, 'cache_read' => $cacheRead, 'cache_write' => $cacheWrite] as $kind => $tokens) {
            $cost = bcadd($cost, bcdiv(bcmul((string) $tokens, (string) $price[$kind], 8), '1000000', 8), 8);
        }

        return bcadd($cost, '0', 4);
    }
}
