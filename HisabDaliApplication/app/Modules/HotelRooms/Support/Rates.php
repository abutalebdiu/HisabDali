<?php

namespace App\Modules\HotelRooms\Support;

use App\Models\Business;
use App\Modules\HotelRooms\Models\HotelRate;
use App\Modules\HotelRooms\Models\HotelRoomType;
use App\Modules\Operations\Support\ScheduleRules;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M69.01 What a night costs by the list. The narrowest price that fits the
 * day wins: days with weekdays, then days, then weekdays alone, then the
 * usual price of the kind of room; null = nobody typed one. Two of the same
 * sort over each other are refused, so there is never a doubt. The only
 * writer of hotel_rates; a booking copies the price, so a later one touches
 * nothing. Added by hand (batch 41).
 */
final class Rates
{
    /**
     * The price of each night; the last day is the day of leaving and has none.
     *
     * @return array<string, ?int> day (Y-m-d) => paisa
     */
    public static function nights(HotelRoomType $type, string $from, string $to): array
    {
        $out = [];

        for ($day = CarbonImmutable::parse($from), $end = CarbonImmutable::parse($to); $day < $end; $day = $day->addDay()) {
            $out[$day->toDateString()] = self::price($type, $day);
        }

        return $out;
    }

    /** The price of one night by the list, or null when nobody typed one. */
    public static function price(HotelRoomType $type, string|CarbonImmutable $day): ?int
    {
        return self::rateOf($type, $day)->price_paisa ?? $type->price_paisa;
    }

    /** The special price that counts that night, or null: then the usual one does. */
    public static function rateOf(HotelRoomType $type, string|CarbonImmutable $day): ?HotelRate
    {
        $day = is_string($day) ? CarbonImmutable::parse($day) : $day;
        [$date, $weekday] = [$day->toDateString(), ScheduleRules::weekdayKey($day)];

        return $type->rates->filter(fn (HotelRate $r) => ($r->from_on === null || ($r->from_on->toDateString() <= $date && $r->to_on->toDateString() >= $date)) && ($r->weekdays === null || in_array($weekday, $r->weekdays, true)))
            ->sortBy(fn (HotelRate $r) => $r->kind())->first();
    }

    /** @return Builder<HotelRate> */
    public static function query(Business $business): Builder
    {
        return HotelRate::query()->withoutGlobalScope('business')->where('hotel_rates.business_id', $business->getKey());
    }

    /** One of this business, or 404. */
    public static function find(Business $business, string $id): HotelRate
    {
        return (Str::isUuid($id) ? self::query($business)->with('type')->find($id) : null) ?? abort(404);
    }

    /** Those that still count, the next first; long over ones are left out. @return Collection<int, HotelRate> */
    public static function all(Business $business): Collection
    {
        return self::query($business)->with('type')->where(fn ($q) => $q->whereNull('to_on')->orWhere('to_on', '>=', HotelSettings::today()))->orderByRaw('from_on nulls first')->orderBy('name')->get();
    }

