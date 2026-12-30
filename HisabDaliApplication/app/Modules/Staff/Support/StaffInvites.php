<?php

namespace App\Modules\Staff\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\StaffAccounts;
use App\Support\FieldRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * M02.02 The one way to let somebody into a business (BN-08), used by the
 * pages of staff and, since batch 32, by those of a family (M53.01): an
 * existing account only ever gets an invite, a new number waits for its
 * person or gets a temporary password that must be changed, a stopped person
 * comes back on the same row. Taken out of MembershipController without a
 * change (batch 32). Since batch 49 an invited person who has an account reads
 * it in the app at once (notice staff.invite); the SMS is InviteSms, which the
 * page calls when the invitation is saved.
 */
final class StaffInvites
{
    public const PASSWORD = 'password';

    public const ACCOUNT = 'account';

    public const WAITING = 'waiting';

    /** Added by which way: PASSWORD, ACCOUNT (an invite to accept) or WAITING (no account yet). */
    public static function add(Business $business, User $by, string $name, string $mobile, string $roleId, ?string $access = null, ?string $password = null): array
    {
        $lookup = StaffAccounts::lookup($mobile);
        $user = $lookup === StaffAccounts::ACCOUNT ? User::query()->where('mobile', $mobile)->first() : null;
        $withPassword = $lookup === StaffAccounts::NONE && $access === 'password';

        $membership = Membership::query()->where('business_id', $business->getKey())->where('mobile', $mobile)->where('status', Membership::REMOVED)->first()
            ?? new Membership(['mobile' => $mobile]);

        $membership->fill(['name' => $name, 'role_id' => $roleId]);
        $membership->forceFill([
            'status' => Membership::INVITED,
            'user_id' => $user?->getKey(),
            'invited_by' => $by->getKey(),
            'invite_expires_at' => now()->addDays(config('hisabdali.staff.invite_days')),
            'invite_resend_count' => 0,
            'joined_at' => null,
            'removed_at' => null,
            'removed_reason' => null,
        ]);

        if ($withPassword) {
            // A new account with the owner's temporary password; the person must change it at first log in.
            $staff = new User(['name' => $name, 'mobile' => $mobile, 'password' => $password, 'locale' => app()->getLocale()]);
            $staff->forceFill(['must_change_password' => true, 'added_by' => $by->getKey()])->save();

            $membership->forceFill(['status' => Membership::ACTIVE, 'user_id' => $staff->getKey(), 'joined_at' => now(), 'invite_expires_at' => null]);
        }

        $membership->save();
        self::tell($business, $membership);

        return [$membership, match (true) {
            $withPassword => self::PASSWORD,
            $user !== null => self::ACCOUNT,
            default => self::WAITING,
        }];
    }

    /** An invite not yet taken goes (true); an active person is stopped, and what they entered stays (false). */
    public static function stop(Membership $membership, ?string $reason = null): bool
    {
        if ($membership->status === Membership::INVITED) {
            $membership->delete();

            return true;
        }

        $membership->forceFill(['status' => Membership::REMOVED, 'removed_at' => now(), 'removed_reason' => $reason])->save();

        return false;
    }

    /** The 7 days start again (BR-M02.02-02); false when it was sent often enough. */
    public static function resend(Membership $membership): bool
    {
        if ($membership->invite_resend_count >= config('hisabdali.staff.max_resends')) {
            return false;
        }

        // One row is changed once: of two presses at the same moment only one goes on (the other finds nothing to do).
        $done = Membership::query()->withoutGlobalScope('business')->whereKey($membership->getKey())->where('status', Membership::INVITED)
            ->where('invite_resend_count', $membership->invite_resend_count)
            ->update(['invite_resend_count' => $membership->invite_resend_count + 1, 'invite_expires_at' => now()->addDays(config('hisabdali.staff.invite_days')), 'updated_at' => now()]);
        $membership->refresh();
        $membership->status === Membership::INVITED && $done > 0 && self::tell($membership->business()->firstOrFail(), $membership);

        return $done > 0;
    }

    /** A stopped person is invited again with the old role; false when another press did it a moment ago. */
    public static function restore(Membership $membership, User $by): bool
    {
        return DB::transaction(function () use ($membership, $by): bool {
            // Of two presses at once the second waits here and finds the row invited.
            if (Membership::query()->withoutGlobalScope('business')->lockForUpdate()->find($membership->getKey())?->status !== Membership::REMOVED) {
                $membership->refresh();

                return false;
            }

            $membership->forceFill([
                'status' => Membership::INVITED,
                'invited_by' => $by->getKey(),
                'invite_expires_at' => now()->addDays(config('hisabdali.staff.invite_days')),
                'invite_resend_count' => 0,
                'removed_at' => null,
                'removed_reason' => null,
            ])->save();
            self::tell($membership->business()->firstOrFail(), $membership);

            return true;
        });
    }

    /** NTF-04 in the app, free, to somebody who has an account: "join" stands on the page it opens. */
    private static function tell(Business $business, Membership $membership): void
    {
        if ($membership->user_id === null || $membership->status !== Membership::INVITED) {
            return;
        }

        $locale = User::query()->whereKey($membership->user_id)->value('locale') === 'en' ? 'en' : 'bn';
        Notify::send($business, [(string) $membership->user_id], 'staff.invite', [
            'business' => (string) $business->name, 'role' => InviteSms::role($membership->role()->withoutGlobalScope('business')->first(), $locale), 'days' => (int) config('hisabdali.staff.invite_days'),
            'title_key' => 'staff.notice.title', 'body_key' => 'staff.notice.body',
        ], route('account.home', absolute: false));
    }

    // ------------------------------------------------------------- rules of the forms

    /** A stopped person can be invited again on the same row, so only active and invited rows count (FR-M02.02-02, -04). @return list<mixed> */
    public static function mobileRules(?string $businessId): array
    {
        return [...FieldRules::mobile(), Rule::unique('memberships', 'mobile')->where('business_id', $businessId)->whereIn('status', [Membership::ACTIVE, Membership::INVITED])];
    }

    /** BN-08: only for a number with no account; add() ignores it for an existing account. @return list<mixed> */
    public static function passwordRules(): array
    {
        return ['string', 'min:8', 'max:64', 'confirmed'];
    }

    /** At most 10 new invites per business per day (BR-M02.02-01, OI-45). */
    public static function dayIsFull(): bool
    {
        return Membership::query()
            ->where('invite_expires_at', '>=', now('Asia/Dhaka')->startOfDay()->addDays(config('hisabdali.staff.invite_days'))->utc())
            ->count() >= config('hisabdali.staff.daily_invites');
    }
}
