<?php

namespace App\Domain\Balance\Data;

use App\Enums\BalanceMethod;

/** Balance executed from a date, with how it was obtained (for the report). */
final readonly class BalanceEstimate
{
    public function __construct(
        /** R$, 2 places; "0.00" when the contract ends before the date. */
        public string $amount,
        public BalanceMethod $method,
        /** Y-m-d: the date the balance is counted from. */
        public string $from,
        /** The calculation in words ("R$ 83.333,33 × 12 meses (01/2027 a 12/2027) = R$ 999.999,96"). */
        public string $calculation,
        /** Short description used in sentences ("saldo estimado a partir de 01/01/2027"). */
        public string $description,
        public ?string $alert = null,
        public ?string $months = null,
        public ?int $days = null,
        public ?int $totalDays = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'method' => $this->method->value,
            'method_label' => $this->method->label(),
            'estimated' => $this->method->isEstimate(),
            'from' => $this->from,
            'description' => $this->description,
            'calculation' => $this->calculation,
            'alert' => $this->alert,
            'months' => $this->months,
            'days' => $this->days,
            'total_days' => $this->totalDays,
        ];
    }
}
