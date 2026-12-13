<?php

namespace App\Modules\SystemHealth\Support;

use App\Models\AdminMfa;
use App\Models\User;
use App\Support\Auth\Totp;
use App\Support\BanglaInput;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Step-up for the risky admin actions of this module (BR-M24.01-02):
 * signing off a DR drill (admin.backup.approve) and changing the monitor
 * settings. The admin types a fresh code from their authenticator app; it
 * is checked against their own enrolment (admin_mfa) and cannot be used
 * twice (last_used_step). Wrong codes count against the same limit as the
 * admin sign-in (hisabdali.admin.max_tries). Added by hand: the platform
 * has no shared step-up service yet; when M24.01's exists, call it here.
 */
final class StepUp
{
    public static function verify(User $admin, ?string $code): bool
    {
        $key = 'admin-stepup|'.$admin->getKey();
        $max = (int) (config('hisabdali.admin.max_tries') ?? 5);

        if (RateLimiter::tooManyAttempts($key, $max)) {
            return false;
        }

        $code = preg_replace('/\s+/', '', (string) BanglaInput::digits((string) $code)) ?? '';
        $mfa = AdminMfa::query()->find($admin->getKey());

        if ($code === '' || $mfa === null || $mfa->confirmed_at === null) {
            RateLimiter::hit($key, (int) (config('hisabdali.admin.block_seconds') ?? 900));

            return false;
        }

        $step = Totp::verify($mfa->secret, $code, $mfa->last_used_step);

        if ($step === null) {
            RateLimiter::hit($key, (int) (config('hisabdali.admin.block_seconds') ?? 900));

            return false;
        }

        $mfa->forceFill(['last_used_step' => $step])->save();
        RateLimiter::clear($key);

        return true;
    }
}
