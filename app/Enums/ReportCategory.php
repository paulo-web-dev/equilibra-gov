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
}
