<?php

namespace App\Modules\CoopMembers\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\CoopMembers\Models\CoopMember;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M49.01 The members of an association: people of M10 with the role member.
 * Role, number, first and last day and the note are written by
 * CommunityPeople\Support\People; the row of coop_members beside them only
 * here. What somebody else wrote into M10 (role member there) has no row yet
 * and is a member all the same: row() gives an empty one.
 *
 * Who is a member, the nominee and the rest are private: the change log holds
 * the name and which fields changed, never what is in them. Added by hand
 * (batch 30).
 */
final class Members
{
    /** Columns of coop_members a form may give. */
    public const FIELDS = ['guardian', 'occupation', 'nominee_name', 'nominee_relation', 'nominee_share', 'introducer_id', 'group_id', 'sms_ok'];

    /**
     * A new member, or one of M10, or one of before. A form sent twice
     * (form_key) does it once.
     *
     * @param  array<string, mixed>  $data  as People::add() (party_id or name, mobile, village, address; number, since, note, same, again, form_key) and FIELDS
     *
     * @throws CommunityException|CoopException
     */
    public static function add(Business $business, array $data, string $userId): Party
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::lock($business);
            $party = People::add($business, People::MEMBER, array_diff_key($data, array_flip(self::FIELDS)), $userId);
            $row = self::row($party);
            self::fields($business, $row, $data, $userId);
            $row->save();

            return $party;
        });
    }

    /** @param array<string, mixed> $data @throws CommunityException|CoopException */
    public static function update(Business $business, Party $party, array $data, string $userId): Party
    {
        return DB::transaction(function () use ($business, $party, $data, $userId) {
            self::lock($business);
            $party = People::update($business, People::MEMBER, $party, array_diff_key($data, array_flip(self::FIELDS)), $userId);
            $row = self::row($party);
            self::fields($business, $row, $data, $userId);
            $fields = array_values(array_intersect(array_keys($row->getDirty()), self::FIELDS));
            $row->save();
            $fields !== [] && Audit::record('community.association.member.updated', $party, summary: __('coop_members.audit.updated', ['name' => $party->name], 'bn'), meta: ['fields' => $fields], business: $business);

            return $party;
        });
    }

    /** No member any more, once nothing is open between the two sides (Leaving::open). @throws CommunityException|CoopException open */
    public static function end(Business $business, Party $party, string $day, ?string $reason): Party
    {
        return DB::transaction(function () use ($business, $party, $day, $reason) {
            self::lock($business);
            $open = Leaving::open($party);

            if ($open !== []) {
                throw new CoopException('open', ['name' => (string) $party->name, 'what' => implode(', ', array_map(fn (string $k) => (string) __('coop_members.open.'.$k), array_keys($open)))], 'end');
            }

            return People::end($business, People::MEMBER, $party, $day, $reason);
        });
    }

    /** Everybody who is a member now, by number: parties with member_number, member_group_id and sms_ok. @return Collection<int, Party> */
    public static function active(Business $business): Collection
    {
        return self::query($business)->get();
    }

    /** The same as a query: members of now, or those of before. */
    public static function query(Business $business, bool $former = false): Builder
    {
        return PeopleList::query($business, People::MEMBER, $former)->leftJoin('coop_members', 'coop_members.party_id', '=', 'parties.id')
            ->addSelect(['community_people.number as member_number', 'coop_members.group_id as member_group_id', 'coop_members.sms_ok as sms_ok'])
            ->withCasts(['member_number' => 'integer', 'sms_ok' => 'boolean']);
    }

    /** id => "১২. নাম" for a picker; $keep stays in it although no member now. @return array<string, string> */
    public static function options(Business $business, ?string $keep = null): array
    {
        $all = self::active($business);

        if ($keep !== null && Str::isUuid($keep) && ! $all->contains(fn (Party $p) => (string) $p->getKey() === $keep)) {
            $all = $all->concat(self::query($business, true)->where('parties.id', $keep)->get());
        }

        return $all->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => self::label($p, $p->member_number)])->all();
    }

    public static function label(Party $party, ?int $number): string
    {
        return ($number === null ? '' : Display::number($number).'. ').$party->name;
    }

    public static function isActive(Party $party): bool
    {
        return People::isNow($party, People::row($party), People::MEMBER);
    }

    public static function number(Party $party): ?int
    {
        return People::row($party)->number;
    }

    /** One writer at a time for the members of a business; inside the caller's transaction, before any row is locked. */
    public static function lock(Business $business): void
    {
        People::lock($business);
    }

    /** Somebody who is or was a member of this business, or null. */
    public static function find(Business $business, ?string $partyId): ?Party
    {
        return $partyId !== null && Str::isUuid($partyId)
            ? Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereHas('allRoles', fn ($q) => $q->where('role_key', People::MEMBER))->find($partyId)
            : null;
    }

    /** What is written beside a member; a new one, not saved, when there is nothing yet. */
    public static function row(Party $party): CoopMember
    {
        return CoopMember::query()->withoutGlobalScope('business')->where('party_id', $party->getKey())->first()
            ?? (new CoopMember)->forceFill(['business_id' => $party->business_id, 'party_id' => $party->getKey()]);
    }

    /** M49.04: the passbook was printed up to an entry; the next print of what is new goes on after it. */
    public static function printed(Party $party, \DateTimeInterface $until): void
    {
        DB::transaction(function () use ($party, $until) {
            self::lock(Business::query()->findOrFail($party->business_id));
            $row = self::row($party);
            ($row->passbook_printed_at === null || $row->passbook_printed_at < $until) && $row->forceFill(['passbook_printed_at' => $until])->save();
        });
    }

    /** The owner's account is deleted and the association closed with it. The people of it go in People::forget(); call this before it. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('coop_members')->whereIn('business_id', clone $closed)->delete();
        DB::table('coop_share_moves')->whereIn('business_id', clone $closed)->update(['approved_words' => null]);
    }

    /** @param array<string, mixed> $data */
    private static function fields(Business $business, CoopMember $row, array $data, string $userId): void
    {
        $given = array_intersect_key($data, array_flip(self::FIELDS));

        if (filled($given['introducer_id'] ?? null) && (self::find($business, $given['introducer_id']) === null || $given['introducer_id'] === (string) $row->party_id)) {
            throw new CoopException('introducer', [], 'introducer_id');
        }

        if (filled($given['group_id'] ?? null) && Groups::find($business, $given['group_id']) === null) {
            throw new CoopException('group', [], 'group_id');
        }

        // The word of the member: who wrote it down and when is kept, also when it is taken back.
        if (array_key_exists('sms_ok', $given)) {
            (bool) $given['sms_ok'] !== $row->sms_ok && $row->forceFill(['sms_ok' => (bool) $given['sms_ok'], 'sms_ok_on' => CoopSettings::today(), 'sms_ok_by' => $userId]);
            unset($given['sms_ok']);
        }

        $row->forceFill(array_map(fn ($v) => blank($v) ? null : $v, $given));
    }
}
