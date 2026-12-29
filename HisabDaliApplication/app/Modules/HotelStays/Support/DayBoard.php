<?php

namespace App\Modules\HotelStays\Support;

use App\Models\Business;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Support\Rooms;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Models\HotelStayNight;
use Illuminate\Support\Collection;

/** M69.02 One day of a hotel: how many come and leave, and which rooms to clean first. Numbers and rooms only, no names. Added by hand (batch 41). */
final class DayBoard
{
    /** Bookings, not rooms. @return array{come: int, leave: int, late: int, over: int, in: int} late: should have come before; over: should have left before */
    public static function counts(Business $business, string $day): array
    {
        $of = fn (string $state) => Stays::query($business)->where('state', $state);

        return ['come' => $of(HotelStay::BOOKED)->where('arrive_on', $day)->count(), 'leave' => $of(HotelStay::IN)->where('leave_on', $day)->count(),
            'late' => $of(HotelStay::BOOKED)->where('arrive_on', '<', $day)->count(), 'over' => $of(HotelStay::IN)->where('leave_on', '<', $day)->count(), 'in' => $of(HotelStay::IN)->count()];
    }

    /**
     * Every room in the order of cleaning: not clean and somebody comes today, not clean, somebody leaves today, clean and somebody comes, the rest.
     *
     * @return Collection<int, array{room: HotelRoom, comes: bool, leaves: bool, in: bool}>
     */
    public static function cleaning(Business $business, string $day): Collection
    {
        $comes = HotelStayNight::query()->withoutGlobalScope('business')->kept()->where('business_id', $business->getKey())->where('night', $day)
            ->whereIn('stay_id', Stays::query($business)->where('state', HotelStay::BOOKED)->where('arrive_on', '<=', $day)->select('id'))->pluck('room_id')->map(fn ($id) => (string) $id)->flip();
        $in = Availability::inHouse($business);

        return Rooms::all($business)->load('cleaner:id,name')->map(function (HotelRoom $room) use ($comes, $in, $day) {
            $stay = $in[(string) $room->getKey()] ?? null;

            return ['room' => $room, 'comes' => $comes->has((string) $room->getKey()), 'leaves' => $stay !== null && $stay->leave_on->toDateString() <= $day, 'in' => $stay !== null];
        })->sortBy(fn (array $row, int $i) => [match (true) {
            ! $row['room']->isTidy() => $row['comes'] ? 0 : 1, $row['leaves'] => 2, $row['comes'] => 3, default => 4
        }, $i])->values();
    }
}
