<?php

namespace App\Enums;

/**
 * Which projection a set of tax parameters belongs to. Every calculation must
 * say which scenario it used, so reports can show the primary result and the
 * alternative side by side.
 */
enum TaxScenario: string
{
    /** Parameters adopted by default (normative text, even if pending enactment). */
    case Primary = 'principal';

    /** Competing projection (e.g. TCU estimates) kept for sensitivity analysis. */
    case Alternative = 'alternativo';

    public function label(): string
    {
        return match ($this) {
            self::Primary => 'Cenário principal',
            self::Alternative => 'Cenário alternativo',
        };
    }

    /** Who proposed the values of this scenario (for 2027: Senado, PRS 76/2026; TCU, Acórdão 3.290/2026). */
    public function sourceLabel(): string
    {
        return match ($this) {
            self::Primary => 'Senado',
            self::Alternative => 'TCU',
        };
    }
}
