<?php

namespace App\Modules\MessPeople\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M54.01 The only writer of mess_members: who comes, changes, leaves and
 * comes back. A person is a party of M10 (role member) and the same mobile is
 * the same person; each time in the mess is a row of its own, so his money
 * follows him from one to the next. Whoever writes waits for Mess::lock.
 * The log says what was done, never who or how much. Added by hand (batch 33).
 */
final class Members
{
    /** Tables of the other parts in which a member stands: table => [columns]; who is there was no slip. */
    private const WRITTEN = ['mess_turns' => ['member_id'], 'mess_costs' => ['member_id'], 'mess_managers' => ['member_id', 'from_member_id'], 'mess_messages' => ['member_id']];

    /**
     * Somebody comes to live or eat here. A form sent twice (form_key) does it once.
     *
     * @param  array<string, mixed>  $data  party_id, or name and mobile (same = the mobile is this person, again = another person of the same name); joined_on, seat_id, eats, usual (hundredths of each meal), sms_ok, opening_paisa (above 0 = he had paid in, below 0 = he owed), form_key
     *
     * @throws MessException
     */
    public static function join(Business $business, User $by, array $data): MessMember
    {
        return DB::transaction(function () use ($business, $by, $data) {
            Mess::lock($business);
            $key = $data['form_key'] ?? null;

            if ($key !== null && ($done = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $done;
            }
            if (self::query($business)->whereNull('left_on')->count() >= (int) MessSettings::get('members_max')) {
                throw new MessException('mess_people.errors.members_max', 'name', ['n' => Display::number(MessSettings::get('members_max'))]);
            }
            if ($data['joined_on'] > Mess::today()) {
                throw new MessException('day_later', 'joined_on');
            }

            Open::from($business, $data['joined_on'], field: 'joined_on');
            $party = self::whom($business, $data);
            $last = self::query($business)->where('party_id', $party->getKey())->orderByRaw('left_on is null desc')->orderByDesc('left_on')->first();

            if ($last !== null && $last->left_on === null) {
                throw new MessException('mess_people.errors.here', 'name', ['name' => $party->name]);
            }
            if ($last !== null && $last->left_on->toDateString() >= $data['joined_on']) {
                throw new MessException('mess_people.errors.after_left', 'joined_on', ['name' => $party->name, 'date' => Display::date($last->left_on)]);
            }

            PartyRoles::open($party, 'member');
            $member = new MessMember;
            $member->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'joined_on' => $data['joined_on'], 'form_key' => $key, 'created_by' => $by->getKey()]);
            self::fields($member, $data, $by);
            $member->save();
            $member->setRelation('party', $party);
            filled($data['seat_id'] ?? null) && Stays::put($business, $member, (string) $data['seat_id'], $data['joined_on'], (string) $by->getKey());

            if (($data['opening_paisa'] ?? 0) !== 0) {
                // Somebody who was here before has his account already; what is open on it goes on by itself.
                $last === null || throw new MessException('mess_people.errors.opening_known', 'opening', ['name' => $party->name]);
                self::opening($member, (int) $data['opening_paisa'], $by);
            }

            self::log($business, 'joined', $member);

            return $member;
        });
    }

    /**
     * Many at once, all of them or nobody.
     *
     * @param  array<int, array<string, mixed>>  $rows  each as join(), the key is the row of the form
     * @return list<MessMember>
     *
     * @throws MessException field = "rows.3.name"
     */
    public static function joinMany(Business $business, User $by, array $rows, string $formKey): array
    {
        return DB::transaction(function () use ($business, $by, $rows, $formKey) {
            Mess::lock($business);
            $out = [];

            foreach ($rows as $i => $row) {
                try {
                    // The key of each row comes from the key of the form, so the same table sent twice makes the same people.
                    $out[] = self::join($business, $by, ['form_key' => (string) \Ramsey\Uuid\Uuid::uuid5($formKey, 'row-'.$i)] + $row);
                } catch (MessException $e) {
                    throw new MessException($e->key, 'rows.'.$i.'.'.$e->field, $e->values);
                }
            }

            return $out;
        });
    }

    /**
     * What is written of a member; the name and mobile only when they are given (the caller has checked core.party.party.update).
     *
     * @param  array<string, mixed>  $data  joined_on, eats, usual, sms_ok, name, mobile, opening_paisa
     *
     * @throws MessException
     */
    public static function change(Business $business, MessMember $member, User $by, array $data): void
    {
        DB::transaction(function () use ($business, $member, $by, $data) {
            Mess::lock($business);
            $member->refresh();
            $old = $member->joined_on->toDateString();
            $new = $data['joined_on'] ?? $old;

            if ($new !== $old) {
                self::newFirstDay($business, $member, $old, $new);
                $member->joined_on = $new;
            }

            class_exists(\App\Modules\MessMeals\Support\Meals::class) && \App\Modules\MessMeals\Support\Meals::beforeChange($business, $member, $data, (string) $by->getKey());
            self::fields($member, $data, $by);
            $member->save();
            $changed = $member->wasChanged();

            if (array_key_exists('name', $data) || array_key_exists('mobile', $data)) {
                $party = $member->party;
                $party->fill(array_intersect_key($data, ['name' => 1, 'mobile' => 1]));

                if ($party->isDirty('mobile') && filled($party->mobile) && self::parties($business)->where('mobile', $party->mobile)->whereKeyNot($party->getKey())->exists()) {
                    throw new MessException('mess_people.errors.mobile_used', 'mobile');
                }

                $changed = $party->isDirty() || $changed;
                $party->isDirty() && $party->save();
            }

            array_key_exists('opening_paisa', $data) && self::opening($member, (int) $data['opening_paisa'], $by);
            $changed && self::log($business, 'changed', $member);
        });
    }

    /** SMS yes or no, a word of the member himself; who wrote it down and when is kept. */
    public static function sms(Business $business, MessMember $member, User $by, bool $yes): void
    {
        self::change($business, $member, $by, ['sms_ok' => $yes]);
    }

    /**
     * The last day in the mess. His seat is free from the next day, his login
     * stops, and what he gets or owes stays in the list until it is settled.
     *
     * @throws MessException manager_first, day_first, meals_after, closed
     */
    public static function leave(Business $business, MessMember $member, string $day): void
    {
        DB::transaction(function () use ($business, $member, $day) {
            Mess::lock($business);
            $member->refresh();

            if ($member->left_on !== null) {
                throw new MessException('gone');
            }
            if ($day > Mess::today()) {
                throw new MessException('day_later', 'day');
            }
            if ($day < $member->joined_on->toDateString()) {
                throw new MessException('mess_people.errors.day_first', 'day', ['date' => Display::date($member->joined_on)]);
            }

            $manager = Managers::now($business);

            if ($manager?->member_id !== null && (string) $manager->member_id === (string) $member->getKey()) {
                throw new MessException('mess_people.errors.manager_first', 'day');
            }

            // The day itself is still his: only the days after it change.
            $day < Mess::today() && Open::from($business, CarbonImmutable::parse($day)->addDay()->toDateString());

            if (($late = self::lastMeal($member)) !== null && $late > $day) {
                throw new MessException('mess_people.errors.meals_after', 'day', ['date' => Display::date(CarbonImmutable::parse($late))]);
            }

            Schema::hasTable('mess_meals') && DB::table('mess_meals')->where('member_id', $member->getKey())->where('day', '>', $day)->delete();
            Stays::end($business, $member, $day);
            $member->forceFill(['left_on' => $day])->save();
            class_exists(\App\Modules\MessMeals\Support\Meals::class) && \App\Modules\MessMeals\Support\Meals::left($business, $member);
            Logins::stop($business, $member);
            self::log($business, 'left', $member);
        });
    }

    /**
     * Leaving was a slip: he never went away. The seat comes back too when nobody took it.
     *
     * @return bool is his seat as before
     *
     * @throws MessException here, closed
     */
    public static function undoLeave(Business $business, MessMember $member): bool
    {
        return DB::transaction(function () use ($business, $member) {
            Mess::lock($business);
            $member->refresh();

            if ($member->left_on === null || ! self::isLast($business, $member)) {
                throw new MessException('mess_people.errors.here', 'form', ['name' => $member->name()]);
            }

            $day = $member->left_on->toDateString();
            $day < Mess::today() && Open::from($business, CarbonImmutable::parse($day)->addDay()->toDateString(), field: 'form');
            $member->forceFill(['left_on' => null])->save();
            $seat = Stays::reopen($business, $member, $day);
            self::log($business, 'leave_undone', $member);

            return $seat;
        });
    }

    /** He comes back: a new row of the same person, what he got or owed goes on by itself. @param array<string, mixed> $data as join() without the person */
    public static function back(Business $business, MessMember $old, User $by, array $data): MessMember
    {
        return DB::transaction(function () use ($business, $old, $by, $data) {
            $member = self::join($business, $by, ['party_id' => (string) $old->party_id] + $data + ['eats' => $old->eats, 'usual' => $old->usual, 'sms_ok' => $old->sms_ok]);

            // The owner and a staff member kept their login; one given by the mess stopped and is given again when it is wanted.
            if ($member->membership_id === null && Logins::live($old->loadMissing('membership.role'))) {
                $member->forceFill(['membership_id' => $old->membership_id])->save();
            }

            return $member;
        });
    }

    /** The owner lives in the mess too: his number, his login, and his role stays owner. @throws MessException */
    public static function ownerIn(Business $business, User $by, array $data): MessMember
    {
        return DB::transaction(function () use ($business, $by, $data) {
            Mess::lock($business);
            $login = Logins::ofOwner($business) ?? throw new MessException('mess_people.errors.no_owner');

            if (($have = self::ownerMember($business)) !== null) {
                return $have;
            }

            $party = filled($login->mobile) ? self::parties($business)->where('mobile', $login->mobile)->first() : null;
            $member = self::join($business, $by, ($party === null ? ['name' => $login->name, 'mobile' => $login->mobile, 'again' => true] : ['party_id' => (string) $party->getKey()]) + $data);
            $member->forceFill(['membership_id' => $login->getKey()])->save();

            return $member;
        });
    }

    /** The member who is the owner of the mess, here now, or null. */
    public static function ownerMember(Business $business): ?MessMember
    {
        $login = Logins::ofOwner($business);

        return $login === null ? null : self::query($business)->whereNull('left_on')->where('membership_id', $login->getKey())->first();
    }

    /** Somebody written by mistake: no meal, turn, cost or money stands under the name. @throws MessException has_entries */
    public static function remove(Business $business, MessMember $member): void
    {
        DB::transaction(function () use ($business, $member) {
            Mess::lock($business);

            if (! self::removable($business, $member->refresh())) {
                throw new MessException('mess_people.errors.has_entries', 'form', ['name' => $member->name()]);
            }

            self::log($business, 'removed', $member);
            Stays::query($business)->where('member_id', $member->getKey())->delete();
            Schema::hasTable('mess_meals') && DB::table('mess_meals')->where('member_id', $member->getKey())->delete();
            $member->delete();
        });
    }

    /** With at most the one seat he came with; nobody who left, runs the mess or has a login of his own. */
    public static function removable(Business $business, MessMember $member): bool
    {
        if ($member->left_on !== null || ($member->membership !== null && ! $member->membership->isOwner() && $member->membership->status !== \App\Models\Membership::REMOVED)
            || self::lastMeal($member) !== null || Stays::query($business)->where('member_id', $member->getKey())->count() > 1) {
            return false;
        }

        foreach (self::WRITTEN as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column) && DB::table($table)->where($column, $member->getKey())->exists()) {
                    return false;
                }
            }
        }

        // His money follows the person: of a former time it may stay, from this time none.
        $first = ! self::query($business)->where('party_id', $member->party_id)->whereKeyNot($member->getKey())->exists();

        return ! DB::table('ledger_lines')->where('business_id', $business->getKey())->where('party_id', $member->party_id)
            ->when(! $first, fn ($q) => $q->where('entry_date', '>=', $member->joined_on->toDateString()))->exists();
    }

    /** The last day with a meal of his own or of a guest, or null; what he wants to eat on later days, or what is only proposed for a day nobody has checked, is no meal yet. */
    public static function lastMeal(MessMember $member, bool $first = false): ?string
    {
        if (! Schema::hasTable('mess_meals')) {
            return null;
        }

        $day = DB::table('mess_meals')->where('member_id', $member->getKey())->whereRaw('breakfast + lunch + dinner + guest_breakfast + guest_lunch + guest_dinner > 0')->where('day', '<=', Mess::today())
            ->where(fn ($q) => $q->where('by_self', true)->orWhereExists(fn ($d) => $d->selectRaw('1')->from('mess_days')->whereColumn('mess_days.business_id', 'mess_meals.business_id')->whereColumn('mess_days.day', 'mess_meals.day')))->{$first ? 'min' : 'max'}('day');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    /** The same sums as the rate and the own account show: what stands in the books, less the parts so far of months that are not closed. @return array<string, int> party id => paisa, also those at zero */
    public static function accounts(Business $business): array
    {
        return class_exists(\App\Modules\MessMoney\Support\MessCash::class) ? \App\Modules\MessMoney\Support\MessCash::allNow($business) + array_map(fn () => 0, \App\Modules\MessMoney\Support\MessBooks::balances($business)) : [];
    }

    /** What every party gets (above 0) or owes (below 0), in paisa; [] while the money of the mess is not there or the reader may not see it. @return array<string, int> */
    public static function balances(Business $business): array
    {
        return class_exists(\App\Modules\MessMoney\Support\MessCash::class) && \App\Support\Access\Access::allows('home.mess.account.view') ? self::accounts($business) : [];
    }

    /** Is this the last time the person was here (nobody opens an older one)? */
    public static function isLast(Business $business, MessMember $member): bool
    {
        return ! self::query($business)->where('party_id', $member->party_id)->whereKeyNot($member->getKey())->where('joined_on', '>', $member->joined_on->toDateString())->exists();
    }

    public static function query(Business $business): Builder
    {
        return MessMember::query()->withoutGlobalScope('business')->where('mess_members.business_id', $business->getKey())->with('party');
    }

    /** Here now, by name. @return Collection<int, MessMember> */
    public static function now(Business $business): Collection
    {
        return self::query($business)->whereNull('left_on')->with('membership.role')->get()->sortBy(fn (MessMember $m) => mb_strtolower($m->name()))->values()->toBase();
    }

    /** The last time of everybody who is not here any more. @return Collection<int, MessMember> */
    public static function gone(Business $business): Collection
    {
        return self::query($business)->whereNotNull('left_on')->orderByDesc('left_on')->get()->unique('party_id')
            ->whereNotIn('party_id', self::query($business)->whereNull('left_on')->pluck('party_id')->all())->values()->toBase();
    }

    /** Does this party live in the mess now (PartyRoles::openUses, PartyController::archive)? */
    public static function lives(string $partyId): bool
    {
        return Schema::hasTable('mess_members') && DB::table('mess_members')->where('party_id', $partyId)->whereNull('left_on')->exists();
    }

    /** M01.05: the owner's account is deleted and the mess closed with it: who lived there, on which seat, and the papers of handovers go; the books stay without names as those of every closed business. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('mess_stays')->whereIn('business_id', clone $closed)->delete();
        DB::table('mess_managers')->whereIn('business_id', clone $closed)->update(['data_enc' => null]);
        DB::table('mess_members')->whereIn('business_id', clone $closed)->update(['usual' => '{}', 'sms_ok' => false, 'sms_ok_on' => null, 'sms_ok_by' => null]);
        // In the mess of somebody else the row stays with that mess; the login is gone, so nothing leads to the person's account any more.
        DB::table('mess_members')->whereIn('membership_id', DB::table('memberships')->where('user_id', $userId)->select('id'))->update(['sms_ok' => false, 'sms_ok_on' => null, 'sms_ok_by' => null, 'membership_id' => null]);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @throws MessException unknown_member, mobile_other, same_name */
    private static function whom(Business $business, array $data): Party
    {
        if (filled($data['party_id'] ?? null)) {
            return (Str::isUuid($data['party_id']) ? self::parties($business)->find($data['party_id']) : null) ?? throw new MessException('unknown_member', 'name');
        }

        $name = trim((string) ($data['name'] ?? ''));
        $mobile = blank($data['mobile'] ?? null) ? null : (string) $data['mobile'];
        $flat = People::flat($name);

        if ($mobile !== null && ($known = self::parties($business)->where('mobile', $mobile)->first()) !== null) {
            if ($flat !== People::flat((string) $known->name) && ! ($data['same'] ?? false)) {
                throw new MessException('mess_people.errors.mobile_other', 'mobile', ['name' => $known->name]);
            }

            return $known;
        }
        // Nobody but the one who writes can tell two people of one name apart.
        if (! ($data['again'] ?? false) && self::query($business)->whereNull('left_on')->get()->contains(fn (MessMember $m) => People::flat($m->name()) === $flat && ($mobile === null || $m->party?->mobile === null))) {
            throw new MessException('mess_people.errors.same_name', 'name', ['name' => $name]);
        }

        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $business->getKey()])->save();

        return $party;
    }

    /** @param array<string, mixed> $data */
    private static function fields(MessMember $member, array $data, User $by): void
    {
        array_key_exists('eats', $data) && $member->eats = (bool) $data['eats'];

        if (is_array($data['usual'] ?? null)) {
            $member->usual = array_map(fn ($n) => max(0, min((int) $n, (int) MessSettings::get('meals_max'))), array_replace(array_fill_keys(Mess::MEALS, 0), array_intersect_key($data['usual'], array_flip(Mess::MEALS))));
        }
        if (array_key_exists('sms_ok', $data) && (bool) $data['sms_ok'] !== (bool) $member->sms_ok) {
            $member->forceFill(['sms_ok' => (bool) $data['sms_ok'], 'sms_ok_on' => Mess::today(), 'sms_ok_by' => $by->getKey()]);
        }
    }

    /** @throws MessException day_later, after_left, meals_before, closed */
    private static function newFirstDay(Business $business, MessMember $member, string $old, string $new): void
    {
        if ($new > Mess::today()) {
            throw new MessException('day_later', 'joined_on');
        }
        if ($member->left_on !== null && $new > $member->left_on->toDateString()) {
            throw new MessException('mess_people.errors.after_last', 'joined_on', ['date' => Display::date($member->left_on)]);
        }

        $before = self::query($business)->where('party_id', $member->party_id)->whereKeyNot($member->getKey())->where('joined_on', '<', $old)->max('left_on');

        if ($before !== null && substr((string) $before, 0, 10) >= $new) {
            throw new MessException('mess_people.errors.after_left', 'joined_on', ['name' => $member->name(), 'date' => Display::date(CarbonImmutable::parse($before))]);
        }

        Open::from($business, min($old, $new), Stays::before(max($old, $new)), 'joined_on');

        if ($new > $old && ($meal = self::lastMeal($member, first: true)) !== null && $meal < $new) {
            throw new MessException('mess_people.errors.meals_before', 'joined_on', ['date' => Display::date(CarbonImmutable::parse($meal))]);
        }

        Stays::comeOn($business, $member, $old, $new);
    }

    /** What stood before HisabDali; the money of the mess writes it. @throws MessException */
    private static function opening(MessMember $member, int $paisa, User $by): void
    {
        $class = \App\Modules\MessMoney\Support\Opening::class;
        class_exists($class) && $class::set($member, $paisa, (string) $by->getKey());
    }

    /** People of M10 in use. */
    private static function parties(Business $business): Builder
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);
    }

    private static function log(Business $business, string $what, MessMember $member): void
    {
        Audit::record('home.mess.member.'.$what, $member, summary: __('mess_people.audit.'.$what, [], 'bn'), business: $business);
    }
}
