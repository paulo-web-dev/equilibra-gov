<?php

namespace App\Domain\Extraction\Data;

/** How a field value is written, validated and normalized. */
enum FieldType: string
{
    case Text = 'text';
    case Money = 'money';          // "1500000.00"
    case Percent = 'percent';      // "5.0000" (pontos percentuais)
    case Date = 'date';            // "2026-03-01"
    case Cnpj = 'cnpj';            // 14 caracteres, sem máscara
    case Hours = 'hours';          // "44.00"
    case IbgeCode = 'ibge_code';   // 7 dígitos
    case Boolean = 'boolean';      // "true" | "false"
    case Choice = 'choice';        // um dos valores do enum
}
