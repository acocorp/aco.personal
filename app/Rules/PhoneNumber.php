<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class PhoneNumber implements ValidationRule
{
    public const MIN_DIGITS = 10;

    public const MAX_DIGITS = 15;

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;
        $digits = strlen((string) preg_replace('/\D/', '', $value));

        if (preg_match('/^\+?[\d\s().-]+$/', $value) !== 1 || $digits < self::MIN_DIGITS || $digits > self::MAX_DIGITS) {
            $fail(__('Enter the phone with the area code, e.g., (11) 99999-9999.'));
        }
    }
}
