<?php

namespace App\Enums;

/**
 * Group of a contract in the public body's portfolio report.
 */
enum ReportCategory: string
{
    case Reduce = 'reduzir_de_oficio';
    case AwaitRequest = 'aguardar_pedido';
    case NoEffect = 'sem_efeito';
    case MissingData = 'faltam_dados';

    public function label(): string
    {
        return match ($this) {
            self::Reduce => 'Reduzir de ofício',
            self::AwaitRequest => 'Aguardar pedido',
            self::NoEffect => 'Sem efeito',
            self::MissingData => 'Faltam dados',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Reduce => 'A carga tributária efetiva da contratada cai: o órgão revisa o preço de ofício, assegurada a manifestação da contratada (LC 214/2025, art. 375).',
            self::AwaitRequest => 'A carga tributária efetiva sobe: o reequilíbrio depende de pedido da contratada, instruído com o cálculo (LC 214/2025, art. 376).',
            self::NoEffect => 'Sem reequilíbrio tributário a fazer: variação dentro da margem, contratada MEI, proposta posterior à LC 214/2025 ou contrato que termina antes de 2027.',
            self::MissingData => 'Sem dados para medir a carga efetiva: o relatório diz o que falta.',
        };
    }

    /** Short label as the client sees it: the public body acts; the company requests or defends. */
    public function labelFor(TenantType $type): string
    {
        if ($type !== TenantType::Company) {
            return $this->label();
        }

        return match ($this) {
            self::Reduce => 'Risco de redução de ofício',
            self::AwaitRequest => 'Direito a pedir aumento',
            self::NoEffect => 'Sem efeito',
            self::MissingData => 'Faltam dados',
        };
    }

    /** The verdict in the company's own words (Business module). */
    public function contractorHeadline(): string
    {
        return match ($this) {
            self::Reduce => 'O órgão pode reduzir o preço de ofício: prepare-se',
            self::AwaitRequest => 'Você tem direito a pedir aumento',
            self::NoEffect => 'Sem efeito: não há reequilíbrio tributário a pedir',
            self::MissingData => 'Faltam dados para medir o impacto',
        };
    }

    public function contractorDescription(): string
    {
        return match ($this) {
            self::Reduce => 'A carga tributária efetiva do contrato cai com a reforma, e o órgão deve revisar o preço de ofício, assegurada a sua manifestação (LC 214/2025, art. 375). Confira se o cálculo reflete os créditos que a empresa de fato toma, a participação real de materiais e o seu regime, e prepare a manifestação com as provas.',
            self::AwaitRequest => 'A carga tributária efetiva do contrato sobe com a reforma. O reequilíbrio não é automático: depende do pedido da empresa, protocolado durante a vigência e antes de eventual prorrogação, instruído com o cálculo (LC 214/2025, art. 376).',
            self::NoEffect => 'Sem reequilíbrio tributário a fazer: variação dentro da margem, contratada MEI, proposta posterior à LC 214/2025 ou contrato que termina antes de 2027. Se houver mão de obra, a jornada (6x1) segue pela repactuação.',
            self::MissingData => 'Sem dados para medir a carga efetiva: complete os dados indicados no contrato.',
        };
    }
}