    /**
     * One price for one or several kinds of room, all or none.
     *
     * @param  array<string, mixed>  $data  name, from_on, to_on, weekdays (list or null), prices: type id => paisa; for one that is there: price_paisa
     * @return Collection<int, HotelRate>
     *
     * @throws HotelException rate_name, rate_days, rate_when, rate_price, rate_over, rates_many
     */
    public static function save(Business $business, ?HotelRate $rate, array $data, string $userId): Collection
    {
        return DB::transaction(function () use ($business, $rate, $data, $userId) {
            HotelSettings::lock($business);
            $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 80);
            mb_strlen($name) < 2 && throw new HotelException('hotel_rates.rate_name', [], 'name');
            [$from, $to] = [filled($data['from_on'] ?? null) ? (string) $data['from_on'] : null, filled($data['to_on'] ?? null) ? (string) $data['to_on'] : null];
            // One day alone: that night only.
            $from !== null && $to ??= $from;
            ($from === null) !== ($to === null) && throw new HotelException('hotel_rates.rate_days', [], 'from_on');
            $from !== null && $from > $to && throw new HotelException('hotel_rates.rate_days', [], 'to_on');
            $days = array_values(array_intersect(ScheduleRules::WEEKDAYS, (array) ($data['weekdays'] ?? [])));
            $weekdays = $days === [] || count($days) === 7 ? null : $days;
            $from === null && $weekdays === null && throw new HotelException('hotel_rates.rate_when', [], 'from_on');
            $prices = $rate === null ? array_filter((array) ($data['prices'] ?? []), fn ($p) => $p !== null) : [(string) $rate->type_id => $data['price_paisa'] ?? null];
            $prices === [] && throw new HotelException('hotel_rates.rate_price', [], 'prices');
            $made = collect();

            foreach ($prices as $typeId => $price) {
                $type = RoomTypes::find($business, (string) $typeId);
                $field = $rate === null ? 'prices.'.$typeId : 'price';
                ($price === null || $price < 0 || $price > (int) HotelSettings::get('price_max') * 100) && throw new HotelException('hotel_rates.rate_price', [], $field);
                $row = $rate === null ? new HotelRate : self::query($business)->whereKey($rate->getKey())->lockForUpdate()->firstOrFail();
                $new = ! $row->exists;
                $most = (int) HotelSettings::get('rates_max');
                $new && self::query($business)->count() >= $most && throw new HotelException('hotel_rates.rates_many', ['n' => Display::number($most)], 'name');
                $row->forceFill(['business_id' => $business->getKey(), 'type_id' => $type->getKey(), 'name' => $name, 'from_on' => $from, 'to_on' => $to, 'weekdays' => $weekdays, 'price_paisa' => (int) $price] + ($new ? ['created_by' => $userId] : []));

                if (($other = self::over($business, $row)) !== null) {
                    throw new HotelException('hotel_rates.rate_over', ['name' => $other->name, 'type' => $type->name], $field);
                }

                $row->save();
                Audit::record('service.hotel.room.rate_'.($new ? 'created' : 'updated'), $type, summary: __('hotel_rates.audit.'.($new ? 'created' : 'updated'), ['name' => $name, 'type' => $type->name], 'bn'), business: $business);
                $made->push($row->setRelation('type', $type));
            }

            return $made;
        });
    }

    public static function delete(HotelRate $rate): void
    {
        DB::transaction(function () use ($rate) {
            HotelSettings::lock((string) $rate->business_id);
            Audit::record('service.hotel.room.rate_deleted', $rate->type, summary: __('hotel_rates.audit.deleted', ['name' => $rate->name, 'type' => $rate->type?->name], 'bn'), business: (string) $rate->business_id);
            $rate->delete();
        });
    }

    /** Another one of the same sort for the same kind of room that shares a day with it. */
    private static function over(Business $business, HotelRate $rate): ?HotelRate
    {
        return self::query($business)->where('type_id', $rate->type_id)->when($rate->exists, fn ($q) => $q->whereKeyNot($rate->getKey()))
            ->when($rate->from_on === null, fn ($q) => $q->whereNull('from_on'), fn ($q) => $q->where('from_on', '<=', $rate->to_on->toDateString())->where('to_on', '>=', $rate->from_on->toDateString()))->get()
            ->first(fn (HotelRate $r) => $r->kind() === $rate->kind() && ($r->weekdays === null || self::share($rate, $r)));
    }

    /** Whether both have a weekday that falls into the days they share. */
    private static function share(HotelRate $a, HotelRate $b): bool
    {
        $both = array_intersect($a->weekdays, $b->weekdays);

        if ($both === [] || $a->from_on === null) {
            return $both !== [];
        }

        $day = CarbonImmutable::parse(max($a->from_on->toDateString(), $b->from_on->toDateString()));
        $end = min($a->to_on->toDateString(), $b->to_on->toDateString());

        for ($i = 0; $i < 7 && $day->toDateString() <= $end; $i++, $day = $day->addDay()) {
            if (in_array(ScheduleRules::weekdayKey($day), $both, true)) {
                return true;
            }
        }

        return false;
    }
}
