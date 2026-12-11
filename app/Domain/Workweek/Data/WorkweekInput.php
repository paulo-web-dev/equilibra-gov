<?php

namespace App\Domain\Workweek\Data;

use App\Domain\Support\Dates;
use App\Domain\Support\Decimal;
use App\Domain\Workweek\Exceptions\InvalidWorkweekInput;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Labor cost of the post(s) and the collective agreement (CCT) data the
 * price was built on.
 */
final readonly class WorkweekInput
{
    /** CF, art. 7º, XIII. */
    private const MAX_WEEKLY_HOURS = '44';

    public CarbonImmutable $referenceDate;

    public function __construct(
        /** Labor cost (salaries, charges, benefits) in the same base as the contract value. */
        public string $laborCost,
        /** Weekly working hours of the CCT the price was built on. */
        public string $cctWeeklyHours,
        /** Monthly hour divisor of the CCT (220 for 44h, 200 for 40h…). */
        public string $cctMonthlyDivisor,
        CarbonInterface|string $referenceDate,
    ) {
        if (! Decimal::isValid($laborCost) || Decimal::cmp($laborCost, '0') < 0) {
            throw new InvalidWorkweekInput('O custo de mão de obra deve ser um valor não negativo, com ponto decimal (ex.: 700000.00).');
        }

        if (! Decimal::isValid($cctWeeklyHours) || Decimal::cmp($cctWeeklyHours, '0') <= 0 || Decimal::cmp($cctWeeklyHours, self::MAX_WEEKLY_HOURS) > 0) {
            throw new InvalidWorkweekInput('A jornada semanal da convenção coletiva deve ser maior que 0 e no máximo 44 horas.');
        }

        if (! Decimal::isValid($cctMonthlyDivisor) || Decimal::cmp($cctMonthlyDivisor, '0') <= 0) {
            throw new InvalidWorkweekInput('O divisor mensal da convenção coletiva deve ser positivo (ex.: 220).');
        }

        $this->referenceDate = Dates::parse($referenceDate)
            ?? throw new InvalidWorkweekInput('A data de referência deve estar no formato AAAA-MM-DD.');
    }
}
