<?php

namespace App\Modules\HotelRooms\Support;

use App\Models\Business;
use App\Modules\HotelRooms\Models\HotelRoomType;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M69.01 The only writer of hotel_room_types. A kind that has rooms or a past is switched off, not deleted; a new price touches no booking. Added by hand (batch 41). */
final class RoomTypes
{
    /** @return Builder<HotelRoomType> */
    public static function query(Business $business): Builder
    {
        return HotelRoomType::query()->withoutGlobalScope('business')->where('hotel_room_types.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, string $id): HotelRoomType
    {
        return (Str::isUuid($id) ? self::query($business)->find($id) : null) ?? abort(404);
    }

    /** In the order of the business; only those in use unless $all. @return Collection<int, HotelRoomType> */
    public static function all(Business $business, bool $all = false): Collection
    {
        return self::query($business)->when(! $all, fn ($q) => $q->active())->withCount(['rooms' => fn ($q) => $q->whereNull('archived_at')])->orderByDesc('is_active')->orderBy('sort')->orderBy('name')->get();
    }

    /** @param array<string, mixed> $data name, beds, guests_fit, price_paisa, has, sort, is_active @throws HotelException type_name, type_there, types_many, price */
    public static function save(Business $business, ?HotelRoomType $type, array $data, string $userId): HotelRoomType
    {
        return DB::transaction(function () use ($business, $type, $data, $userId) {
            HotelSettings::lock($business);
            $row = $type === null ? new HotelRoomType : self::query($business)->whereKey($type->getKey())->lockForUpdate()->firstOrFail();
            $name = mb_substr(trim((string) ($data['name'] ?? $row->name)), 0, 80);
            mb_strlen($name) < 2 && throw new HotelException('hotel_room_types.type_name', [], 'name');
            self::query($business)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->exists() && throw new HotelException('hotel_room_types.type_there', ['name' => $name], 'name');

            if (! $row->exists) {
                $most = (int) HotelSettings::get('types_max');
                self::query($business)->count() < $most || throw new HotelException('hotel_room_types.types_many', ['n' => Display::number($most)], 'name');
                $row->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId]);
            }

            $price = array_key_exists('price_paisa', $data) ? ($data['price_paisa'] === null ? null : (int) $data['price_paisa']) : $row->price_paisa;
            $price !== null && ($price < 0 || $price > (int) HotelSettings::get('price_max') * 100) && throw new HotelException('hotel_room_types.price', [], 'price');
            $new = ! $row->exists;
            $row->forceFill(['name' => $name, 'price_paisa' => $price] + array_intersect_key($data, array_flip(['beds', 'guests_fit', 'has', 'sort', 'is_active'])));

            if ($row->isDirty()) {
                $fields = array_keys($row->getDirty());
                $row->save();
                Audit::record('service.hotel.room.type_'.($new ? 'created' : 'updated'), $row, summary: __('hotel_room_types.audit.'.($new ? 'created' : 'updated'), ['name' => $row->name], 'bn'), meta: ['fields' => $fields], business: $business);
            }

            return $row;
        });
    }

    /** Written by mistake: it goes when no room, also none that was put away, is of this kind. @throws HotelException type_used */
    public static function delete(HotelRoomType $type): void
    {
        DB::transaction(function () use ($type) {
            HotelSettings::lock((string) $type->business_id);
            $type->rooms()->exists() && throw new HotelException('hotel_room_types.type_used', ['name' => $type->name]);
            Audit::record('service.hotel.room.type_deleted', $type, summary: __('hotel_room_types.audit.deleted', ['name' => $type->name], 'bn'), business: (string) $type->business_id);
            $type->delete();
        });
    }
}
