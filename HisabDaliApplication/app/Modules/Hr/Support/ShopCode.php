<?php

namespace App\Modules\Hr\Support;

use App\Models\Business;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;

/**
 * M79.02 The number shown on a screen at the shop, which an employee types to
 * say "I am here". It changes every few minutes, is worked out and never
 * saved, and the one before still counts so nobody is caught by the change.
 * It says that somebody saw the screen a moment ago; it does not prove more.
 * Added by hand (batch 18).
 */
final class ShopCode
{
    public static function now(Business $business, int $stepsBack = 0): string
    {
        $slot = intdiv(Carbon::now()->getTimestamp(), 60 * (int) HrSettings::get('code_minutes')) - $stepsBack;
        $length = (int) HrSettings::get('code_length');
        $number = hexdec(substr(hash_hmac('sha256', 'hr.shop_code|'.$business->getKey().'|'.$slot, (string) config('app.key')), 0, 12));

        return str_pad((string) ($number % (10 ** $length)), $length, '0', STR_PAD_LEFT);
    }

    /** Seconds until the next one. */
    public static function secondsLeft(): int
    {
        $length = 60 * (int) HrSettings::get('code_minutes');

        return $length - Carbon::now()->getTimestamp() % $length;
    }

    /** @throws HrException code_missing, code_wrong, code_wait */
    public static function check(Business $business, ?string $typed, string $employeeId): void
    {
        $key = 'hr-shop-code:'.$employeeId;

        if (RateLimiter::tooManyAttempts($key, (int) HrSettings::get('code_tries'))) {
            throw new HrException('code_wait', ['minutes' => \App\Support\Display::number((int) ceil(RateLimiter::availableIn($key) / 60))], 'code');
        }

        if (blank($typed)) {
            throw new HrException('code_missing', [], 'code');
        }

        if (! hash_equals(self::now($business), (string) $typed) && ! hash_equals(self::now($business, 1), (string) $typed)) {
            RateLimiter::hit($key, 60 * (int) HrSettings::get('code_wait'));

            throw new HrException('code_wrong', [], 'code');
        }

        RateLimiter::clear($key);
    }
}
