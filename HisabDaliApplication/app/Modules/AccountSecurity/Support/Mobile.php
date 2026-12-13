<?php

namespace App\Modules\AccountSecurity\Support;

use App\Support\Audit\Mask;
use App\Support\BanglaInput;

/**
 * Small helpers for a mobile number kept outside users.mobile (a new number
 * on hold, a guardian's number, the number for a completion SMS). Added by
 * hand for M01.05, M01.06 and M26.04.
 *
 * The hash is an HMAC-SHA256 of the number in +8801XXXXXXXXX form, keyed
 * with the app key, so the same number always gives the same hash and the
 * number cannot be read back from it (SRS Part 2b M26.01 *_hash columns).
 */
class Mobile
{
    /** "০১৭১১-০০০০০৩" or "01711000003" → "+8801711000003"; null when it is not a number. */
    public static function normalize(?string $value): ?string
    {
        $mobile = BanglaInput::mobile((string) $value);

        return is_string($mobile) && preg_match('/^\+8801[3-9]\d{8}$/', $mobile) === 1 ? $mobile : null;
    }

    public static function hash(string $mobile): string
    {
        return hash_hmac('sha256', self::normalize($mobile) ?? $mobile, (string) config('app.key'));
    }

    public static function last4(?string $mobile): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $mobile) ?? '';

        return strlen($digits) >= 4 ? substr($digits, -4) : null;
    }

    /** "•••••••0003" (FR-M24.02-02). */
    public static function masked(?string $mobile): string
    {
        return Mask::mobile($mobile);
    }

    /** "+8801711000003" → "01711000003" for the screen. */
    public static function local(?string $mobile): string
    {
        return str_starts_with((string) $mobile, '+88') ? substr((string) $mobile, 3) : (string) $mobile;
    }
}
