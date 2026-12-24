<?php

namespace App\Modules\Family\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Family\Models\FamilyMark;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Staff\Support\StaffInvites;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M53.01 The only writer of family_members. The owner of the business is the
 * head and stands in the list from the first look. A member may have a login:
 * a membership with one of the four levels, made by Staff\Support\StaffInvites
 * like every other. Who wrote something is stopped, never deleted.
 *
 * Added by hand (batch 32).
 */
final class Members
{
    /** The head first, then by name; the stopped ones last. @return Collection<int, FamilyMember> */
    public static function all(Business $business, bool $stopped = true): Collection
    {
        self::head($business);

        return self::query($business)->with('membership.role')->when(! $stopped, fn ($q) => $q->now())
            ->orderByRaw('stopped_at is not null')->orderByDesc('is_head')->orderBy('created_at')->orderBy('name')->get();
    }

    public static function query(Business $business): \Illuminate\Database\Eloquent\Builder
    {
        return FamilyMember::query()->withoutGlobalScope('business')->where('family_members.business_id', $business->getKey());
    }

    /** Names for a picker: id => name. @return array<string, string> */
    public static function options(Business $business, ?string $keep = null): array
    {
        self::head($business);

        return self::query($business)->where(fn ($q) => $q->whereNull('stopped_at')->when($keep !== null, fn ($k) => $k->orWhere('id', $keep)))
            ->orderByDesc('is_head')->orderBy('created_at')->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all();
    }

