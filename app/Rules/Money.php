<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** An amount in RM, numbers only, up to 2 decimals. */
class Money implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match('/^\d{1,7}(\.\d{1,2})?$/', trim((string) $value))) {
            $fail('Enter an amount in numbers only, e.g. 3500.');
        }
    }
}
