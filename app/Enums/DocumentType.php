<?php

namespace App\Enums;

/** Kind of document attached to a contract. */
enum DocumentType: string
{
    case Contract = 'contrato';
    case Amendment = 'aditivo';
    case CostSheet = 'planilha_custos';
    case Bdi = 'bdi';
    case Proposal = 'proposta';
    case Notice = 'edital';
    case Summary = 'extrato';

    public function label(): string
    {
        return match ($this) {
            self::Contract => 'Contrato',
            self::Amendment => 'Termo aditivo',
            self::CostSheet => 'Planilha de custos e formação de preços',
            self::Bdi => 'Composição do BDI',
            self::Proposal => 'Proposta',
            self::Notice => 'Edital',
            self::Summary => 'Extrato',
        };
    }
}
