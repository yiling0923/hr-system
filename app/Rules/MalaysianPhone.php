<?php

namespace App\Rules;

use App\Support\Phone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MalaysianPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (Phone::normalise((string) $value) === null) {
            $fail('Enter a valid Malaysian phone number, e.g. 012-3456789 or 03-12345678.');
        }
    }
}
