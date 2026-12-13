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
