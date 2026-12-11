<?php

namespace App\Domain\Balance\Data;

/** Contract values and term used to estimate the balance executed from a date. */
final readonly class BalanceInput
{
    public function __construct(
        public string $totalValue,
        public ?string $monthlyValue,
        /** Balance to execute informed by the user (taken as the balance from the start of the CBS). */
        public ?string $informedBalance,
        /** Y-m-d */
        public string $startsOn,
        /** Y-m-d */
        public ?string $endsOn,
    ) {}
}
