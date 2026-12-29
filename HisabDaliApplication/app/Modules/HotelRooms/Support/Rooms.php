<?php

namespace App\Modules\HotelRooms\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Flats\Support\Flats;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Models\HotelRoomShut;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Models\HotelStayNight;
use App\Modules\HotelStays\Support\Availability;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M69.01 The only writer of hotel_rooms and hotel_room_shuts. Each room is an
 * asset of M33 (hotel_room), made and put away here. A room with nights that
 * are booked is neither shut on those days nor put away. Added by hand
 * (batch 41).
 */
final class Rooms
{
    // -------------------------------------------------------------- reading

    /** @return Builder<HotelRoom> */
    public static function query(Business $business): Builder
    {
        return HotelRoom::query()->withoutGlobalScope('business')->where('hotel_rooms.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, string $id): HotelRoom
    {
        return (Str::isUuid($id) ? self::query($business)->with('type')->find($id) : null) ?? abort(404);
    }

    /** Rooms in use by number, 9 before 10. @return Collection<int, HotelRoom> */
    public static function all(Business $business): Collection
    {
        return self::sorted(self::query($business)->active()->with('type')->get());
    }

    /** @return Collection<int, HotelRoom> */
    public static function away(Business $business): Collection
    {
        return self::sorted(self::query($business)->whereNotNull('archived_at')->with('type')->get());
    }

    /** @param Collection<int, HotelRoom> $rooms @return Collection<int, HotelRoom> */
    public static function sorted(Collection $rooms): Collection
    {
        return $rooms->sort(fn (HotelRoom $a, HotelRoom $b) => strnatcasecmp((string) BanglaInput::digits((string) $a->number), (string) BanglaInput::digits((string) $b->number)))->values();
    }

    /** What shuts a room in the nights from $from up to $to, both counted. @return Collection<string, Collection<int, HotelRoomShut>> room id => rows */
    public static function shuts(Business $business, string $from, string $to): Collection
    {
        return HotelRoomShut::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->touching($from, $to)->orderBy('from_on')->get()->groupBy(fn (HotelRoomShut $s) => (string) $s->room_id);
    }

    // -------------------------------------------------------------- writing

    /** @param array<string, mixed> $data number, floor, type_id, note @throws HotelException number, there, rooms_many */
    public static function add(Business $business, array $data, string $userId): HotelRoom
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            HotelSettings::lock($business);
            $room = self::make($business, $data, $userId);
            self::log('created', $room);

            return $room;
        });
    }

    /**
     * Several at one press, "101" to "106": all or none. A number that is there already is left out, so a form sent twice makes them once.
     *
     * @param  array<string, mixed>  $data  from, to, floor, type_id
     * @return Collection<int, HotelRoom> the new ones
     *
     * @throws HotelException span, many, rooms_many
     */
    public static function many(Business $business, array $data, string $userId): Collection
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            HotelSettings::lock($business);
            $numbers = self::span((string) ($data['from'] ?? ''), (string) ($data['to'] ?? ''));
            $have = self::query($business)->active()->pluck('number_key')->flip();
            $made = collect();

            foreach ($numbers as $number) {
                $have->has(Flats::key($number)) || $made->push(self::make($business, ['number' => $number] + array_intersect_key($data, array_flip(['floor', 'type_id'])), $userId));
            }

            $made->isEmpty() || Audit::record('service.hotel.room.many', null, summary: __('hotel_rooms.audit.many', ['n' => Display::number($made->count())], 'bn'), meta: ['rooms' => $made->count()], business: $business);

            return $made;
        });
    }

    /** "101", "106" → 101, 102, ... 106; "A1", "A4" → A1 ... A4. @return list<string> @throws HotelException span, many */
    public static function span(string $from, string $to): array
    {
        [$from, $to] = [trim((string) BanglaInput::digits($from)), trim((string) BanglaInput::digits($to))];
        $most = (int) HotelSettings::get('many_max');

        if (preg_match('/^(.*?)(\d{1,6})$/u', $from, $a) !== 1 || preg_match('/^(.*?)(\d{1,6})$/u', $to, $b) !== 1 || mb_strtolower($a[1]) !== mb_strtolower($b[1]) || (int) $b[2] < (int) $a[2]) {
            throw new HotelException('hotel_rooms.span', [], 'to');
        }

        (int) $b[2] - (int) $a[2] >= $most && throw new HotelException('hotel_rooms.many', ['n' => Display::number($most)], 'to');

        return array_map(fn (int $n) => $a[1].str_pad((string) $n, strlen($a[2]), '0', STR_PAD_LEFT), range((int) $a[2], (int) $b[2]));
    }

    /** @param array<string, mixed> $data as add() @throws HotelException number, there */
    public static function update(HotelRoom $room, array $data): HotelRoom
    {
        return DB::transaction(function () use ($room, $data) {
            [$business, $row] = self::fresh($room);
            self::fill($business, $row, $data);

            if (! $row->isDirty()) {
                return $row;
            }

            $fields = array_values(array_diff(array_keys($row->getDirty()), ['number_key']));
            $row->save();
            $asset = $row->asset;
            $name = self::assetName($row);
            $asset === null || $asset->name === $name || AssetRegister::update($asset, ['name' => $name], $asset->typeAttributes(), $business);
            self::log('updated', $row, ['fields' => $fields]);

            return $row->load('type');
        });
    }

    /** Out of the lists: it is not let any more, or was written by mistake. @throws HotelException booked */
    public static function putAway(HotelRoom $room): HotelRoom
    {
        return DB::transaction(function () use ($room) {
            [, $row] = self::fresh($room);

            if (! $row->isActive()) {
                return $row;
            }

            $night = self::given($row, HotelSettings::today(), null);
            $night === null || throw new HotelException('hotel_rooms.booked', self::whose($row, $night));
            $in = Availability::inHouse(Business::query()->findOrFail($row->business_id))[(string) $row->getKey()] ?? null;
            $in === null || throw new HotelException('hotel_rooms.in_use', ['room' => $row->label(), 'code' => Display::digits($in->code())]);
            // First the row: AssetRegister asks holding(), and a room in use is closed only here.
            $row->forceFill(['archived_at' => now()])->save();
            AssetRegister::changeStatus($row->asset, Asset::ARCHIVED, null, HotelSettings::today());
            self::log('put_away', $row);

            return $row;
        });
    }

    /** @throws HotelException there */
    public static function back(HotelRoom $room): HotelRoom
    {
        return DB::transaction(function () use ($room) {
            [$business, $row] = self::fresh($room);

            if (! $row->isActive()) {
                self::free($business, $row);
                AssetRegister::restore($row->asset);
                $row->forceFill(['archived_at' => null])->save();
                self::log('back', $row);
            }

            return $row;
        });
    }

    /** One press: the room is clean, or it has to be cleaned. */
    public static function clean(HotelRoom $room, bool $clean, ?string $userId): HotelRoom
    {
        return DB::transaction(function () use ($room, $clean, $userId) {
            [, $row] = self::fresh($room);
            $row->forceFill(['cleaning' => $clean ? HotelRoom::CLEAN : HotelRoom::DIRTY, 'cleaning_at' => now(), 'cleaning_by' => $userId])->save();

            return $row;
        });
    }

    /** These rooms have to be cleaned: somebody left. Called at check-out and when a guest changes rooms. @param iterable<HotelRoom|string> $rooms rooms or their ids */
    public static function dirty(Business $business, iterable $rooms, ?string $userId): void
    {
        $ids = collect($rooms)->map(fn ($r) => $r instanceof HotelRoom ? (string) $r->getKey() : (string) $r)->unique()->sort()->values()->all();
        $ids === [] || self::query($business)->whereIn('id', $ids)->update(['cleaning' => HotelRoom::DIRTY, 'cleaning_at' => now(), 'cleaning_by' => $userId, 'updated_at' => now()]);
    }

    /** Not to be let from the night $from up to the night $to (null = until it is opened). @throws HotelException shut_days, shut_why, shut_there, booked */
    public static function shut(HotelRoom $room, string $from, ?string $to, string $why, string $userId): HotelRoomShut
    {
        return DB::transaction(function () use ($room, $from, $to, $why, $userId) {
            [, $row] = self::fresh($room);
            $why = mb_substr(trim($why), 0, 200);
            $back = CarbonImmutable::parse(HotelSettings::today())->subDays((int) HotelSettings::get('back_days'))->toDateString();
            ($from < $back || ($to !== null && $to < $from)) && throw new HotelException('hotel_rooms.shut_days', [], 'to_on');
            mb_strlen($why) < 2 && throw new HotelException('hotel_rooms.shut_why', [], 'why');
            $row->shuts()->touching($from, $to ?? '9999-12-31')->exists() && throw new HotelException('hotel_rooms.shut_there', ['room' => $row->label()], 'from_on');
            $night = self::given($row, $from, $to);
            $night === null || throw new HotelException('hotel_rooms.booked', self::whose($row, $night), 'from_on');
            $shut = new HotelRoomShut;
            $shut->forceFill(['business_id' => $row->business_id, 'room_id' => $row->getKey(), 'from_on' => $from, 'to_on' => $to, 'why' => $why, 'created_by' => $userId])->save();
            self::log('shut', $row, ['from' => $from, 'to' => $to]);

            return $shut->setRelation('room', $row);
        });
    }

    /** It can be let again from tonight on; days that are over stay written. One that had not begun goes. */
    public static function open(HotelRoomShut $shut): void
    {
        DB::transaction(function () use ($shut) {
            [, $row] = self::fresh($shut->room);
            $now = HotelRoomShut::query()->withoutGlobalScope('business')->whereKey($shut->getKey())->lockForUpdate()->first();
            $today = HotelSettings::today();

            if ($now === null || ($now->to_on !== null && $now->to_on->toDateString() < $today)) {
                return;
            }

            $now->from_on->toDateString() >= $today ? $now->delete() : $now->forceFill(['to_on' => CarbonImmutable::parse($today)->subDay()->toDateString()])->save();
            self::log('opened', $row);
        });
    }

    /** M33.01: a room in use is sold or closed on the page of rooms, not in the list of assets. @return list<string> */
    public static function holding(Asset $asset): array
    {
        return $asset->asset_type === HotelRoom::ASSET && HotelRoom::query()->withoutGlobalScope('business')->active()->where('asset_id', $asset->getKey())->exists() ? [(string) __('hotel_rooms.asset_in_use')] : [];
    }

    // --------------------------------------------------------------- inside

    /** @param array<string, mixed> $data @throws HotelException */
    private static function make(Business $business, array $data, string $userId): HotelRoom
    {
        $most = (int) HotelSettings::get('rooms_max');
        self::query($business)->active()->count() < $most || throw new HotelException('hotel_rooms.rooms_many', ['n' => Display::number($most)], 'number');
        $room = new HotelRoom;
        $room->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
        self::fill($business, $room, $data);
        $asset = AssetRegister::create(HotelRoom::ASSET, ['name' => self::assetName($room), 'ownership' => 'own'], [], $business);
        $room->forceFill(['asset_id' => (string) $asset->getKey()])->save();

        return $room->setRelation('asset', $asset);
    }

    /** @param array<string, mixed> $data @throws HotelException number, there */
    private static function fill(Business $business, HotelRoom $room, array $data): void
    {
        if (array_key_exists('type_id', $data) && (string) $data['type_id'] !== (string) $room->type_id) {
            $type = RoomTypes::find($business, (string) $data['type_id']);
            $room->forceFill(['type_id' => $type->getKey()])->setRelation('type', $type);
        }

        $number = mb_substr(trim((string) BanglaInput::digits((string) ($data['number'] ?? $room->number))), 0, 20);
        $text = fn (string $key, int $max) => array_key_exists($key, $data) ? (filled($data[$key]) ? mb_substr(trim((string) $data[$key]), 0, $max) : null) : $room->{$key};
        $room->forceFill(['number' => $number, 'number_key' => Flats::key($number), 'floor' => $text('floor', 40), 'note' => $text('note', 300)]);
        $room->number_key === '' && throw new HotelException('hotel_rooms.number', [], 'number');
        $room->isDirty('number_key') && self::free($business, $room);
    }

    private static function free(Business $business, HotelRoom $room): void
    {
        self::query($business)->active()->where('number_key', $room->number_key)->when($room->exists, fn ($q) => $q->whereKeyNot($room->getKey()))->exists() && throw new HotelException('hotel_rooms.there', ['number' => $room->label()], 'number');
    }

    /** The first night that is booked in this room, or a stay that is in it, from $from up to $to. */
    private static function given(HotelRoom $room, string $from, ?string $to): ?HotelStayNight
    {
        return HotelStayNight::query()->withoutGlobalScope('business')->kept()->where('room_id', $room->getKey())->where('night', '>=', $from)->when($to !== null, fn ($q) => $q->where('night', '<=', $to))
            ->whereIn('stay_id', HotelStay::query()->withoutGlobalScope('business')->where('business_id', $room->business_id)->open()->select('id'))->with('stay.operation')->orderBy('night')->first();
    }

    /** @return array<string, string> */
    private static function whose(HotelRoom $room, HotelStayNight $night): array
    {
        return ['room' => $room->label(), 'day' => Display::date($night->night), 'code' => Display::digits((string) $night->stay?->code())];
    }

    /** @return array{0: Business, 1: HotelRoom} */
    private static function fresh(HotelRoom $room): array
    {
        $business = Business::query()->findOrFail($room->business_id);
        HotelSettings::lock($business);

        return [$business, self::query($business)->whereKey($room->getKey())->lockForUpdate()->firstOrFail()];
    }

    /** "রুম ১০৪" in the list of assets. */
    private static function assetName(HotelRoom $room): string
    {
        return mb_substr((string) __('hotel_rooms.asset_name', ['number' => $room->number], 'bn'), 0, 120);
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $what, HotelRoom $room, array $meta = []): void
    {
        Audit::record('service.hotel.room.'.$what, $room, summary: __('hotel_rooms.audit.'.$what, ['room' => $room->number], 'bn'), meta: $meta, business: (string) $room->business_id);
    }
}
