<?php

namespace App\Modules\Meetings\Support;

use App\Models\Business;
use App\Modules\Committees\Support\Seats;
use App\Modules\CommunityPeople\Support\CommunityAccess;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeopleList;
use App\Modules\Flats\Support\Flats;
use App\Modules\Meetings\Models\Meeting;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M49.06 Whom a meeting calls, as it is today: the people of its committee,
 * all members, in a building the owners of the flats, or nobody by name.
 * After the meeting the list of that day stands in meeting_people. Added by
 * hand (batch 31).
 */
final class Invited
{
    /** @return Collection<int, object{party: Party, post: ?string}> in the order of the list; one more than list_max at most */
    public static function rows(Meeting $meeting): Collection
    {
        if ($meeting->invites === Meeting::COMMITTEE) {
            return $meeting->committee === null ? collect() : Seats::now($meeting->committee)->filter(fn ($s) => $s->party !== null)->unique('party_id')->map(fn ($s) => (object) ['party' => $s->party, 'post' => (string) $s->post])->values();
        }

        return $meeting->invites === Meeting::NOBODY ? collect()
            : self::members(Business::query()->findOrFail($meeting->business_id))->limit((int) MeetingSettings::get('list_max') + 1)->get()->map(fn (Party $p) => (object) ['party' => $p, 'post' => null]);
    }

    public static function total(Meeting $meeting): int
    {
        return $meeting->invites === Meeting::MEMBERS ? self::members(Business::query()->findOrFail($meeting->business_id))->reorder()->toBase()->getCountForPagination() : self::rows($meeting)->count();
    }

    /** Owners of flats, not members, are called here. */
    public static function owners(Business $business): bool
    {
        return CommunityAccess::start($business) === CommunityAccess::MODULES['M50'];
    }

    private static function members(Business $business): Builder
    {
        $query = PeopleList::query($business, People::MEMBER);

        // A tenant stands on the list of people too, but the meeting is one of the owners.
        return self::owners($business) ? $query->whereIn('parties.id', Flats::people($business)->where('kind', 'owner')->map(fn ($r) => (string) $r->party->getKey())->unique()->values()->all()) : $query;
    }
}
