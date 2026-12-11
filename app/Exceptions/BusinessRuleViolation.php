<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A request that is well-formed but breaks a business rule (duplicate file,
 * contract already reviewed, fields still pending). Rendered as JSON with a
 * Portuguese message and an HTTP status (409 or 422).
 */
class BusinessRuleViolation extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $data  extra keys for the JSON body
     */
    public function __construct(string $message, private readonly int $status = 409, private readonly array $data = [])
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), ...$this->data], $this->status);
    }
}
