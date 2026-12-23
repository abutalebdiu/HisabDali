<?php

namespace App\Modules\ServiceCatalog\Support;

use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M81.04 The times of a day that can be booked, "09-11" = 9 to 11 in the
 * morning in Bangladesh. The list is a setting of the admin: a slot kept in a
 * provider's week or an old booking may be gone from it, so ask all() for what
 * can be picked now, and label(), starts() and ends() for any slot. Added by
 * hand (batch 22).
 */
final class Slots
{
    /** @return list<string> */
    public static function all(): array
    {
        return array_values(array_filter((array) ServiceSettings::get('slots'), fn ($s) => is_string($s) && self::isSlot($s)));
    }

    /** "09-11": two hours of the same day, the first before the second. */
    public static function isSlot(string $slot): bool
    {
        return preg_match('/^([01]\d|2[0-3])-([01]\d|2[0-4])$/', $slot, $m) === 1 && (int) $m[1] < (int) $m[2];
    }

    /** "সকাল ৯টা – ১১টা", "9 to 11 am". */
    public static function label(string $slot): string
    {
        if (! self::isSlot($slot)) {
            return $slot;
        }

        [$from, $to] = array_map(intval(...), explode('-', $slot));
        $hour = fn (int $h) => Display::number((string) (($h % 12) ?: 12));
        $half = fn (int $h) => __('service_catalog.slots.'.($h % 24 < 12 ? 'am' : 'pm'));

        return __('service_catalog.slots.'.($half($from) === $half($to) ? 'same' : 'both'),
            ['part' => __('service_catalog.slots.parts.'.self::part($from)), 'from' => $hour($from), 'to' => $hour($to), 'half' => $half($from), 'end_half' => $half($to)]);
    }

    /** @param string $day Y-m-d in Bangladesh */
    public static function starts(string $day, string $slot): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($day, 0, 10), 'Asia/Dhaka')->startOfDay()->addHours((int) substr($slot, 0, 2));
    }

    /** @param string $day Y-m-d in Bangladesh */
    public static function ends(string $day, string $slot): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($day, 0, 10), 'Asia/Dhaka')->startOfDay()->addHours((int) substr($slot, 3, 2));
    }

    private static function part(int $hour): string
    {
        return match (true) {
            $hour < 5 => 'night',
            $hour < 12 => 'morning',
            $hour < 15 => 'noon',
            $hour < 18 => 'afternoon',
            $hour < 20 => 'evening',
            default => 'night',
        };
    }
}
