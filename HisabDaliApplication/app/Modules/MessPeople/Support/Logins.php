<?php

namespace App\Modules\MessPeople\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\Mess\Support\MessRoles;
use App\Modules\Parties\Models\Party;
use App\Modules\Staff\Support\StaffInvites;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M54.01 The login of a member: a membership with the role mess_member, made
 * by Staff\Support\StaffInvites like every other. No page of the mess gives
 * any other role; mess_manager comes with the change of manager only
 * (Support\Managers). Somebody who has a login here already (the owner, a
 * staff member) keeps it and its role, it is only joined to the member.
 *
 * Added by hand (batch 33).
 */
final class Logins
{
    /** The number had a login in this business already. */
    public const JOINED = 'joined';

    /**
     * @param  array{mobile?: ?string, access?: ?string, password?: ?string}  $login  mobile only when the person has none yet
     * @return string how the way in was made (StaffInvites), or JOINED
     *
     * @throws MessException gone, has_login, need_mobile, mobile_used, login_known
     */
    public static function give(Business $business, MessMember $member, User $by, array $login): string
    {
        return DB::transaction(function () use ($business, $member, $by, $login) {
            Mess::lock($business);
            $member->refresh()->load('party', 'membership');

            if ($member->left_on !== null) {
                throw new MessException('gone', 'mobile');
            }
            if (self::live($member)) {
                throw new MessException('mess_people.errors.has_login', 'mobile');
            }

            $mobile = self::number($business, $member->party, $login['mobile'] ?? null);
            $have = Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('mobile', $mobile)->first();

            if ($have !== null && MessMember::query()->withoutGlobalScope('business')->where('membership_id', $have->getKey())->whereNull('left_on')->whereKeyNot($member->getKey())->exists()) {
                throw new MessException('mess_people.errors.login_known', 'mobile');
            }

            if ($have !== null && $have->status !== Membership::REMOVED) {
                [$membership, $how] = [$have, self::JOINED];
            } else {
                // Who runs the mess gets the role of the manager with the login, when the one who gives it may change the manager.
                $runs = (string) Managers::now($business)?->member_id === (string) $member->getKey() && \App\Support\Access\Access::allows('home.mess.manager.change');
                [$membership, $how] = StaffInvites::add($business, $by, $member->name(), $mobile, (string) MessRoles::role($business, $runs ? MessRoles::MANAGER : MessRoles::MEMBER)->getKey(), $login['access'] ?? null, $login['password'] ?? null);
            }

            $member->forceFill(['membership_id' => $membership->getKey()])->save();
            $member->setRelation('membership', $membership);
            Audit::record('home.mess.login.given', $membership, summary: __('mess_people.audit.login_given', [], 'bn'), business: $business);

            return $how;
        });
    }

    /** No way in any more; an owner or a staff member keeps the login that was not made here. */
    public static function stop(Business $business, MessMember $member): bool
    {
        return DB::transaction(function () use ($business, $member) {
            $login = $member->load('membership.role')->membership;

            if ($login === null || $login->status === Membership::REMOVED || ! MessRoles::is($login->role?->key)) {
                return false;
            }

            // A manager who left comes back as a member.
            $login->role->key === MessRoles::MANAGER && $login->forceFill(['role_id' => MessRoles::role($business, MessRoles::MEMBER)->getKey()])->save();
            StaffInvites::stop($login);
            $member->unsetRelation('membership')->refresh();
            Audit::record('home.mess.login.stopped', $member, summary: __('mess_people.audit.login_stopped', [], 'bn'), business: $business);

            return true;
        });
    }

    /** May he open the app now, or is he asked to? */
    public static function live(MessMember $member): bool
    {
        return $member->membership !== null && $member->membership->status !== Membership::REMOVED;
    }

    /** Other role of a member's login, only when it is one of the two of a mess. Inside the transaction of Managers. */
    public static function role(Business $business, ?MessMember $member, string $key): void
    {
        $login = $member?->load('membership.role')->membership;

        if ($login !== null && MessRoles::is($login->role?->key) && $login->role->key !== $key) {
            $login->forceFill(['role_id' => MessRoles::role($business, $key)->getKey()])->save();
        }
    }

    public static function ofOwner(Business $business): ?Membership
    {
        return Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $business->owner_id)->where('status', Membership::ACTIVE)->first();
    }

    /** The number of the person in M10; a new one is written there. */
    private static function number(Business $business, Party $party, ?string $typed): string
    {
        if (filled($party->mobile)) {
            return (string) $party->mobile;
        }
        if (blank($typed)) {
            throw new MessException('mess_people.errors.need_mobile', 'mobile');
        }
        if (Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->where('mobile', $typed)->exists()) {
            throw new MessException('mess_people.errors.mobile_used', 'mobile');
        }

        $party->forceFill(['mobile' => $typed])->save();

        return (string) $typed;
    }
}
