<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * Lucide icons (ISC), inlined from resources/svg/lucide: no icon font, no CDN.
 * Decorative by default (aria-hidden); pass $label for an icon that stands
 * alone and carries meaning. Copy more icons with `npm run vendor`.
 */
final class Icon
{
    /** @var array<string, string> */
    private static array $cache = [];

    public static function svg(string $name, string $class = 'h-5 w-5', ?string $label = null): HtmlString
    {
        $svg = self::$cache[$name] ??= self::load($name);
        $attributes = 'class="'.e($class).'" '.($label === null
            ? 'aria-hidden="true" focusable="false"'
            : 'role="img" aria-label="'.e($label).'"');

        return new HtmlString(preg_replace('/^<svg\b/', '<svg '.$attributes, $svg, 1));
    }

    private static function load(string $name): string
    {
        if (preg_match('/^[a-z0-9-]+$/', $name) !== 1 || ! is_file($path = resource_path("svg/lucide/{$name}.svg"))) {
            throw new InvalidArgumentException("Ícone não encontrado: {$name}.");
        }

        $svg = (string) file_get_contents($path);
        $svg = (string) preg_replace('/<!--.*?-->/s', '', $svg);
        $svg = (string) preg_replace('/\s+class="[^"]*"/', '', $svg);
        $svg = (string) preg_replace('/\s+(width|height)="24"/', '', $svg);

        return trim((string) preg_replace('/\s+/', ' ', $svg));
    }
}
