<?php

namespace App\Enums;

/**
 * Severity of an alert attached to a calculation result.
 */
enum AlertLevel: string
{
    /** Context for the report; does not change the result. */
    case Info = 'informativo';

    /** The result stands, but rests on a simplification the reader must see. */
    case Warning = 'atencao';

    /** The standard logic does not apply: no number is produced. */
    case Blocking = 'impeditivo';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'Informativo',
            self::Warning => 'Atenção',
            self::Blocking => 'Impeditivo',
        };
    }
}
