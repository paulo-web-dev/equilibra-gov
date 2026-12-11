<?php

namespace App\Enums;

/** Progress of the AI extraction of an uploaded document. */
enum ExtractionStatus: string
{
    case Pending = 'pendente';
    case Processing = 'processando';
    case Completed = 'concluida';
    case Failed = 'falhou';
    /** The contract was already reviewed: the document is stored, nothing is extracted. */
    case Skipped = 'nao_aplicavel';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Na fila',
            self::Processing => 'Em extração',
            self::Completed => 'Concluída',
            self::Failed => 'Falhou',
            self::Skipped => 'Não aplicável (contrato já conferido)',
        };
    }
}
