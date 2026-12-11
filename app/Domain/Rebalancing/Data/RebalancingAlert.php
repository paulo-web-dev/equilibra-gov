<?php

namespace App\Domain\Rebalancing\Data;

use App\Enums\AlertLevel;

final readonly class RebalancingAlert
{
    public function __construct(
        /** Stable machine code (English), e.g. "simples_regime". */
        public string $code,
        public AlertLevel $level,
        /** User-facing text (pt-BR), with the legal basis when there is one. */
        public string $message,
    ) {}

    /** @return array{code: string, level: string, level_label: string, message: string} */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'level' => $this->level->value,
            'level_label' => $this->level->label(),
            'message' => $this->message,
        ];
    }
}
