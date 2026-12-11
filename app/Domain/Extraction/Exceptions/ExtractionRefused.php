<?php

namespace App\Domain\Extraction\Exceptions;

/**
 * The model declined to read the document (stop_reason "refusal"). In a batch,
 * where server-side fallback is not available, the caller retries directly.
 */
class ExtractionRefused extends ExtractionFailed {}
