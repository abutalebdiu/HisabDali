<?php

namespace App\Support\Audit;

use DateTimeInterface;

/**
 * Hides sensitive values before they are written to the audit log or shown
 * on an admin screen (FR-M02.05-04, FR-M24.02-02):
 *  - mobile numbers keep only their last 4 digits ("•••••••0001");
 *  - passwords, PINs, OTP codes, tokens, secrets and recovery codes are
 *    never written (the field is left out);
 *  - encrypted fields are shown as "••••".
 */
class Mask
{
    public const DOTS = '••••';

    /** Field names whose values are never written. */
    private const SECRET = '/(^|_)(password|passwd|pin|otp|token|secret|recovery|api_key|card_number|cvv)(s?_|s?$)/i';

    /** Field names that hold what somebody wrote in words (words()). */
    private const WORDS = '/(^|_)(notes?|words|description|reason|terms|memo|text)$/i';

    /** Field names that hold a sum of money, or the name of a person, a bank, an account or a thing (quiet()). */
    private const OWN = '/_paisa$|(^|_)(names?|name_bn|name_en|title|title_bn|title_en|label|bank|bank_name|branch|address|last4|value|amounts?|total|sum|limit|balance|difference|debit|credit|cost|price|filters|search|q)$/i';

    /** Field names that hold a phone number. */
    private const PHONE = '/(^|_)(mobile|phone)(_|$)/i';

    /** "+8801711000001" or "01711000001" → "•••••••0001". */
    public static function mobile(?string $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value) ?? '';

        if ($digits === '') {
            return '';
        }

        return str_repeat('•', 7).substr($digits, -4);
    }

    /** True when a field with this name is never written. */
    public static function isSecret(string $field): bool
    {
        return preg_match(self::SECRET, $field) === 1;
    }

    /** True when a field with this name holds a phone number. */
    public static function isPhone(string $field): bool
    {
        return preg_match(self::PHONE, $field) === 1;
    }

    /**
     * Clean a { field: [old, new] } list: secret fields dropped, phone
     * numbers masked, encrypted fields shown as dots, dates as text, long
     * text cut to 500 characters.
     *
     * @param  array<string, mixed>  $changes
     * @param  list<string>  $encrypted  fields stored encrypted
     * @return array<string, mixed>
     */
    public static function changes(array $changes, array $encrypted = []): array
    {
        $clean = [];

        foreach ($changes as $field => $pair) {
            $field = (string) $field;

            if (self::isSecret($field)) {
                continue;
            }

            $values = is_array($pair) && array_is_list($pair) && count($pair) === 2 ? $pair : [null, $pair];

            $clean[$field] = array_map(function ($value) use ($field, $encrypted) {
                if ($value === null) {
                    return null;
                }

                if (in_array($field, $encrypted, true)) {
                    return self::DOTS;
                }

                return self::value($field, $value);
            }, $values);
        }

        return $clean;
    }

    /**
     * Clean a free list of extra details ({ "reason": "...", "device_time": ... }).
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public static function meta(array $meta): array
    {
        $clean = [];

        foreach ($meta as $key => $value) {
            if (self::isSecret((string) $key)) {
                continue;
            }

            $clean[$key] = $value === null ? null : self::value((string) $key, $value);
        }

        return $clean;
    }

    /**
     * Words somebody wrote, as dots: for the book of a person or a family (M52, batch 32), where even
     * "went to the doctor" is private. Values that are no text, and states or codes under other names, stay.
     *
     * @param  array<int|string, mixed>  $values
     * @return array<int|string, mixed>
     */
    public static function words(array $values): array
    {
        return self::dots($values, [self::WORDS]);
    }

    /** words(), and the sums and names too: nothing of what a home has, owes or pays stands in the log. @param array<int|string, mixed> $values @return array<int|string, mixed> */
    public static function quiet(array $values): array
    {
        return self::dots($values, [self::WORDS, self::OWN]);
    }

    /** The texts that quiet() would hide, longest first, to take them out of a summary too. @param array<int|string, mixed> $values @return list<string> */
    public static function spoken(array $values): array
    {
        $out = [];
        $walk = function (array $values, bool $hide) use (&$walk, &$out) {
            foreach ($values as $key => $value) {
                $private = $hide || (is_string($key) && self::matches($key, [self::WORDS, self::OWN]));

                if (is_array($value)) {
                    $walk($value, $private);
                } elseif ($private && is_string($value) && mb_strlen(trim($value)) > 1) {
                    $out[] = $value;
                }
            }
        };
        $walk($values, false);
        usort($out, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        return $out;
    }

    /** A summary without these texts and without any sum in taka. @param list<string> $said */
    public static function sentence(string $summary, array $said): string
    {
        return (string) preg_replace('/[-−+]?৳\s?[0-9০-৯][0-9০-৯,]*(\.[0-9০-৯]+)?/u', self::DOTS, str_replace($said, self::DOTS, $summary));
    }

    /** True when a field with this name holds a name or a sum, or words too (quiet()). */
    public static function isOwn(string $field, bool $words = true): bool
    {
        return self::matches($field, $words ? [self::WORDS, self::OWN] : [self::OWN]);
    }

    /** @param array<int|string, mixed> $values @param list<string> $patterns @return array<int|string, mixed> */
    private static function dots(array $values, array $patterns, bool $hide = false): array
    {
        $out = [];

        foreach ($values as $key => $value) {
            $private = $hide || (is_string($key) && self::matches($key, $patterns));
            $out[$key] = match (true) {
                is_array($value) => self::dots($value, $patterns, $private),
                $private && $value !== null && $value !== '' && ! is_bool($value) => self::DOTS,
                default => $value,
            };
        }

        return $out;
    }

    /** @param list<string> $patterns */
    private static function matches(string $key, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $key) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function value(string $field, mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if (is_array($value)) {
            $out = [];

            foreach ($value as $k => $v) {
                if (is_string($k) && self::isSecret($k)) {
                    continue;
                }
                $out[$k] = $v === null ? null : self::value(is_string($k) ? $k : $field, $v);
            }

            return $out;
        }

        if (is_object($value)) {
            $value = method_exists($value, '__toString') ? (string) $value : get_class($value);
        }

        if (is_string($value) && self::isPhone($field)) {
            return self::mobile($value);
        }

        if (is_string($value) && mb_strlen($value) > 500) {
            return mb_substr($value, 0, 500).'…';
        }

        return $value;
    }
}
