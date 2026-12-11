<?php

namespace App\Enums;

/**
 * What the triage (cheap model, first page only) says a file is. Engineering
 * projects, memorials, opinions, session notices, reports made by Equilibra.gov
 * itself and documents unrelated to a procurement carry none of the catalog
 * fields: they are skipped unless the user forces the extraction.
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
    case EquilibraReport = 'relatorio_equilibra';
    case NotProcurement = 'nao_contratacao';
    case Other = 'outro';

    public function label(): string
    {
        return match ($this) {
            self::EngineeringProject => 'Projeto de engenharia ou arquitetura',
            self::Memorial => 'Memorial descritivo ou de cálculo',
            self::Opinion => 'Parecer',
            self::SessionNotice => 'Aviso de sessão',
            self::EquilibraReport => 'Relatório gerado pelo Equilibra.gov',
            self::NotProcurement => 'Documento sem relação com contratação',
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
            self::EquilibraReport => 'relatório ou carteira gerados pelo próprio Equilibra.gov (cabeçalho "Equilibra.gov · Relatório do contrato" ou "Relatório consolidado do órgão"): é resultado de uma análise, não documento do contrato',
            self::NotProcurement => 'documento que não faz parte de licitação nem de contrato administrativo: currículo, documento pessoal, boleto ou fatura avulsos, folder ou apresentação comercial, artigo, notícia, manual, material de curso',
            self::Other => 'qualquer outro documento do processo de contratação (cronograma físico-financeiro, ata, ofício, certidão etc.)',
        };
    }

    /** Skipped by default: never carries the fields the analysis needs. */
    public function skip(): bool
    {
        return in_array($this, [self::EngineeringProject, self::Memorial, self::Opinion, self::SessionNotice, self::EquilibraReport, self::NotProcurement], true);
    }

    public function documentType(): ?DocumentType
    {
        return DocumentType::tryFrom($this->value);
    }
}
