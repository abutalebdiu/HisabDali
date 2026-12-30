<?php

namespace App\Modules\AccountSecurity\Support;

use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * One-time codes: sign-up, forgotten password and proving one's number
 * (M01.01, M01.02), delete account (M01.05), change number, number release
 * and recovery (M01.06), guardian consent (M26.04), all data of a business
 * (M26.10), the contact number of an ad (M80.02). Added by hand; sent for
 * real by CodeSms since batch 19.
 *  - the code lives hisabdali.account_security.otp.ttl_seconds (300) and
 *    allows max_attempts (5) wrong tries; a new code replaces the old one
 *    (BR-M01.01-01, -02, FR-M01.01-03);
 *  - "আবার পাঠান" waits resend_seconds (60); per number 3 an hour and 5 a
 *    day, per IP address 20 an hour (BR-M01.01-04), and all codes of a day
 *    in Dhaka (BR-M01.01-05), changed by the admin (CodeSettings);
 *  - only an HMAC of the code is kept, in the cache, never the code;
 *  - a code belongs to one purpose and one number: a code to sign up opens
 *    nothing else;
 *  - a server that cannot send SMS makes no code and says so.
 */
class Otp
{
    public const PURPOSES = ['delete_account', 'change_mobile_old', 'change_mobile_new', 'number_release', 'recovery_reset', 'guardian_consent', 'data_export', 'sign_up', 'password_reset', 'prove_mobile', 'ad_contact'];

    /** @var list<array{purpose: string, mobile: string, code: string}> codes made while tests run */
    public static array $sent = [];

    /** Send a code. Returns null when sent, else the message to show. $forName: whose guardian gets it, named in that SMS (M26.04). */
    public static function send(string $purpose, string $mobile, ?string $ip = null, ?string $forName = null): ?string
    {
        $mobile = Mobile::normalize($mobile) ?? $mobile;
        $hash = Mobile::hash($mobile);
        $key = self::key($purpose, $hash);
        $now = now()->getTimestamp();

        // No SMS from this server: say so, and make no code that nobody will ever read.
        if (! CodeSms::ready()) {
            return __('account_otp.not_ready');
        }

        $current = Cache::get($key);
        $resend = (int) self::setting('resend_seconds', 60);

        if (is_array($current) && $now - $current['sent_at'] < $resend) {
            return __('account_otp.wait', ['seconds' => Display::number($resend - ($now - $current['sent_at']))]);
        }

        $limits = [
            ['otp-hour|'.$hash, (int) self::setting('per_number_hour', 3), 3600],
            ['otp-day|'.$hash, (int) self::setting('per_number_day', 5), 86400],
        ];

        if ($ip !== null && $ip !== '') {
            $limits[] = ['otp-ip|'.$ip, (int) self::setting('per_ip_hour', 20), 3600];
        }

        foreach ($limits as [$limitKey, $max, $decay]) {
            if (RateLimiter::tooManyAttempts($limitKey, $max)) {
                return __('account_otp.too_many', ['minutes' => Display::number((int) ceil(RateLimiter::availableIn($limitKey) / 60))]);
            }
        }

        if (CodeSms::capReached()) {
            return __('account_otp.daily_cap');
        }

        foreach ($limits as [$limitKey, , $decay]) {
            RateLimiter::hit($limitKey, $decay);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttl = (int) self::setting('ttl_seconds', 300);

        Cache::put($key, [
            'code_hash' => self::codeHash($code, $purpose, $hash),
            'expires_at' => $now + $ttl,
            'attempts' => 0,
            'sent_at' => $now,
        ], $ttl + $resend);

        if (app()->runningUnitTests()) {
            self::$sent[] = ['purpose' => $purpose, 'mobile' => $mobile, 'code' => $code];
        }

        if (! CodeSms::code($purpose, $mobile, $code, (int) ceil($ttl / 60), $forName)) {
            // It did not go: nobody has to wait for it, and it does not count against the number.
            Cache::forget($key);

            foreach (array_slice($limits, 0, 2) as [$limitKey, , $decay]) {
                RateLimiter::decrement($limitKey, $decay);
            }

            return __('account_otp.not_sent');
        }

        return null;
    }

    /**
     * Check a code. Returns null when right, else the message to show. A
     * right code is used up unless $consume is false (a form that needs two
     * codes checks both first, then calls consume() for each).
     */
    public static function verify(string $purpose, ?string $mobile, mixed $code, bool $consume = true): ?string
    {
        $mobile = Mobile::normalize($mobile) ?? (string) $mobile;
        $key = self::key($purpose, Mobile::hash($mobile));

        try {
            // One try at a time: many tries sent at the same moment must not count as one.
            return Cache::lock($key.':try', 10)->block(5, fn () => self::check($key, $purpose, $mobile, $code, $consume));
        } catch (LockTimeoutException) {
            return __('account_otp.wait', ['seconds' => Display::number(5)]);
        }
    }

    private static function check(string $key, string $purpose, string $mobile, mixed $code, bool $consume): ?string
    {
        $entry = Cache::get($key);
        $now = now()->getTimestamp();
        $code = trim((string) BanglaInput::digits((string) $code));

        if (! is_array($entry) || $now > $entry['expires_at']) {
            Cache::forget($key);

            return __('account_otp.expired');
        }

        if (preg_match('/^\d{6}$/', $code) !== 1 || ! hash_equals($entry['code_hash'], self::codeHash($code, $purpose, Mobile::hash($mobile)))) {
            $entry['attempts']++;
            $left = (int) self::setting('max_attempts', 5) - $entry['attempts'];

            if ($left <= 0) {
                Cache::forget($key);

                return __('account_otp.exhausted');
            }

            Cache::put($key, $entry, max(1, $entry['expires_at'] - $now));

            return __('account_otp.invalid', ['n' => Display::number($left)]);
        }

        if ($consume) {
            Cache::forget($key);
        }

        return null;
    }

    /** Use up a code that verify(..., consume: false) accepted. */
    public static function consume(string $purpose, ?string $mobile): void
    {
        $mobile = Mobile::normalize($mobile) ?? (string) $mobile;
        Cache::forget(self::key($purpose, Mobile::hash($mobile)));
    }

    /** True while a code for this number and purpose is waiting to be typed. */
    public static function waiting(string $purpose, ?string $mobile): bool
    {
        if ($mobile === null || $mobile === '') {
            return false;
        }

        $entry = Cache::get(self::key($purpose, Mobile::hash($mobile)));

        return is_array($entry) && now()->getTimestamp() <= $entry['expires_at'];
    }

    private static function key(string $purpose, string $hash): string
    {
        return 'otp:'.$purpose.':'.$hash;
    }

    private static function codeHash(string $code, string $purpose, string $hash): string
    {
        return hash_hmac('sha256', $code.'|'.$purpose.'|'.$hash, (string) config('app.key'));
    }

    private static function setting(string $key, mixed $default = null): mixed
    {
        return CodeSettings::get($key, $default);
    }
}
