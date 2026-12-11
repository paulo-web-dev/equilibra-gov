<?php

namespace App\Support;

/**
 * Estimated cost (US$) of an extraction from its token usage and the price
 * table in config/equilibra.php (extraction.pricing, per million tokens).
 */
final class ExtractionCost
{
    /** Full extraction; $batch = through the Message Batches API (discounted). */
    public static function estimate(int $input, int $output, int $cacheRead = 0, int $cacheWrite = 0, bool $batch = false): string
    {
        $cost = self::sum(config('equilibra.extraction.pricing'), ['input' => $input, 'output' => $output, 'cache_read' => $cacheRead, 'cache_write' => $cacheWrite]);

        if ($batch) {
            $cost = bcmul($cost, (string) config('equilibra.extraction.batch_discount'), 8);
        }

        return self::round($cost, 4);
    }

    /** Triage with the small model (higher tier above the long-prompt threshold); 6 places: it costs fractions of a cent. */
    public static function triage(int $input, int $output): string
    {
        $config = config('equilibra.triage');
        $price = $input > $config['long_prompt_tokens'] ? $config['pricing_long'] : $config['pricing'];

        return self::round(self::sum($price, ['input' => $input, 'output' => $output]), 6);
    }

    /** Half up (costs are never negative). */
    private static function round(string $value, int $scale): string
    {
        return bcadd($value, '0.'.str_repeat('0', $scale).'5', $scale);
    }

    /**
     * @param  array<string, string>  $price  US$ per million tokens, by kind
     * @param  array<string, int>  $tokens
     */
    private static function sum(array $price, array $tokens): string
    {
        $cost = '0';

        foreach ($tokens as $kind => $count) {
            $cost = bcadd($cost, bcdiv(bcmul((string) $count, (string) $price[$kind], 8), '1000000', 8), 8);
        }

        return $cost;
    }
}
