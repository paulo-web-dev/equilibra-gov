<?php

namespace App\Enums;

/**
 * What the triage (cheap model, first page only) says a file is. Engineering
 * projects, memorials, opinions and session notices carry none of the
 * catalog fields: they are skipped unless the user forces the extraction.
 */
enum TriageCategory: string
{
    case Contract = 'contrato';
    case Amendment = 'aditivo';
    case CostSheet = 'planilha_custos';
    case Bdi = 'bdi';
    case Proposal = 'proposta';
    case Notice = 'edital';
    case Summary = 'extrato';
    case EngineeringProject = 'projeto_engenharia';
    case Memorial = 'memorial';
    case Opinion = 'parecer';
    case SessionNotice = 'aviso_sessao';
    case Other = 'outro';

    public function label(): string
    {
        return match ($this) {
            self::EngineeringProject => 'Projeto de engenharia ou arquitetura',
            self::Memorial => 'Memorial descritivo ou de cálculo',
            self::Opinion => 'Parecer',
            self::SessionNotice => 'Aviso de sessão',
            self::Other => 'Outro documento',
            default => $this->documentType()->label(),
        };
    }

    /** What to tell the triage model about each category. */
    public function description(): string
    {
        return match ($this) {
            self::Contract => 'contrato administrativo, inclusive minuta de contrato ou ata de registro de preços',
            self::Amendment => 'termo aditivo, apostilamento ou termo de repactuação',
            self::CostSheet => 'planilha de custos e formação de preços, planilha orçamentária, composição de custos unitários',
            self::Bdi => 'quadro ou composição do BDI',
            self::Proposal => 'proposta comercial ou de preços da empresa',
            self::Notice => 'edital de licitação ou termo de referência',
            self::Summary => 'extrato de contrato ou de aditivo publicado',
            self::EngineeringProject => 'projeto ou prancha de engenharia ou arquitetura: elétrico, hidráulico, estrutural, sanitário, pluvial, arquitetônico, plantas, cortes, fachadas, detalhes',
            self::Memorial => 'memorial descritivo ou memorial de cálculo (quantitativos, especificações técnicas)',
            self::Opinion => 'parecer técnico ou jurídico, análise de propostas, nota técnica',
            self::SessionNotice => 'aviso de sessão, de continuidade, de reabertura, de adiamento ou de resultado de licitação',
            self::Other => 'qualquer outro documento (cronograma físico-financeiro, ata, ofício, certidão etc.)',
        };
    }

    /** Skipped by default: never carries the fields the analysis needs. */
    public function skip(): bool
    {
        return in_array($this, [self::EngineeringProject, self::Memorial, self::Opinion, self::SessionNotice], true);
    }

    public function documentType(): ?DocumentType
    {
        return DocumentType::tryFrom($this->value);
    }
}
