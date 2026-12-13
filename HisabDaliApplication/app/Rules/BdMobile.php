<?php

namespace App\Rules;

use App\Support\BanglaInput;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Bangladeshi mobile number (SRS BR-TXT-04).
 * After normalisation the value must match ^\+8801[3-9]\d{8}$.
 * Works with or without the NormalizesBanglaInput trait, because it
 * normalises the value itself before checking.
 */
class BdMobile implements ValidationRule
{
    public const PATTERN = '/^\+8801[3-9]\d{8}$/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $normalised = BanglaInput::mobile($value);

        if (! is_string($normalised) || ! preg_match(self::PATTERN, $normalised)) {
            $fail('validation.mobile_invalid')->translate();
        }
    }

    public static function passes(mixed $value): bool
    {
        $normalised = BanglaInput::mobile($value);

        return is_string($normalised) && preg_match(self::PATTERN, $normalised) === 1;
    }
}
