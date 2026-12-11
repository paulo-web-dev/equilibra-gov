<?php

namespace App\Domain\Balance\Data;

/** Contract values and term used to estimate the balance executed from a date. */
final readonly class BalanceInput
{
    public function __construct(
        public string $totalValue,
        public ?string $monthlyValue,
        /** Balance to execute informed by the user, on informedBalanceDate. */
        public ?string $informedBalance,
        /** Y-m-d */
        public string $startsOn,
        /** Y-m-d */
        public ?string $endsOn,
        /** Y-m-d: date the informed balance refers to; null = taken as the start of the CBS, with an alert. */
        public ?string $informedBalanceDate = null,
    ) {}
}
