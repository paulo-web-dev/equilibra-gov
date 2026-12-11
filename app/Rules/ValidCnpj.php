<?php

namespace App\Rules;

use App\Support\Cnpj;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Numeric or alphanumeric CNPJ (IN RFB 2.229/2024), masked or not. */
final class ValidCnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Cnpj::isValid($value)) {
            $fail('O campo :attribute não é um CNPJ válido.');
        }
    }
}
