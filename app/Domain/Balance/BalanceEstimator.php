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
 * 2. balance informed → on its reference date, used as is; on another date,
 *    adjusted by the execution estimated in between (monthly value × months,
 *    or pro rata by days without the monthly value): an earlier reference
 *    date discounts what was executed until the day before; a later one adds
 *    it back. Without the reference date, the balance is taken as of the
 *    start of the CBS, with an alert;
 * 3. monthly value → monthly value × months from the date to the end of the
 *    term (partial months pro rata by days);
 * 4. otherwise → total value × (days from the date ÷ total days of the term),
 *    with an alert;
 * 5. no end of the term → total value, with an alert.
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

        if ($in->informedBalance !== null) {
            return $this->informed($in, $date, $starts, $ends);
        }

        if ($ends === null) {
            return new BalanceEstimate(
                amount: Decimal::round($in->totalValue, 2),
                method: BalanceMethod::TotalValue,
                from: $date->format('Y-m-d'),
                calculation: sprintf('Sem data de fim da vigência: adotado o valor global, %s.', Format::money($in->totalValue)),
                description: 'valor global',
                alert: 'Fim da vigência não informado: a base é o valor global, não o saldo a partir de '.$fromLabel.'. Informe o fim da vigência ou o saldo a executar.',
            );
        }

        $remainingDays = $this->days($since, $ends);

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

    /**
     * The informed balance moved to $date: discounted by the execution
     * estimated from its reference date to the day before $date, or increased
     * by the execution from $date to the day before the reference date.
     */
    private function informed(BalanceInput $in, CarbonImmutable $date, CarbonImmutable $starts, ?CarbonImmutable $ends): BalanceEstimate
    {
        $balance = (string) $in->informedBalance;
        $assumed = $in->informedBalanceDate === null;
        $reference = $assumed ? Dates::parse($this->reformStart) : (Dates::parse($in->informedBalanceDate) ?? throw new InvalidArgumentException("Data de referência do saldo inválida: {$in->informedBalanceDate}."));
        $refLabel = $reference->format('d/m/Y');
        $fromLabel = $date->format('d/m/Y');
        $alerts = $assumed ? ['Data de referência do saldo não informada: o saldo foi considerado em '.$refLabel.'. Informe a data a que ele se refere.'] : [];
        $informedLine = sprintf('Saldo a executar informado em %s%s: %s', $refLabel, $assumed ? ' (data não informada; considerada a do início da CBS)' : '', Format::money($balance));

        if ($reference->eq($date)) {
            return new BalanceEstimate(
                amount: Decimal::round($balance, 2),
                method: BalanceMethod::Informed,
                from: $date->format('Y-m-d'),
                calculation: $informedLine.'.',
                description: 'saldo a executar a partir de '.$fromLabel,
                alert: $alerts === [] ? null : implode(' ', $alerts),
            );
        }

        $earlier = $reference->lt($date);
        // The stretch between the two dates, inside the term.
        $gapFrom = $earlier ? $reference : $date;
        $gapTo = ($earlier ? $date : $reference)->subDay();
        $gapFrom = $starts->gt($gapFrom) ? $starts : $gapFrom;

        if ($in->monthlyValue !== null && Decimal::cmp($in->monthlyValue, '0') > 0) {
            $months = $gapFrom->gt($gapTo) ? '0' : $this->months($gapFrom, $gapTo);
            $executed = Decimal::round(Decimal::mul($in->monthlyValue, $months), 2);
            $amount = $earlier ? Decimal::sub($balance, $executed) : Decimal::add($balance, $executed);
            $amount = Decimal::cmp($amount, '0') < 0 ? '0.00' : Decimal::round($amount, 2);
            $calculation = sprintf('%s %s execução estimada de %s a %s (valor mensal %s × %s %s = %s) = %s.',
                $informedLine, $earlier ? '−' : '+', $gapFrom->format('d/m/Y'), $gapTo->format('d/m/Y'),
                Format::money($in->monthlyValue), $this->monthsLabel($months), $this->monthsLabel($months) === '1' ? 'mês' : 'meses',
                Format::money($executed), Format::money($amount));
        } elseif ($ends !== null) {
            $daysFrom = $this->days($date->gt($starts) ? $date : $starts, $ends);
            $daysRef = $this->days($reference->gt($starts) ? $reference : $starts, $ends);
            $amount = Decimal::round(Decimal::div(Decimal::mul($balance, (string) $daysFrom), (string) $daysRef), 2);
            $calculation = sprintf('%s × (%d dias de %s a %s ÷ %d dias de %s a %s) = %s.',
                $informedLine, $daysFrom, $fromLabel, $ends->format('d/m/Y'), $daysRef, $refLabel, $ends->format('d/m/Y'), Format::money($amount));
            $alerts[] = 'Sem valor mensal: a execução entre a data do saldo e '.$fromLabel.' foi estimada pelos dias de vigência.';
        } else {
            $amount = Decimal::round($balance, 2);
            $calculation = $informedLine.' (sem valor mensal nem fim da vigência para ajustá-lo a '.$fromLabel.').';
            $alerts[] = 'Saldo informado em '.$refLabel.' usado sem ajuste até '.$fromLabel.': faltam o valor mensal e o fim da vigência.';
        }

        return new BalanceEstimate(
            amount: $amount,
            method: BalanceMethod::InformedAdjusted,
            from: $date->format('Y-m-d'),
            calculation: $calculation,
            description: 'saldo estimado a partir de '.$fromLabel,
            alert: $alerts === [] ? null : implode(' ', $alerts),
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
