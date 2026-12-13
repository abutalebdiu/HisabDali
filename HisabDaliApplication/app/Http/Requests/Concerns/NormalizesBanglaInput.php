<?php

namespace App\Http\Requests\Concerns;

use App\Support\BanglaInput;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Cleans typed input before validation (SRS §3.0.9), so "500" and "৫০০"
 * both pass the number rules and are stored as 500.
 *
 * A form lists its fields by kind. Nested fields use "*", for example
 * "lines.*.qty":
 *
 *     protected function numericFields(): array { return ['amount', 'lines.*.qty']; }
 *     protected function mobileFields(): array  { return ['mobile']; }
 *     protected function textFields(): array    { return ['name', 'note']; }
 *
 * Passwords and OTP codes should not be listed as text fields; an OTP code
 * belongs in numericFields() so Bangla digits are accepted (BR-M22.01-04).
 */
trait NormalizesBanglaInput
{
    /** Fields that hold numbers: money, quantity, rate, percent, counts, codes made of digits. */
    protected function numericFields(): array
    {
        return [];
    }

    /** Fields that hold a Bangladeshi mobile number. */
    protected function mobileFields(): array
    {
        return [];
    }

    /** Free text fields: names, titles, notes, addresses. */
    protected function textFields(): array
    {
        return [];
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeBanglaInput();
    }

    protected function normalizeBanglaInput(): void
    {
        $groups = [
            [$this->numericFields(), [BanglaInput::class, 'number']],
            [$this->mobileFields(), [BanglaInput::class, 'mobile']],
            [$this->textFields(), [BanglaInput::class, 'text']],
        ];

        $flat = Arr::dot($this->all());
        $updates = [];

        foreach ($flat as $key => $value) {
            $key = (string) $key;

            foreach ($groups as [$patterns, $normalise]) {
                if ($patterns !== [] && $this->fieldMatches($key, $patterns)) {
                    $clean = $normalise($value);

                    if ($clean !== $value) {
                        $updates[$key] = $clean;
                    }

                    break;
                }
            }
        }

        if ($updates === []) {
            return;
        }

        // Rebuild only the top-level keys that changed, so other input stays as sent.
        $merged = [];

        foreach ($updates as $key => $clean) {
            $top = Str::before($key, '.');
            $merged[$top] ??= $this->input($top);

            if ($top === $key) {
                $merged[$top] = $clean;
            } else {
                Arr::set($merged[$top], Str::after($key, '.'), $clean);
            }
        }

        $this->merge($merged);
    }

    /** "lines.*.qty" matches "lines.0.qty" but not "lines.0.qty.extra". */
    private function fieldMatches(string $key, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            $regex = '/^'.str_replace('\*', '[^.]+', preg_quote($pattern, '/')).'$/u';

            if (preg_match($regex, $key) === 1) {
                return true;
            }
        }

        return false;
    }
}
