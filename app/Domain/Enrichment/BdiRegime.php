<?php

namespace App\Domain\Enrichment;

use App\Domain\Enrichment\Data\RegimeCandidate;
use App\Domain\Rebalancing\Data\RebalancingAlert;
use App\Enums\AlertLevel;
use App\Enums\Confidence;
use App\Enums\FieldSource;
use App\Enums\TaxRegime;

/**
 * Regime suggested by the PIS + Cofins of the contract's own BDI:
 *
 * - 3,65% (0,65 + 3,00) = cumulative → lucro presumido (or lucro real with
 *   revenue that stays cumulative, art. 10 of Lei 10.833/2003);
 * - above 3,65% up to 9,25% (1,65 + 7,60, or a lower effective rate after
 *   credits) = non-cumulative → lucro real;
 * - below 3,65% is ambiguous (a share of the Simples DAS, or a low effective
 *   non-cumulative rate) and above 9,25% is inconsistent: no suggestion.
 *
 * Always a suggestion (medium confidence), subject to review.
 */
final class BdiRegime
{
    private const CUMULATIVE = '3.65';

    private const NON_CUMULATIVE = '9.25';

    /**
     * @return array{0: ?RegimeCandidate, 1: list<RebalancingAlert>}
     */
    public static function suggest(?string $pis, ?string $cofins, ?string $pisCofins): array
    {
        $total = $pisCofins ?? ($pis !== null && $cofins !== null ? bcadd($pis, $cofins, 4) : null);

        if ($total === null) {
            $alerts = $pis !== null || $cofins !== null
                ? [new RebalancingAlert('bdi_pis_cofins_incomplete', AlertLevel::Info, 'O BDI traz só '.($pis !== null ? 'o PIS' : 'a Cofins').': sem as duas alíquotas, o regime não foi sugerido pelo BDI.')]
                : [];

            return [null, $alerts];
        }

        $shown = self::pct($total);
        $parts = $pisCofins !== null ? "PIS + Cofins no BDI = {$shown}" : 'PIS ('.self::pct($pis).') + Cofins ('.self::pct($cofins).") no BDI = {$shown}";

        if (bccomp($total, self::CUMULATIVE, 4) === 0) {
            return [new RegimeCandidate(TaxRegime::PresumedProfit, FieldSource::Bdi,
                "{$parts}, regime cumulativo de PIS/Cofins: sugere lucro presumido (ou lucro real com receita que continua cumulativa, art. 10 da Lei 10.833/2003)",
                Confidence::Medium), []];
        }

        if (bccomp($total, self::CUMULATIVE, 4) > 0 && bccomp($total, self::NON_CUMULATIVE, 4) <= 0) {
            $kind = bccomp($total, self::NON_CUMULATIVE, 4) === 0 ? 'alíquota nominal' : 'alíquota efetiva, abaixo dos 9,25% nominais pelos créditos';

            return [new RegimeCandidate(TaxRegime::RealProfit, FieldSource::Bdi,
                "{$parts} ({$kind}), regime não cumulativo de PIS/Cofins: sugere lucro real",
                Confidence::Medium), []];
        }

        if (bccomp($total, '0', 4) === 0) {
            return [null, [new RebalancingAlert('bdi_pis_cofins_zero', AlertLevel::Info,
                "{$parts}: sem PIS/Cofins destacados, o BDI não indica o regime (pode ser Simples Nacional, com os tributos no DAS).")]];
        }

        $why = bccomp($total, self::CUMULATIVE, 4) < 0
            ? 'abaixo de 3,65%: pode ser a parcela de PIS/Cofins do DAS (Simples Nacional) ou uma alíquota efetiva baixa do regime não cumulativo'
            : 'acima de 9,25%, o que não corresponde a nenhum regime de PIS/Cofins: confira a planilha';

        return [null, [new RebalancingAlert('bdi_pis_cofins_unclear', AlertLevel::Info, "{$parts}, {$why}. O regime não foi sugerido pelo BDI.")]];
    }

    private static function pct(string $value): string
    {
        $value = rtrim(rtrim(bcadd($value, '0', 4), '0'), '.');

        return str_replace('.', ',', $value).'%';
    }
}
