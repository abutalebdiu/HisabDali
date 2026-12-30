<?php

namespace App\Modules\MessPeople\Support;

use App\Models\Business;
use App\Modules\Mess\Models\MessRoom;
use App\Modules\Mess\Models\MessSeat;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\Mess\Support\MessSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M54.01 The only writer of mess_rooms and mess_seats. A room comes with its
 * seats in one go. A room or seat somebody lives in stays; one that somebody
 * lived in is put away, and only one never used is deleted. Added by hand
 * (batch 33).
 */
final class Rooms
{
    /** Names of the seats of a new room: সিট ক, সিট খ ... */
    private const LETTERS = ['ক', 'খ', 'গ', 'ঘ', 'ঙ', 'চ', 'ছ', 'জ', 'ঝ', 'ঞ', 'ট', 'ঠ', 'ড', 'ঢ', 'ণ', 'ত'];

    /** Rooms by name with their seats and who lives there now; the ones put away with $away only. @return Collection<int, MessRoom> */
    public static function all(Business $business, bool $away = false): Collection
    {
        return self::query($business)->when($away, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNotNull('archived_at')->orWhereHas('seats', fn (Builder $s) => $s->whereNotNull('archived_at'))), fn (Builder $q) => $q->whereNull('archived_at'))
            ->with(['seats.rents', 'seats' => fn ($q) => $q->orderBy('label'), 'seats.stays' => fn ($q) => $q->whereNull('until_on'), 'seats.stays.member.party'])->get()->sortBy('name', SORT_NATURAL)->values();
    }

    public static function query(Business $business): Builder
    {
        return MessRoom::query()->withoutGlobalScope('business')->where('mess_rooms.business_id', $business->getKey());
    }

    /** @param array{name: string, floor?: ?string} $data @throws MessException room_name, rooms_max, seats_max */
    public static function add(Business $business, array $data, int $seats, ?int $rentPaisa, string $userId): MessRoom
    {
        return DB::transaction(function () use ($business, $data, $seats, $rentPaisa, $userId) {
            Mess::lock($business);

            if (self::query($business)->whereNull('archived_at')->count() >= (int) MessSettings::get('rooms_max')) {
                throw new MessException('mess_people.errors.rooms_max', 'name', ['n' => Display::number(MessSettings::get('rooms_max'))]);
            }

            self::nameFree($business, $data['name']);
            $room = new MessRoom;
            $room->forceFill(['business_id' => $business->getKey(), 'name' => $data['name'], 'floor' => $data['floor'] ?? null, 'created_by' => $userId])->save();
            self::seats($room, $seats, $rentPaisa);
            Audit::record('home.mess.room.added', $room, summary: __('mess_people.audit.room_added', ['name' => $room->name], 'bn'), business: $business);

            return $room;
        });
    }

    /** @param array{name: string, floor?: ?string} $data */
    public static function change(Business $business, MessRoom $room, array $data): void
    {
        DB::transaction(function () use ($business, $room, $data) {
            Mess::lock($business);
            self::nameFree($business, $data['name'], $room);
            $room->forceFill(['name' => $data['name'], 'floor' => $data['floor'] ?? null])->save();
            $room->wasChanged() && Audit::record('home.mess.room.changed', $room, summary: __('mess_people.audit.room_changed', ['name' => $room->name], 'bn'), business: $business);
        });
    }

    public static function addSeats(Business $business, MessRoom $room, int $seats, ?int $rentPaisa): void
    {
        DB::transaction(function () use ($business, $room, $seats, $rentPaisa) {
            Mess::lock($business);

            if ($room->refresh()->archived_at !== null) {
                throw new MessException('mess_people.errors.room_away', 'seats');
            }

            self::seats($room, $seats, $rentPaisa);
            Audit::record('home.mess.room.changed', $room, summary: __('mess_people.audit.room_changed', ['name' => $room->name], 'bn'), business: $business);
        });
    }

    /** The rent is the measure by which the rent of the mess is shared (M54.05), from the month $from on (SeatRents). @throws MessException seat_name, rent_month */
    public static function changeSeat(Business $business, MessSeat $seat, string $label, ?int $rentPaisa, ?string $from = null): void
    {
        DB::transaction(function () use ($business, $seat, $label, $rentPaisa, $from) {
            Mess::lock($business);
            $seat->refresh();

            if (MessSeat::query()->withoutGlobalScope('business')->where('room_id', $seat->room_id)->whereKeyNot($seat->getKey())->whereNull('archived_at')->where('label', $label)->exists()) {
                throw new MessException('mess_people.errors.seat_name', 'label', ['name' => $label]);
            }

            $rent = SeatRents::set($business, $seat, $rentPaisa, $from);
            $seat->forceFill(['label' => $label])->save();
            ($rent || $seat->wasChanged()) && Audit::record('home.mess.seat.changed', $seat, summary: __('mess_people.audit.seat_changed', [], 'bn'), business: $business);
        });
    }

    /** @throws MessException room_used */
    public static function putAway(Business $business, MessRoom $room): void
    {
        DB::transaction(function () use ($business, $room) {
            Mess::lock($business);
            self::empty($business, $room->seats()->pluck('id')->all(), 'room_used');
            $room->forceFill(['archived_at' => $room->archived_at ?? now()])->save();
            // A room put away has no free seat to offer; the ones that were away before keep their own day.
            $room->seats()->whereNull('archived_at')->update(['archived_at' => $room->archived_at, 'updated_at' => now()]);
            Audit::record('home.mess.room.away', $room, summary: __('mess_people.audit.room_away', ['name' => $room->name], 'bn'), business: $business);
        });
    }

    /** The room and the seats that went away with it. */
    public static function bringBack(Business $business, MessRoom $room): void
    {
        DB::transaction(function () use ($business, $room) {
            Mess::lock($business);

            if (($room->refresh()->archived_at) === null) {
                return;
            }

            self::nameFree($business, $room->name, $room);
            $room->seats()->where('archived_at', $room->getRawOriginal('archived_at'))->update(['archived_at' => null, 'updated_at' => now()]);
            $room->forceFill(['archived_at' => null])->save();
            Audit::record('home.mess.room.back', $room, summary: __('mess_people.audit.room_back', ['name' => $room->name], 'bn'), business: $business);
        });
    }

    /** @throws MessException seat_used, room_away, seats_max, seat_name */
    public static function seatAway(Business $business, MessSeat $seat, bool $away): void
    {
        DB::transaction(function () use ($business, $seat, $away) {
            Mess::lock($business);

            if ($away) {
                self::empty($business, [(string) $seat->getKey()], 'seat_used');
            } elseif ($seat->room->archived_at !== null) {
                throw new MessException('mess_people.errors.room_away');
            } else {
                self::room($seat->room, 1);

                if ($seat->room->seats()->whereNull('archived_at')->whereKeyNot($seat->getKey())->where('label', $seat->label)->exists()) {
                    throw new MessException('mess_people.errors.seat_name', 'label', ['name' => $seat->label]);
                }
            }

            $seat->forceFill(['archived_at' => $away ? ($seat->archived_at ?? now()) : null])->save();
            Audit::record('home.mess.seat.'.($away ? 'away' : 'back'), $seat, summary: __('mess_people.audit.'.($away ? 'seat_away' : 'seat_back'), [], 'bn'), business: $business);
        });
    }

    /** Only a room nobody ever lived in. @throws MessException room_had */
    public static function delete(Business $business, MessRoom $room): void
    {
        DB::transaction(function () use ($business, $room) {
            Mess::lock($business);

            if (! self::deletable($business, $room)) {
                throw new MessException('mess_people.errors.room_had');
            }

            Audit::record('home.mess.room.deleted', $room, summary: __('mess_people.audit.room_deleted', ['name' => $room->name], 'bn'), business: $business);
            $room->delete();
        });
    }

    public static function deletable(Business $business, MessRoom $room): bool
    {
        return ! Stays::query($business)->whereIn('seat_id', $room->seats()->select('id'))->exists();
    }

    private static function seats(MessRoom $room, int $n, ?int $rentPaisa): void
    {
        self::room($room, $n);
        $have = $room->seats()->pluck('label')->all();
        $free = array_values(array_diff(array_map(fn (string $l) => 'সিট '.$l, self::LETTERS), $have));

        for ($i = 0; $i < $n; $i++) {
            tap(new MessSeat, fn (MessSeat $s) => $s->forceFill(['business_id' => $room->business_id, 'room_id' => $room->getKey(), 'label' => $free[$i] ?? 'সিট '.Display::number(count($have) + $i + 1), 'rent_paisa' => $rentPaisa])->save());
        }
    }

    /** Is there place for so many more seats? */
    private static function room(MessRoom $room, int $n): void
    {
        if ($room->seats()->whereNull('archived_at')->count() + $n > (int) MessSettings::get('seats_max')) {
            throw new MessException('mess_people.errors.seats_max', 'seats', ['n' => Display::number(MessSettings::get('seats_max'))]);
        }
    }

    private static function nameFree(Business $business, string $name, ?MessRoom $but = null): void
    {
        if (self::query($business)->whereNull('archived_at')->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($but !== null, fn (Builder $q) => $q->whereKeyNot($but->getKey()))->exists()) {
            throw new MessException('mess_people.errors.room_name', 'name', ['name' => $name]);
        }
    }

    /** @param list<string> $seatIds */
    private static function empty(Business $business, array $seatIds, string $error): void
    {
        $in = Stays::query($business)->whereIn('seat_id', $seatIds)->whereNull('until_on')->with('member.party')->first();

        if ($in !== null) {
            throw new MessException('mess_people.errors.'.$error, 'form', ['name' => (string) $in->member?->name()]);
        }
    }
}
