<?php

namespace App\Modules\HotelStays\Support;

use App\Models\Business;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Models\HotelRoomShut;
use App\Modules\HotelRooms\Models\HotelRoomType;
use App\Modules\HotelRooms\Support\Rates;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Models\HotelStayNight;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M69.02 Which rooms are free. Read from the nights that are kept and the
 * days a room is shut; nothing is stored. The day of leaving has no night:
 * who leaves and who comes on the same day do not meet. Added by hand
 * (batch 41).
 */
final class Availability
{
    public const FREE = 'free';

    public const BOOKED = 'booked';

    public const IN = 'in';

    /** Slept, and the guest has left. */
    public const OUT = 'out';

    public const SHUT = 'shut';

    /** Rooms that are free in every night from coming to leaving. @return Collection<int, HotelRoom> by number, with type and its prices */
    public static function rooms(Business $business, string $arrive, string $leave, ?string $butStay = null): Collection
    {
        if ($leave <= $arrive) {
            return collect();
        }

        $last = CarbonImmutable::parse($leave)->subDay()->toDateString();
        $given = self::kept($business, $arrive, $last)->when($butStay !== null, fn ($q) => $q->where('stay_id', '!=', $butStay))->distinct()->pluck('room_id')->map(fn ($id) => (string) $id)->flip();
        $shut = Rooms::shuts($business, $arrive, $last);

        return Rooms::query($business)->active()->with('type.rates')->get()->reject(fn (HotelRoom $r) => $given->has((string) $r->getKey()) || $shut->has((string) $r->getKey()))->pipe(fn ($rooms) => Rooms::sorted($rooms));
    }

    /**
     * Free rooms by kind with the price of the whole stay for one room: "is there a room from the 24th for two nights, for three?"
     *
     * @return Collection<int, array{type: HotelRoomType, rooms: Collection<int, HotelRoom>, nights: array<string, ?int>, total: ?int, fits: ?bool, still: list<string>}> total: null while a night has no price; fits: whether one room holds so many, null when it is not written; still: ids of rooms, the last ones, where a guest is who has not left yet (only for who comes today)
     */
    public static function byType(Business $business, string $arrive, string $leave, int $people = 0, ?string $butStay = null): Collection
    {
        // Free by the book, but nobody can go in before that check-out: offered last, and said.
        $still = $arrive <= HotelStay::today() ? self::inHouse($business, $butStay) : [];

        return self::rooms($business, $arrive, $leave, $butStay)->groupBy(fn (HotelRoom $r) => (string) $r->type_id)->map(function (Collection $rooms) use ($arrive, $leave, $people, $still) {
            $type = $rooms->first()->type;
            [$last, $now] = $rooms->partition(fn (HotelRoom $r) => isset($still[(string) $r->getKey()]));
            $nights = Rates::nights($type, $arrive, $leave);

            return ['type' => $type, 'rooms' => $now->concat($last)->values(), 'still' => $last->map(fn (HotelRoom $r) => (string) $r->getKey())->values()->all(), 'nights' => $nights, 'total' => in_array(null, $nights, true) ? null : array_sum($nights), 'fits' => $type->guests_fit === null ? null : $people <= $type->guests_fit];
        })->sortBy(fn (array $row) => [$row['fits'] === false ? 1 : 0, $row['type']->sort, $row['type']->name])->values();
    }

    /**
     * What stands in each room each day.
     *
     * @return array{days: list<string>, rooms: Collection<int, HotelRoom>, cells: array<string, array<string, array{state: string, stay: ?HotelStay, shut: ?HotelRoomShut}>>} cells: room id => day => cell
     */
    public static function calendar(Business $business, string $from, int $days): array
    {
        $first = CarbonImmutable::parse($from);
        $list = array_map(fn (int $i) => $first->addDays($i)->toDateString(), range(0, max(1, $days) - 1));
        $last = $list[count($list) - 1];
        $rooms = Rooms::all($business);
        $nights = self::kept($business, $from, $last)->with(['stay.operation', 'stay.party'])->get()->keyBy(fn (HotelStayNight $n) => $n->room_id.'|'.$n->night->toDateString());
        $shuts = Rooms::shuts($business, $from, $last);
        $cells = [];
        // Who should have left and did not press check-out: he is in his room today all the same.
        $over = in_array($today = HotelStay::today(), $list, true) ? array_filter(self::inHouse($business), fn (HotelStay $s) => $s->isOverstaying()) : [];

        foreach ($rooms as $room) {
            $id = (string) $room->getKey();

            foreach ($list as $day) {
                $stay = $nights->get($id.'|'.$day)?->stay ?? ($day === $today ? $over[$id] ?? null : null);
                $shut = $stay === null ? $shuts->get($id)?->first(fn (HotelRoomShut $s) => $s->covers($day)) : null;
                $cells[$id][$day] = ['state' => match (true) {
                    $stay !== null => match ($stay->state) {
                        HotelStay::IN => self::IN, HotelStay::OUT => self::OUT, default => self::BOOKED
                    },
                    $shut !== null => self::SHUT,
                    default => self::FREE,
                }, 'stay' => $stay, 'shut' => $shut];
            }
        }

        return ['days' => $list, 'rooms' => $rooms, 'cells' => $cells];
    }

    /** How full one night is. @return array{rooms: int, sold: int, shut: int, free: int} */
    public static function day(Business $business, string $day): array
    {
        $ids = Rooms::query($business)->active()->pluck('id')->map(fn ($id) => (string) $id);
        $sold = self::kept($business, $day, $day)->pluck('room_id')->map(fn ($id) => (string) $id)->intersect($ids);
        $shut = Rooms::shuts($business, $day, $day)->keys()->intersect($ids)->diff($sold);

        return ['rooms' => $ids->count(), 'sold' => $sold->count(), 'shut' => $shut->count(), 'free' => $ids->count() - $sold->count() - $shut->count()];
    }

    /** Who is in the house now, by room: also a guest who should have left. @return array<string, HotelStay> room id => stay */
    public static function inHouse(Business $business, ?string $butStay = null): array
    {
        $out = [];

        foreach (Stays::query($business)->where('state', HotelStay::IN)->when($butStay !== null, fn ($q) => $q->whereKeyNot($butStay))->with(['nights.room.type', 'operation', 'party'])->orderBy('checked_in_at')->get() as $stay) {
            foreach (Stays::roomsNow($stay) as $room) {
                $out[(string) $room->getKey()] = $stay;
            }
        }

        return $out;
    }

    /** Nights that are kept or were slept, both days counted. */
    private static function kept(Business $business, string $from, string $to): \Illuminate\Database\Eloquent\Builder
    {
        return HotelStayNight::query()->withoutGlobalScope('business')->kept()->where('hotel_stay_nights.business_id', $business->getKey())->whereBetween('night', [$from, $to]);
    }
}
