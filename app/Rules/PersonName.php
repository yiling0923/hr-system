<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PersonName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $v = trim((string) $value);
        if (preg_match('/\d/', $v) || ! preg_match("/^[A-Za-z][A-Za-z .'’\-@\/()]{1,79}$/", $v)) {
            $fail('Enter a valid name: letters only, no numbers or symbols.');
        }
    }
}
