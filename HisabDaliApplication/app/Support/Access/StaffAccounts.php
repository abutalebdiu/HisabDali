<?php

namespace App\Support\Access;

use App\Models\Membership;
use App\Models\User;
use App\Support\BanglaInput;
use App\Rules\BdMobile;
use Illuminate\Support\Facades\Validator;

/**
 * Adding staff without SMS (M02.02, build note BN-08).
 *
 * 1. The owner types the staff member's mobile number and the system checks it.
 * 2. The number already has an account: no password is asked or shown; an
 *    invite waits on that account and its person taps "যোগ দিন".
 * 3. No account: the owner may give a temporary password in person; the
 *    person must change it at first log in.
 * 4. Or the owner skips the password: the invite waits for that number, and
 *    when that number signs up and is verified, it joins on its own.
 *
 * An owner never sets, sees or changes the password of an account that
 * already exists.
 */
class StaffAccounts
{
    /** Already in this business (active or invited). */
    public const MEMBER = 'member';

    /** Has a HisabDali account. */
    public const ACCOUNT = 'account';

    /** No account yet. */
    public const NONE = 'none';

    /** Not a mobile number. */
    public const INVALID = 'invalid';

    /** "+8801XXXXXXXXX", or null when the value is not a Bangladeshi mobile number. */
    public static function normalise(mixed $value): ?string
    {
        $mobile = BanglaInput::mobile($value);

        if (! is_string($mobile) || $mobile === '') {
            return null;
        }

        return Validator::make(['mobile' => $mobile], ['mobile' => ['string', new BdMobile]])->fails() ? null : $mobile;
    }

    /**
     * What the owner sees after the number check. Only whether an account
     * exists is told, never its name or anything else about it.
     */
    public static function lookup(?string $mobile): string
    {
        if ($mobile === null) {
            return self::INVALID;
        }

        $inBusiness = Membership::query()
            ->where('mobile', $mobile)
            ->whereIn('status', [Membership::ACTIVE, Membership::INVITED])
            ->exists();

        if ($inBusiness) {
            return self::MEMBER;
        }

        return User::query()->where('mobile', $mobile)->exists() ? self::ACCOUNT : self::NONE;
    }

    /**
     * Tie the open invites for this person's number to their account. Once
     * the number is verified they join at once ("auto-sync", step 4);
     * before that the invites wait on the account page for "যোগ দিন".
     *
     * @return int How many businesses they joined.
     */
    public static function linkInvites(User $user): int
    {
        $invites = Membership::withoutGlobalScope('business')
            ->where('mobile', $user->mobile)
            ->where('status', Membership::INVITED)
            ->where('invite_expires_at', '>', now())
            ->get();

        $joined = 0;

        foreach ($invites as $invite) {
            $invite->forceFill(['user_id' => $user->getKey()]);

            if ($user->mobile_verified_at !== null) {
                $invite->forceFill(['status' => Membership::ACTIVE, 'joined_at' => now(), 'invite_expires_at' => null]);
                $joined++;
            }

            $invite->save();
        }

        return $joined;
    }
}
