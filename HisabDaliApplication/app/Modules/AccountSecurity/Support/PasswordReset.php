<?php

namespace App\Modules\AccountSecurity\Support;

use App\Models\User;
use App\Modules\NumberChange\Support\MobileChange;
use App\Support\Access\StaffAccounts;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M01.02 A new password for somebody who forgot theirs, after the code to the
 * number was checked (Otp, purpose password_reset). Every device and browser
 * is signed out (SEC-16) and the number is told. Not for:
 *  - an account nobody used for long: the SIM may be somebody else's by now,
 *    so it goes the way of M01.06 with questions and an admin (SEC-20);
 *  - an account support has closed;
 *  - a HisabDali admin whose authenticator is not set up yet: a SIM alone must
 *    not open the admin pages.
 * Added by hand (batch 19).
 */
final class PasswordReset
{
    /** Null when done, else what to say. Only after the code was right, so it may tell whether there is an account. */
    public static function run(string $mobile, string $password): ?string
    {
        $user = null;

        $error = DB::transaction(function () use ($mobile, $password, &$user) {
            $user = User::query()->where('mobile', $mobile)->lockForUpdate()->first();

            if ($user === null) {
                return __('account_otp.no_account');
            }

            if (MobileChange::isDormant($user)) {
                return __('account_otp.dormant');
            }

            if (! $user->isActive()) {
                return __('account_otp.closed');
            }

            if (self::adminWithoutAuthenticator($user)) {
                return __('account_otp.admin');
            }

            // An account a shop made with a temporary password is its person's own from now on (BN-08).
            $user->forceFill(['password' => $password, 'must_change_password' => false, 'mobile_verified_at' => $user->mobile_verified_at ?? now()])->save();
            StaffAccounts::linkInvites($user);
            Audit::record('core.account.password.reset', $user, summary: __('account_otp.audit.reset', ['last4' => Mobile::last4($mobile)], 'bn'), changes: ['password' => ['•', '•']], meta: ['by' => 'sms_code'], business: false, actor: $user);

            return null;
        });

        if ($error !== null) {
            return $error;
        }

        Devices::signOutOthers($user, null, 'password_reset', audit: false);
        Notice::security($mobile, __('account_otp.reset_sms', [], $user->locale === 'en' ? 'en' : 'bn'), 'password_reset');

        return null;
    }

    private static function adminWithoutAuthenticator(User $user): bool
    {
        return $user->platformAdmin()->where('status', 'active')->exists()
            && ! DB::table('admin_mfa')->where('user_id', $user->getKey())->whereNotNull('confirmed_at')->exists();
    }
}
