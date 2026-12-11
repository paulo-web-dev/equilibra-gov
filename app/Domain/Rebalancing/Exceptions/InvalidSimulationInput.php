<?php

namespace App\Domain\Rebalancing\Exceptions;

use InvalidArgumentException;

/** Input that the engine refuses to compute. Messages are user-facing (pt-BR). */
final class InvalidSimulationInput extends InvalidArgumentException {}
