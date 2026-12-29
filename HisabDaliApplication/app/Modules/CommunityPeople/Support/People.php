<?php

namespace App\Modules\CommunityPeople\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\Parties\Support\PartyRoleException;
use App\Modules\Parties\Support\PartyRoles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M48.01 The only writer of members and donors: people of M10 with the role
 * member or donor, and the row of community_people beside them. $kind is
 * MEMBER or DONOR everywhere.
 *
 * Somebody is on a list now while the role is open, no last day is written
 * and the party is not archived. A role that is the only one of a person
 * cannot be closed in M10, so the last day alone ends it then.
 *
 * That somebody belongs to a mosque or gives to it is private: the change log
 * holds the name and which fields changed, never what is in them. Added by
 * hand (batch 29); batch 31: a club (M51) uses the same lists.
 */
final class People
{
    public const MEMBER = 'member';

    public const DONOR = 'donor';

    public const KINDS = [self::MEMBER, self::DONOR];

    /**
     * Put somebody on a list: a person of M10 (party_id), or a name with or
     * without a mobile. A form sent twice (form_key) does it once.
     *
     * @param  array<string, mixed>  $data  party_id or name, mobile, village, address; number, since, note, show_name, member_kind, member_kind_words, donor_from, donor_country; same (the mobile is this person), again (another person of the same name), form_key
     *
     * @throws CommunityException party, mobile_other, same_name, there, number_used
     */
    public static function add(Business $business, string $kind, array $data, string $userId): Party
    {
        return DB::transaction(function () use ($business, $kind, $data, $userId) {
            self::lock($business);
            $key = $data['form_key'] ?? null;

            if ($key !== null && ($done = CommunityPerson::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $key)->first()) !== null) {
                return $done->party;
            }

            $party = self::whom($business, $kind, $data);
            $row = self::row($party);

            if ($row->nameless) {
                throw new CommunityException('party', [], 'party_id');
            }

            if ($row->exists && self::isNow($party, $row, $kind) && $row->{$kind.'_since'} !== null) {
                throw new CommunityException('there.'.$kind, ['name' => (string) $party->name], filled($data['party_id'] ?? null) ? 'party_id' : 'name');
            }

            PartyRoles::open($party, $kind);
            $row->forceFill([$kind.'_since' => $data['since'] ?? $row->{$kind.'_since'} ?? CommunitySettings::today(), $kind.'_until' => null, $kind.'_end_reason' => null]);
            // Who came back is not made a donor of the country by an empty box; that is changed on the page of the person, where Foreign::mayTurn() looks at what was given (batch 31).
            if ($row->exists && blank($data['donor_from'] ?? null)) {
                unset($data['donor_from'], $data['donor_country']);
            }

            // The last form counts: a member who becomes a donor has the key of an older one.
            $key !== null && $row->form_key = $key;
            self::fields($business, $row, $kind, $data, $userId);
            $row->save();
            self::log($kind, 'created', $party);

            return $party;
        });
    }

    /**
     * Change what is written of somebody on a list. The fields of M10 (name,
     * mobile, village, address) only when they are given: the caller has
     * checked core.party.party.update.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws CommunityException mobile_used, number_used, since
     */
    public static function update(Business $business, string $kind, Party $party, array $data, string $userId): Party
    {
        return DB::transaction(function () use ($business, $kind, $party, $data, $userId) {
            self::lock($business);
            $party = self::fresh($business, $party);
            $row = self::row($party);
            $given = array_intersect_key($data, array_flip(['name', 'mobile', 'village', 'address']));

            if (filled($given['mobile'] ?? null) && $party->status === Party::ACTIVE && ($other = self::parties($business)->where('mobile', $given['mobile'])->whereKeyNot($party->getKey())->first()) !== null) {
                throw new CommunityException('mobile_used', ['name' => (string) $other->name], 'mobile');
            }

            $party->fill($given);
            $touched = array_keys($party->getDirty());
            $party->isDirty() && $party->save();

            if (filled($data['since'] ?? null)) {
                $until = $row->{$kind.'_until'}?->toDateString();

                if ($until !== null && $data['since'] > $until) {
                    throw new CommunityException('since', [], 'since');
                }

                $row->{$kind.'_since'} = $data['since'];
            }

            self::fields($business, $row, $kind, $data, $userId);
            $touched = [...$touched, ...array_values(array_diff(array_keys($row->getDirty()), ['show_name_on', 'show_name_by', 'business_id', 'party_id']))];
            $row->save();
            $touched !== [] && self::log($kind, 'updated', $party, ['fields' => $touched]);

            return $party;
        });
    }

    /** No member or donor any more, from a day on. @throws CommunityException not_now, until_first */
    public static function end(Business $business, string $kind, Party $party, string $day, ?string $reason): Party
    {
        return DB::transaction(function () use ($business, $kind, $party, $day, $reason) {
            self::lock($business);
            $party = self::fresh($business, $party);
            $row = self::row($party);
            self::isNow($party, $row, $kind) || throw new CommunityException('not_now', ['name' => (string) $party->name]);

            if ($row->{$kind.'_since'} !== null && $day < $row->{$kind.'_since'}->toDateString()) {
                throw new CommunityException('until_first', ['date' => Display::date($row->{$kind.'_since'})], 'day');
            }

            $row->forceFill([$kind.'_until' => $day, $kind.'_end_reason' => $reason])->save();

            try {
                PartyRoles::close($party, $kind);
            } catch (PartyRoleException) {
                // The only role of the person: it stays in M10, the last day says the rest.
            }

            self::log($kind, 'ended', $party);

            return $party;
        });
    }

    /** On the list again, with the number from before. @throws CommunityException there */
    public static function resume(Business $business, string $kind, Party $party): Party
    {
        return DB::transaction(function () use ($business, $kind, $party) {
            self::lock($business);
            $party = self::fresh($business, $party);
            $row = self::row($party);

            if (self::isNow($party, $row, $kind)) {
                throw new CommunityException('there.'.$kind, ['name' => (string) $party->name]);
            }

            if ($party->status !== Party::ACTIVE) {
                throw new CommunityException('archived', ['name' => (string) $party->name]);
            }

            PartyRoles::open($party, $kind);
            $row->forceFill([$kind.'_since' => $row->{$kind.'_since'} ?? CommunitySettings::today(), $kind.'_until' => null, $kind.'_end_reason' => null]);
            $kind === self::MEMBER && $row->number ??= self::nextNumber($business);
            $row->save();
            self::log($kind, 'resumed', $party);

            return $party;
        });
    }

    /** Numbers for members who got the role in M10 and have none yet, by name. @return int how many got one */
    public static function giveNumbers(Business $business): int
    {
        return DB::transaction(function () use ($business) {
            self::lock($business);
            $next = self::nextNumber($business);
            $n = 0;

            foreach (PeopleList::query($business, self::MEMBER)->whereNull('community_people.number')->get() as $party) {
                self::row($party)->forceFill(['number' => $next + $n])->save();
                $n++;
            }

            $n > 0 && Audit::record(self::auditStart((string) $business->getKey()).'.member.numbered', $business, summary: __('community_people.audit.numbered', ['n' => Display::number($n)], 'bn'), business: $business);

            return $n;
        });
    }

    /**
     * The one party that stands for givers without a name ("বেনামী দাতা"),
     * for donations (M48.02). Made at the first need, never on a list.
     */
    public static function anonymous(Business $business): Party
    {
        return DB::transaction(function () use ($business) {
            self::lock($business);
            $row = CommunityPerson::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('nameless', true)->first();

            if ($row !== null) {
                $party = $row->party;
                $party->status === Party::ACTIVE || $party->forceFill(['status' => Party::ACTIVE, 'archived_at' => null])->save();
                PartyRoles::open($party, self::DONOR);

                return $party;
            }

            $party = self::make($business, ['name' => __('community_people.nameless_donor', [], 'bn')], self::DONOR);
            self::row($party)->forceFill(['nameless' => true])->save();

            return $party;
        });
    }

    /** Is the party on this list today? $row null = nothing is written beside the party. */
    public static function isNow(Party $party, ?CommunityPerson $row, string $kind): bool
    {
        return $party->status === Party::ACTIVE && $row?->{$kind.'_until'} === null
            && PartyRole::query()->where('party_id', $party->getKey())->where('role_key', $kind)->whereNull('archived_at')->exists();
    }

    /** What is written beside a party; a new one, not saved, when there is nothing yet. */
    public static function row(Party $party): CommunityPerson
    {
        return CommunityPerson::query()->withoutGlobalScope('business')->where('party_id', $party->getKey())->first()
            ?? (new CommunityPerson)->forceFill(['business_id' => $party->business_id, 'party_id' => $party->getKey()]);
    }

    /** The number a new member would get. */
    public static function nextNumber(Business $business): int
    {
        return 1 + (int) CommunityPerson::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->max('number');
    }

    /** One writer at a time for the people of a business; inside the caller's transaction, before any row is locked. */
    public static function lock(Business $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['community.people:'.$business->getKey()]);
    }

    /** Where the lines of the change log begin: the first of M48 to M51 that is on, or a school with its donors (batch 43). Batch 31. */
    public static function auditStart(string $businessId): string
    {
        $on = array_flip(Business::query()->find($businessId)?->enabledModules() ?? []);

        return array_values(array_intersect_key(CommunityAccess::MODULES + CommunityAccess::NAMED, $on))[0] ?? 'community.mosque';
    }

    /** Letters only, for "is that the same name". */
    public static function flat(string $name): string
    {
        return mb_strtolower((string) preg_replace('/[\s.:ঃ\-\']+/u', '', $name));
    }

    /** "মো: করিম" as most people type it is "মোঃ করিম": a colon after a letter is not taken by the rule for names. */
    public static function cleanName(mixed $name): mixed
    {
        return is_string($name) ? preg_replace('/(?<=\p{Bengali}):/u', 'ঃ', $name) : $name;
    }

    /** The owner's account is deleted and the mosque closed with it: who belonged to it or gave to it goes, with every note. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        $parties = DB::table('parties')->whereIn('business_id', clone $closed)->select('id');
        DB::table('committee_people')->whereIn('business_id', clone $closed)->delete();
        DB::table('committees')->whereIn('business_id', clone $closed)->update(['approved_by' => null, 'notes' => null, 'end_words' => null]);
        DB::table('party_roles')->whereIn('party_id', $parties)->whereIn('role_key', self::KINDS)->delete();
        DB::table('community_people')->whereIn('business_id', clone $closed)->delete();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data */
    private static function whom(Business $business, string $kind, array $data): Party
    {
        if (filled($data['party_id'] ?? null)) {
            return (Str::isUuid($data['party_id']) ? self::parties($business)->find($data['party_id']) : null) ?? throw new CommunityException('party', [], 'party_id');
        }

        $name = trim((string) ($data['name'] ?? ''));
        $mobile = blank($data['mobile'] ?? null) ? null : (string) $data['mobile'];
        $name === '' && throw new CommunityException('name', [], 'name');

        if ($mobile !== null && ($known = self::parties($business)->where('mobile', $mobile)->first()) !== null) {
            if (self::flat($name) !== self::flat((string) $known->name) && ! ($data['same'] ?? false)) {
                throw new CommunityException('mobile_other', ['name' => (string) $known->name], 'mobile');
            }

            return $known;
        }

        // Without a mobile on one side nobody can tell two people of one name apart but the person who writes.
        if (! ($data['again'] ?? false)) {
            $twin = PeopleList::query($business, $kind)->when($mobile !== null, fn (Builder $q) => $q->whereNull('parties.mobile'))->pluck('parties.name')->first(fn ($n) => self::flat((string) $n) === self::flat($name));
            $twin === null || throw new CommunityException('same_name', ['name' => (string) $twin], 'name');
        }

        return self::make($business, ['name' => $name, 'mobile' => $mobile, 'village' => $data['village'] ?? null, 'address' => $data['address'] ?? null], $kind);
    }

    /** @param array<string, mixed> $facts */
    private static function make(Business $business, array $facts, string $kind): Party
    {
        $party = new Party($facts);
        $party->forceFill(['business_id' => $business->getKey()])->save();
        $party->roles()->create(['role_key' => $kind]);

        return $party;
    }

    /** @param array<string, mixed> $data */
    private static function fields(Business $business, CommunityPerson $row, string $kind, array $data, string $userId): void
    {
        if (array_key_exists('note', $data)) {
            $row->{$kind.'_note'} = $data['note'];
        }

        if ($kind === self::MEMBER) {
            $number = $data['number'] ?? null;

            if ($number !== null && (int) $number !== $row->number) {
                $taken = CommunityPerson::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('number', $number)->where('party_id', '!=', $row->party_id)->exists();
                $taken && throw new CommunityException('number_used', ['n' => Display::number($number)], 'number');
                $row->number = (int) $number;
            }

            $row->number ??= self::nextNumber($business);
        }

        // Batch 31 (M51): the kind of a member of a club, and that a donor gives from abroad.
        foreach ($kind === self::MEMBER ? ['member_kind', 'member_kind_words'] : ['donor_from', 'donor_country'] as $key) {
            array_key_exists($key, $data) && $row->$key = filled($data[$key]) ? $data[$key] : null;
        }

        // Consent is a word of the giver: who wrote it down and when is kept, also when it is taken back.
        if ($kind === self::DONOR && array_key_exists('show_name', $data) && (bool) $data['show_name'] !== $row->show_name) {
            $row->forceFill(['show_name' => (bool) $data['show_name'], 'show_name_on' => CommunitySettings::today(), 'show_name_by' => $userId]);
        }
    }

    private static function fresh(Business $business, Party $party): Party
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($party->getKey())->lockForUpdate()->firstOrFail();
    }

    /** People of M10 in use. */
    private static function parties(Business $business): Builder
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $kind, string $what, Party $party, array $meta = []): void
    {
        Audit::record(self::auditStart((string) $party->business_id).'.'.$kind.'.'.$what, $party, summary: __('community_people.audit.'.$kind.'.'.$what, ['name' => $party->name], 'bn'), meta: $meta, business: (string) $party->business_id);
    }
}
