<?php

namespace App\Enums;

/** How the rebalancing base (balance executed from the start of the CBS) was obtained. */
enum BalanceMethod: string
{
    case Informed = 'saldo_informado';
    case InformedAdjusted = 'saldo_informado_ajustado';
    case MonthlyEstimate = 'estimado_valor_mensal';
    case ProportionalEstimate = 'estimado_proporcional';
    case TotalValue = 'valor_global';
    case EndedBeforeReform = 'encerrado_antes_da_cbs';

    public function label(): string
    {
        return match ($this) {
            self::Informed => 'Saldo a executar informado',
            self::InformedAdjusted => 'Saldo informado, ajustado à data (execução estimada)',
            self::MonthlyEstimate => 'Saldo estimado (valor mensal × meses)',
            self::ProportionalEstimate => 'Saldo estimado (valor global proporcional aos dias)',
            self::TotalValue => 'Valor global (sem data de fim da vigência)',
            self::EndedBeforeReform => 'Encerrado antes da CBS',
        };
    }

    public function isEstimate(): bool
    {
        return in_array($this, [self::InformedAdjusted, self::MonthlyEstimate, self::ProportionalEstimate, self::TotalValue], true);
    }
}
