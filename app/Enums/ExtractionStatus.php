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
    /** Sent to the Message Batches API; the result arrives within 24 h. */
    case Batched = 'em_lote';
    /** The triage classified it as a document without contract data (project, memorial...). */
    case SkippedByTriage = 'pulado_triagem';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Na fila',
            self::Processing => 'Em extração',
            self::Completed => 'Concluída',
            self::Failed => 'Falhou',
            self::Skipped => 'Não aplicável (contrato já conferido)',
            self::Batched => 'Em lote (Batch API, até 24 h)',
            self::SkippedByTriage => 'Pulado na triagem',
        };
    }
}
