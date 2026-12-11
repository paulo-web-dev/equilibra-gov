<?php

namespace App\Domain\Extraction\Exceptions;

use InvalidArgumentException;

/** A value that does not fit the field type (message in Portuguese). */
final class InvalidFieldValue extends InvalidArgumentException {}
