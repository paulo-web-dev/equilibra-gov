<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Comparable form of a place name: no accents, lower case, apostrophes and
 * hyphens as spaces, single spaces. "Santa Bárbara D'Oeste",
 * "SANTA BARBARA D OESTE" and "santa bárbara d’oeste" all match.
 */
final class PlaceName
{
    public static function normalize(string $name): string
    {
        $name = Str::ascii(trim($name));
        $name = strtolower($name);
        $name = str_replace(["'", '`', '´', '’', '‘', '-'], ' ', $name);

        return trim((string) preg_replace('/\s+/', ' ', $name));
    }
}
