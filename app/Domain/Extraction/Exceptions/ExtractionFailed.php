<?php

namespace App\Domain\Extraction\Exceptions;

use RuntimeException;

/** The extraction could not produce a usable answer (message in Portuguese). */
final class ExtractionFailed extends RuntimeException {}
