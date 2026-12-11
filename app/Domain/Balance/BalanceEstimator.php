<?php

namespace App\Domain\Balance;

use App\Domain\Balance\Data\BalanceEstimate;
use App\Domain\Balance\Data\BalanceInput;
use App\Domain\Support\Dates;
use App\Domain\Support\Decimal;
use App\Domain\Support\Format;
use App\Enums\BalanceMethod;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Balance of the contract executed from a date (the start of the CBS for the
 * rebalancing; the start of each workweek stage for the 6x1). Order:
 *
 * 1. term ends before the date → nothing to execute (R$ 0,00);
 * 2. balance informed → used as is (it is the balance from the start of the CBS);
 * 3. monthly value → monthly value × months from the date to the end of the
 *    term (partial months pro rata by days);
 * 4. otherwise → total value × (days from the date ÷ total days of the term),
 *    with an alert;
 * 5. no end of the term → total value, with an alert.
 *
 * The informed balance only answers for the start of the CBS: for a later date
 * it is reduced by the share of the remaining days.
 */
final class BalanceEstimator
{
    public function __construct(private readonly string $reformStart) {}

    public function estimate(BalanceInput $in, ?string $from = null): BalanceEstimate
    {
        $from ??= $this->reformStart;
        $date = Dates::parse($from) ?? throw new InvalidArgumentException("Data inválida: {$from}.");
        $starts = Dates::parse($in->startsOn) ?? throw new InvalidArgumentException("Início da vigência inválido: {$in->startsOn}.");
        $ends = $in->endsOn === null ? null : (Dates::parse($in->endsOn) ?? throw new InvalidArgumentException("Fim da vigência inválido: {$in->endsOn}."));
        $since = $starts->gt($date) ? $starts : $date;
        $fromLabel = $date->format('d/m/Y');

        if ($ends !== null && $ends->lt($date)) {
            return new BalanceEstimate(
                amount: '0.00',
                method: BalanceMethod::EndedBeforeReform,
                from: $date->format('Y-m-d'),
                calculation: sprintf('A vigência termina em %s, antes de %s: não há saldo a executar a partir dessa data.', $ends->format('d/m/Y'), $fromLabel),
                description: 'saldo a partir de '.$fromLabel,
            );
        }

        if ($ends === null) {
            return new BalanceEstimate(
                amount: Decimal::round($in->informedBalance ?? $in->totalValue, 2),
                method: $in->informedBalance !== null ? BalanceMethod::Informed : BalanceMethod::TotalValue,
                from: $date->format('Y-m-d'),
                calculation: $in->informedBalance !== null
                    ? sprintf('Saldo a executar informado: %s.', Format::money($in->informedBalance))
                    : sprintf('Sem data de fim da vigência: adotado o valor global, %s.', Format::money($in->totalValue)),
                description: $in->informedBalance !== null ? 'saldo a executar informado' : 'valor global',
                alert: $in->informedBalance !== null ? null : 'Fim da vigência não informado: a base é o valor global, não o saldo a partir de '.$fromLabel.'. Informe o fim da vigência ou o saldo a executar.',
            );
        }

        $remainingDays = $this->days($since, $ends);

        if ($in->informedBalance !== null && $date->format('Y-m-d') === $this->reformStart) {
            return new BalanceEstimate(
                amount: Decimal::round($in->informedBalance, 2),
                method: BalanceMethod::Informed,
                from: $date->format('Y-m-d'),
                calculation: sprintf('Saldo a executar informado: %s (considerado como o saldo a partir de %s).', Format::money($in->informedBalance), $fromLabel),
                description: 'saldo a executar a partir de '.$fromLabel,
                days: $remainingDays,
            );
        }

        if ($in->informedBalance !== null) {
            $reform = Dates::parse($this->reformStart);
            $reformSince = $starts->gt($reform) ? $starts : $reform;
            $reformDays = $this->days($reformSince, $ends);
            $amount = Decimal::round(Decimal::div(Decimal::mul($in->informedBalance, (string) $remainingDays), (string) $reformDays), 2);

            return new BalanceEstimate(
                amount: $amount,
                method: BalanceMethod::ProportionalEstimate,
                from: $date->format('Y-m-d'),
                calculation: sprintf('Saldo informado %s × (%d dias de %s a %s ÷ %d dias de %s a %s) = %s.',
                    Format::money($in->informedBalance), $remainingDays, $since->format('d/m/Y'), $ends->format('d/m/Y'),
                    $reformDays, $reformSince->format('d/m/Y'), $ends->format('d/m/Y'), Format::money($amount)),
                description: 'saldo estimado a partir de '.$fromLabel,
                days: $remainingDays,
                totalDays: $reformDays,
            );
        }

        if ($in->monthlyValue !== null && Decimal::cmp($in->monthlyValue, '0') > 0) {
            $months = $this->months($since, $ends);
            $amount = Decimal::round(Decimal::mul($in->monthlyValue, $months), 2);

            return new BalanceEstimate(
                amount: $amount,
                method: BalanceMethod::MonthlyEstimate,
                from: $date->format('Y-m-d'),
                calculation: sprintf('Valor mensal %s × %s %s (%s a %s) = %s.',
                    Format::money($in->monthlyValue), $this->monthsLabel($months), $this->monthsLabel($months) === '1' ? 'mês' : 'meses',
                    $since->format('d/m/Y'), $ends->format('d/m/Y'), Format::money($amount)),
                description: 'saldo estimado a partir de '.$fromLabel,
                months: Decimal::round($months, 4),
                days: $remainingDays,
            );
        }

        $totalDays = $this->days($starts, $ends);
        $amount = Decimal::round(Decimal::div(Decimal::mul($in->totalValue, (string) $remainingDays), (string) $totalDays), 2);

        return new BalanceEstimate(
            amount: $amount,
            method: BalanceMethod::ProportionalEstimate,
            from: $date->format('Y-m-d'),
            calculation: sprintf('Valor global %s × (%d dias de %s a %s ÷ %d dias de vigência, de %s a %s) = %s.',
                Format::money($in->totalValue), $remainingDays, $since->format('d/m/Y'), $ends->format('d/m/Y'),
                $totalDays, $starts->format('d/m/Y'), $ends->format('d/m/Y'), Format::money($amount)),
            description: 'saldo estimado a partir de '.$fromLabel,
            alert: 'Sem valor mensal nem saldo a executar: o saldo a partir de '.$fromLabel.' foi estimado pelo valor global proporcional aos dias de vigência, o que supõe execução uniforme. Confirme o saldo com a fiscalização do contrato.',
            days: $remainingDays,
            totalDays: $totalDays,
        );
    }

    /** Calendar days from $from to $to, both included. */
    private function days(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) $from->diffInDays($to) + 1;
    }

    /**
     * Months from $from to $to, both days included: whole calendar months count
     * as 1; a partial month counts its covered days ÷ days of that month.
     */
    private function months(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $total = '0';
        $cursor = $from->startOfMonth();

        while ($cursor->lte($to)) {
            $monthEnd = $cursor->endOfMonth()->startOfDay();
            $segmentStart = $from->gt($cursor) ? $from : $cursor;
            $segmentEnd = $to->lt($monthEnd) ? $to : $monthEnd;
            $covered = $this->days($segmentStart, $segmentEnd);
            $total = Decimal::add($total, Decimal::div((string) $covered, (string) $cursor->daysInMonth));
            $cursor = $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $total;
    }

    /** "12", "5,5161" */
    private function monthsLabel(string $months): string
    {
        $rounded = Decimal::round($months, 4);

        return Decimal::cmp($rounded, Decimal::round($months, 0)) === 0 && str_ends_with($rounded, '.0000')
            ? (string) (int) $rounded
            : Format::decimal($rounded, 4);
    }
}