    /** The owner of the business, made at the first need. */
    public static function head(Business $business): FamilyMember
    {
        $find = fn () => self::query($business)->where('is_head', true)->first();

        return $find() ?? DB::transaction(function () use ($business, $find) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            if ($have = $find()) {
                return $have;
            }

            $login = Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $business->owner_id)->first();
            $head = new FamilyMember(['name' => $login->name ?? $business->owner?->name ?? __('family.head')]);
            $head->forceFill(['business_id' => $business->getKey(), 'membership_id' => $login?->getKey(), 'relation' => FamilyMember::HEAD, 'is_head' => true])->save();

            return $head;
        });
    }

    /** The member of a login. A login with a level of the family that was given on the page of staff gets its member here. */
    public static function ofMembership(Membership $membership): ?FamilyMember
    {
        $business = \App\Support\Access\CurrentBusiness::id() === (string) $membership->business_id ? \App\Support\Access\CurrentBusiness::get() : Business::query()->find($membership->business_id);

        if (! Family::on($business)) {
            return null;
        }

        if (($have = self::query($business)->where('membership_id', $membership->getKey())->first()) !== null) {
            return $have;
        }

        if ((string) $business->owner_id === (string) $membership->user_id) {
            return self::head($business);
        }

        return ! Levels::is($membership->role?->key) ? null : DB::transaction(function () use ($business, $membership) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            return self::query($business)->where('membership_id', $membership->getKey())->first() ?? tap(new FamilyMember(['name' => $membership->name, 'relation' => 'other']), function (FamilyMember $member) use ($business, $membership) {
                $member->forceFill(['business_id' => $business->getKey(), 'membership_id' => $membership->getKey()])->save();
            });
        });
    }

    /**
     * @param  array{name: string, relation: string, relation_words?: ?string}  $data
     * @param  array{mobile: string, level: string, access?: ?string, password?: ?string}|null  $login
     * @return array{0: FamilyMember, 1: ?string} the member and how the login was made (StaffInvites)
     */
    public static function add(Business $business, User $by, array $data, ?array $login = null): array
    {
        self::head($business);

        return DB::transaction(function () use ($business, $by, $data, $login) {
            self::lock($business);

            if (self::query($business)->now()->count() >= (int) config('hisabdali.family.members_max', 30)) {
                throw new FamilyException('too_many', 'name', ['max' => \App\Support\Display::number((int) config('hisabdali.family.members_max', 30))]);
            }

            $member = new FamilyMember($data);
            $member->forceFill(['business_id' => $business->getKey(), 'created_by' => $by->getKey()])->save();
            Audit::record('home.family.member.added', $member, summary: __('family.audit.added', [], 'bn'), business: $business);

            return [$member, $login === null ? null : self::login($business, $member, $by, $login)];
        });
    }

    /** @param array{name: string, relation?: string, relation_words?: ?string} $data */
    public static function change(Business $business, FamilyMember $member, array $data): void
    {
        DB::transaction(function () use ($business, $member, $data) {
            self::lock($business);
            // The head stays the head.
            $member->fill($member->is_head ? ['name' => $data['name']] : $data)->save();
            Audit::record('home.family.member.changed', $member, summary: __('family.audit.changed', [], 'bn'), business: $business);
        });
    }

    /** @param array{mobile: string, level: string, access?: ?string, password?: ?string} $login */
    public static function giveLogin(Business $business, FamilyMember $member, User $by, array $login): string
    {
        return DB::transaction(function () use ($business, $member, $by, $login) {
            self::lock($business);
            $member->refresh();

            if ($member->isStopped() || $member->is_head || ($member->membership !== null && $member->membership->status !== Membership::REMOVED)) {
                throw new FamilyException('has_login', 'mobile');
            }

            return self::login($business, $member, $by, $login);
        });
    }

    /** Another level; what the member may open changes with the next page. */
    public static function level(Business $business, FamilyMember $member, string $level): void
    {
        DB::transaction(function () use ($business, $member, $level) {
            self::lock($business);
            $login = $member->refresh()->membership;

            if ($member->is_head || $login === null || $login->isOwner()) {
                throw new FamilyException('no_login', 'level');
            }

            $old = $login->role?->key;
            $login->forceFill(['role_id' => Levels::role($business, $level)->getKey()])->save();
            Audit::record('home.family.level.changed', $login, summary: __('family.audit.level', ['level' => __('family.levels.'.$level.'.name', [], 'bn')], 'bn'),
                changes: ['level' => [$old, $level]], business: $business);
        });
    }

    /** Not counted any more and no way in; what was written stays. An invite nobody took goes. */
    public static function stop(Business $business, FamilyMember $member): void
    {
        DB::transaction(function () use ($business, $member) {
            self::lock($business);
            $member->refresh();

            if ($member->is_head) {
                throw new FamilyException('head_stays');
            }
            if ($member->isStopped()) {
                return;
            }

            $member->membership !== null && $member->membership->status !== Membership::REMOVED && StaffInvites::stop($member->membership);
            $member->refresh()->forceFill(['stopped_at' => now()])->save();
            Audit::record('home.family.member.stopped', $member, summary: __('family.audit.stopped', [], 'bn'), business: $business);
        });
    }

    /** Back in the list; somebody who had a login is invited again with the same level. */
    public static function bringBack(Business $business, FamilyMember $member, User $by): bool
    {
        return DB::transaction(function () use ($business, $member, $by) {
            self::lock($business);
            $member->refresh()->forceFill(['stopped_at' => null])->save();
            $invited = $member->membership?->status === Membership::REMOVED;
            $invited && StaffInvites::restore($member->membership, $by);
            Audit::record('home.family.member.back', $member, summary: __('family.audit.back', [], 'bn'), business: $business);

            return $invited;
        });
    }

    /** Only somebody added by mistake: nothing is written under the name and there is no login. */
    public static function delete(Business $business, FamilyMember $member): void
    {
        DB::transaction(function () use ($business, $member) {
            self::lock($business);

            if (! self::deletable($member->refresh())) {
                throw new FamilyException('has_entries');
            }

            Audit::record('home.family.member.deleted', $member, summary: __('family.audit.deleted', [], 'bn'), business: $business);
            $member->delete();
        });
    }

    public static function deletable(FamilyMember $member): bool
    {
        return ! $member->is_head && $member->membership === null
            && ! FamilyMark::query()->withoutGlobalScope('business')->where(fn ($q) => $q->where('member_id', $member->getKey())->orWhere('paid_by', $member->getKey()))->exists();
    }

    /** People who can open what this member costs: the head and every login that sees everything, or the common costs too when $common. @return list<array{name: string, how: string}> */
    public static function whoSees(Business $business): array
    {
        $out = [];

        foreach (Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Membership::ACTIVE)->with('role')->orderBy('created_at')->get() as $login) {
            if (($rights = FamilyRights::of($login))->seesAll()) {
                $out[] = ['name' => (string) ($rights->member?->name ?? $login->name), 'how' => $login->isOwner() ? 'head' : ($rights->manages() ? 'full' : 'look')];
            }
        }

        return $out;
    }

    /** M01.05: somebody deletes the account: the name goes from the lists of families, and all names of the families that closed with it. */
    public static function forget(string $userId): void
    {
        $gone = (string) config('hisabdali.account_security.deleted_name', 'মুছে ফেলা ব্যবহারকারী');
        DB::table('family_members')->whereIn('membership_id', DB::table('memberships')->where('user_id', $userId)->select('id'))->update(['name' => $gone, 'relation_words' => null]);
        DB::table('family_members')->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['name' => $gone, 'relation_words' => null]);
    }

    /** @param array{mobile: string, level: string, access?: ?string, password?: ?string} $login */
    private static function login(Business $business, FamilyMember $member, User $by, array $login): string
    {
        $old = Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('mobile', $login['mobile'])->first();

        // The number belonged to another member: that one is brought back instead, or the entries would change hands.
        if ($old !== null && self::query($business)->where('membership_id', $old->getKey())->whereKeyNot($member->getKey())->exists()) {
            throw new FamilyException('number_known', 'mobile');
        }

        [$membership, $how] = StaffInvites::add($business, $by, $member->name, $login['mobile'], (string) Levels::role($business, $login['level'])->getKey(), $login['access'] ?? null, $login['password'] ?? null);
        $member->forceFill(['membership_id' => $membership->getKey()])->save();
        $member->setRelation('membership', $membership);
        Audit::record('home.family.login.given', $membership, summary: __('family.audit.login', ['level' => __('family.levels.'.$login['level'].'.name', [], 'bn')], 'bn'), business: $business);

        return $how;
    }

    private static function lock(Business $business): void
    {
        Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
    }
}
