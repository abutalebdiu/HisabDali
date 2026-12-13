<?php

namespace App\Modules\AccountSecurity\Support;

use App\Modules\Templates\Models\NotificationTemplate;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * One-time codes for M01.05 (delete account), M01.06 (change number,
 * number release, recovery) and M26.04 (guardian consent). Added by hand.
 *
 * STAND-IN until SMS sending (M22.01) and the otp_requests table (M01.01)
 * exist. Unlike the sign-up page's sample (any 6 digits pass), a real
 * 6-digit code is made and checked here, so the flows behave as they will:
 *  - the code lives hisabdali.account_security.otp.ttl_seconds (300) and
 *    allows max_attempts (5) wrong tries; a new code replaces the old one
 *    (BR-M01.01-01, -02, FR-M01.01-03);
 *  - "আবার পাঠান" waits resend_seconds (60); per number 3 an hour and 5 a
 *    day, per IP address 20 an hour (BR-M01.01-04), counted per purpose's
 *    number (a guardian's number for guardian codes, FR-M26.04-05);
 *  - only an HMAC of the code is kept, in the cache, never the code.
 * Nothing is sent: on a local machine the code is written to the log (with
 * the number masked); in tests it is kept in Otp::$sent; elsewhere it is
 * not shown anywhere.
 */
class Otp
{
    public const PURPOSES = ['delete_account', 'change_mobile_old', 'change_mobile_new', 'number_release', 'recovery_reset', 'guardian_consent'];

    /** SMS template of each purpose (Templates module); others use otp.code. */
    private const TEMPLATES = [
        'delete_account' => 'otp.code_delete',
        'change_mobile_old' => 'otp.code_change_mobile',
        'change_mobile_new' => 'otp.code_change_mobile',
    ];

    /** @var list<array{purpose: string, mobile: string, code: string}> codes made while tests run */
    public static array $sent = [];

    /** Send a code. Returns null when sent, else the message to show. */
    public static function send(string $purpose, string $mobile, ?string $ip = null): ?string
    {
        $mobile = Mobile::normalize($mobile) ?? $mobile;
        $hash = Mobile::hash($mobile);
        $key = self::key($purpose, $hash);
        $now = now()->getTimestamp();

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

        $cap = self::setting('daily_cap');

        if ($cap !== null && RateLimiter::tooManyAttempts('otp-platform-day', (int) $cap)) {
            return __('account_otp.daily_cap');
        }

        foreach ($limits as [$limitKey, , $decay]) {
            RateLimiter::hit($limitKey, $decay);
        }

        if ($cap !== null) {
            RateLimiter::hit('otp-platform-day', 86400);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttl = (int) self::setting('ttl_seconds', 300);

        Cache::put($key, [
            'code_hash' => self::codeHash($code, $purpose, $hash),
            'expires_at' => $now + $ttl,
            'attempts' => 0,
            'sent_at' => $now,
        ], $ttl + $resend);

        self::deliver($purpose, $mobile, $code, $ttl);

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
        return config('hisabdali.account_security.otp.'.$key, $default);
    }

    private static function deliver(string $purpose, string $mobile, string $code, int $ttl): void
    {
        if (app()->runningUnitTests()) {
            self::$sent[] = ['purpose' => $purpose, 'mobile' => $mobile, 'code' => $code];

            return;
        }

        if (! app()->environment('local') || ! self::setting('log_in_local', true)) {
            return;
        }

        $text = null;

        try {
            if (class_exists(NotificationTemplate::class) && Schema::hasTable('notification_templates')) {
                $text = NotificationTemplate::render(self::TEMPLATES[$purpose] ?? 'otp.code', 'sms', 'bn', [
                    'app' => 'হিসাবডালি', 'code' => $code, 'minutes' => (int) ceil($ttl / 60), 'hash' => '',
                ])['body'] ?? null;
            }
        } catch (Throwable) {
            $text = null;
        }

        Log::info('OTP stand-in (local only, not sent) '.$purpose.' to '.Mobile::masked($mobile).': '.$code.($text ? ' — '.$text : ''));
    }
}
