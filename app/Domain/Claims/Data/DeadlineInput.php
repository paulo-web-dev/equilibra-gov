<?php

namespace App\Domain\Claims\Data;

use App\Enums\ClaimKind;
use App\Enums\ClaimStatus;

/**
 * What the deadlines of a company's filing depend on. Dates are Y-m-d.
 */
final readonly class DeadlineInput
{
    public function __construct(
        public ClaimKind $kind,
        public ClaimStatus $status,
        public string $today,
        public ?string $contractEndsOn = null,
        public ?string $filedOn = null,
        public ?string $responseDueOn = null,
        public ?string $decidedOn = null,
        /** The workweek repactuation applies to the contract (a 6x1 stage within its term). */
        public bool $laborRepactuation = false,
    ) {}
}
